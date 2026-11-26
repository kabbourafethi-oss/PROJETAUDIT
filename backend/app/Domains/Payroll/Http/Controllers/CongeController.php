<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Payroll\Models\BulletinPaie;
use App\Domains\Payroll\Models\Conge;
use App\Domains\Payroll\Models\ParametresPaie;
use App\Domains\Payroll\Models\Salarie;
use App\Domains\Payroll\Services\ElementsAutomatiques;
use App\Domains\Payroll\Services\SoldeConges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Gestion congé : congés et absences des salariés, soldes de congés payés.
 *
 * @extends ReferentielController<Conge>
 */
class CongeController extends ReferentielController
{
    protected string $droitEcriture = 'ecrire-dossier';

    protected bool $parDossier = true;

    protected array $recherche = ['commentaire'];

    protected array $tris = ['date_debut', 'nature'];

    protected array $filtres = ['salarie_id', 'nature', 'statut'];

    protected array $relations = ['salarie:id,matricule,nom,prenom'];

    protected function modele(): string
    {
        return Conge::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return [
            'salarie_id' => ['required', 'integer', Rule::exists('salaries', 'id')->where('entreprise_id', $this->contexte->entreprise()->id)],
            'nature' => ['required', Rule::in(array_keys(Conge::NATURES))],
            'date_debut' => ['required', 'date'],
            'date_fin' => ['required', 'date', 'after_or_equal:date_debut'],
            'jours' => ['nullable', 'numeric', 'min:0.5', 'max:366'],
            'statut' => ['required', Rule::in(['demande', 'valide', 'refuse'])],
            'commentaire' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** Jours ouvrés calculés si non saisis ; une absence non payée ne touche pas un mois déjà validé. */
    protected function preparer(array $donnees, ?Model $existant): array
    {
        $debut = Carbon::parse($donnees['date_debut']);
        $fin = Carbon::parse($donnees['date_fin']);
        if (empty($donnees['jours'])) {
            $semaine = (int) (ParametresPaie::where('entreprise_id', $this->contexte->entreprise()->id)->value('jours_semaine') ?? 6);
            $donnees['jours'] = ElementsAutomatiques::joursOuvres($debut, $fin, $semaine);
        }

        $touchePaie = fn (string $nature, string $statut) => $statut === 'valide' && in_array($nature, Conge::NON_PAYEES, true);
        if ($touchePaie($donnees['nature'], $donnees['statut']) || ($existant instanceof Conge && $touchePaie($existant->nature, $existant->statut))) {
            $periodes = [[$debut, $fin]];
            if ($existant instanceof Conge) {
                $periodes[] = [$existant->date_debut, $existant->date_fin];
            }
            foreach ($periodes as [$d, $f]) {
                for ($m = $d->copy()->startOfMonth(); $m->lte($f); $m->addMonth()) {
                    $valide = BulletinPaie::where('salarie_id', $donnees['salarie_id'])->where('annee', $m->year)->where('mois', $m->month)->where('statut', 'valide')->exists();
                    if ($valide) {
                        throw ValidationException::withMessages(['date_debut' => "Le bulletin de {$m->format('m/Y')} est validé : cette absence non payée ne peut plus y être retenue."]);
                    }
                }
            }
        }

        return $donnees;
    }

    /** Soldes de congés payés des salariés à une date. */
    public function soldes(Request $request, SoldeConges $soldes): JsonResponse
    {
        $date = Carbon::parse($request->validate(['date' => ['nullable', 'date']])['date'] ?? now()->toDateString());
        $salaries = Salarie::duDossier($this->contexte->entreprise()->id)->where('actif', true)
            ->whereDate('date_embauche', '<=', $date->toDateString())->orderBy('matricule')->get();

        return response()->json(['data' => $salaries->map(fn (Salarie $s) => [
            'salarie' => $s->only('id', 'matricule', 'nom', 'prenom'),
        ] + $soldes->calculer($s, $date))->values()]);
    }
}
