<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Core\Support\ComptableContext;
use App\Domains\Payroll\Models\BulletinPaie;
use App\Domains\Payroll\Models\Pointage;
use App\Domains\Payroll\Models\Salarie;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pointage mensuel : heures normales et supplémentaires de chaque salarié présent.
 */
class PointageController
{
    public function __construct(private readonly ComptableContext $contexte) {}

    public function index(Request $request): JsonResponse
    {
        ['annee' => $annee, 'mois' => $mois] = $this->periode($request);
        $pointages = Pointage::duDossier($this->entreprise())->where('annee', $annee)->where('mois', $mois)->get()->keyBy('salarie_id');
        $valides = BulletinPaie::duDossier($this->entreprise())->where('annee', $annee)->where('mois', $mois)->where('statut', 'valide')->pluck('salarie_id')->all();

        return response()->json(['data' => $this->presents($annee, $mois)->map(fn (Salarie $s) => [
            'salarie' => $s->only('id', 'matricule', 'nom', 'prenom', 'type_paie'),
            'heures_normales' => (string) ($pointages->get($s->id)->heures_normales ?? '0.00'),
            'hs_125' => (string) ($pointages->get($s->id)->hs_125 ?? '0.00'),
            'hs_175' => (string) ($pointages->get($s->id)->hs_175 ?? '0.00'),
            'verrouille' => in_array($s->id, $valides, true),
        ])->values()]);
    }

    public function enregistrer(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        ['annee' => $annee, 'mois' => $mois] = $this->periode($request);
        $d = $request->validate([
            'lignes' => ['required', 'array'],
            'lignes.*.salarie_id' => ['required', 'integer', Rule::exists('salaries', 'id')->where('entreprise_id', $this->entreprise())],
            'lignes.*.heures_normales' => ['required', 'numeric', 'min:0', 'max:400'],
            'lignes.*.hs_125' => ['required', 'numeric', 'min:0', 'max:200'],
            'lignes.*.hs_175' => ['required', 'numeric', 'min:0', 'max:200'],
        ]);

        $valides = BulletinPaie::duDossier($this->entreprise())->where('annee', $annee)->where('mois', $mois)->where('statut', 'valide')->pluck('salarie_id')->all();

        DB::transaction(function () use ($d, $annee, $mois, $valides) {
            foreach ($d['lignes'] as $i => $l) {
                if (in_array((int) $l['salarie_id'], $valides, true)) {
                    $existant = Pointage::where('salarie_id', $l['salarie_id'])->where('annee', $annee)->where('mois', $mois)->first();
                    $change = false;
                    foreach (['heures_normales', 'hs_125', 'hs_175'] as $champ) {
                        $avant = BigDecimal::of((string) ($existant?->getAttribute($champ) ?? '0'));
                        $change = $change || ! $avant->isEqualTo(BigDecimal::of((string) $l[$champ]));
                    }
                    if ($change) {
                        throw ValidationException::withMessages(["lignes.$i.heures_normales" => 'Le bulletin de ce salarié est validé pour ce mois : son pointage est figé.']);
                    }

                    continue;
                }
                Pointage::updateOrCreate(
                    ['entreprise_id' => $this->entreprise(), 'salarie_id' => $l['salarie_id'], 'annee' => $annee, 'mois' => $mois],
                    ['heures_normales' => $l['heures_normales'], 'hs_125' => $l['hs_125'], 'hs_175' => $l['hs_175']],
                );
            }
        });

        return $this->index($request);
    }

    /** @return Collection<int, Salarie> */
    private function presents(int $annee, int $mois): Collection
    {
        $fin = Carbon::create($annee, $mois, 1)->endOfMonth();

        return Salarie::duDossier($this->entreprise())
            ->whereDate('date_embauche', '<=', $fin->toDateString())
            ->where(fn ($q) => $q->whereNull('date_sortie')->orWhereDate('date_sortie', '>=', $fin->copy()->startOfMonth()->toDateString()))
            ->orderBy('matricule')->get();
    }

    /** @return array{annee: int, mois: int} */
    private function periode(Request $request): array
    {
        $p = $request->validate(['annee' => ['required', 'integer', 'min:2000', 'max:2100'], 'mois' => ['required', 'integer', 'min:1', 'max:12']]);

        return ['annee' => (int) $p['annee'], 'mois' => (int) $p['mois']];
    }

    private function entreprise(): int
    {
        return $this->contexte->entreprise()->id;
    }
}
