<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Core\Models\User;
use App\Domains\Payroll\Actions\IntegrerPaie;
use App\Domains\Payroll\Models\IntegrationPaie;
use App\Domains\Payroll\Models\IntegrationPaieLigne;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Modèle Intégration paie (lignes rubrique → comptes) et intégration comptable des mois.
 *
 * @extends ReferentielController<IntegrationPaieLigne>
 */
class IntegrationPaieController extends ReferentielController
{
    protected string $droitEcriture = 'ecrire-dossier';

    protected bool $parDossier = true;

    protected array $recherche = ['source', 'libelle', 'compte_debit', 'compte_credit'];

    protected array $tris = ['source'];

    protected function modele(): string
    {
        return IntegrationPaieLigne::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        $compte = ['nullable', 'string', 'regex:/^[1-7]\d{1,9}$/',
            Rule::exists('plan_comptable', 'numero')->where('entreprise_id', $this->contexte->entreprise()->id)->whereNull('deleted_at')];

        return [
            'source' => ['required', 'string', 'regex:/^[A-Z0-9_]{1,20}$/', $this->unique('integration_paie_lignes', 'source', $existant)],
            'compte_debit' => [...$compte, 'required_without:compte_credit'],
            'compte_credit' => [...$compte, 'required_without:compte_debit'],
            'libelle' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** Aperçu de l'écriture d'un mois (sans enregistrer). */
    public function apercu(Request $request, IntegrerPaie $action): JsonResponse
    {
        $p = $this->periode($request);
        $r = $action->executer($this->contexte->entreprise(), $p['annee'], $p['mois'], null, simuler: true);

        return response()->json(['data' => ['apercu' => $r['apercu'], 'bulletins' => $r['bulletins'], 'integration' => $this->suivi($p['annee'], $p['mois'])]]);
    }

    public function integrer(Request $request, IntegrerPaie $action): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $p = $this->periode($request);
        /** @var User $user */
        $user = $request->user();
        $r = $action->executer($this->contexte->entreprise(), $p['annee'], $p['mois'], $user->id);

        return response()->json(['data' => ['ecriture_id' => $r['ecriture']?->id, 'numero_piece' => $r['ecriture']?->numero_piece, 'apercu' => $r['apercu']]], 201);
    }

    /** Mois intégrés de l'année, avec l'état de leur écriture. */
    public function suiviAnnee(Request $request): JsonResponse
    {
        $annee = (int) $request->validate(['annee' => ['required', 'integer', 'min:2000', 'max:2100']])['annee'];

        return response()->json(['data' => IntegrationPaie::duDossier($this->contexte->entreprise()->id)->where('annee', $annee)
            ->with('ecriture:id,numero_piece,statut')->orderBy('mois')->get()
            ->map(fn (IntegrationPaie $i) => ['mois' => $i->mois, 'ecriture_id' => $i->ecriture_id, 'numero_piece' => $i->ecriture?->numero_piece, 'statut' => $i->ecriture?->statut->value])
            ->values()]);
    }

    /** @return array<string, mixed>|null */
    private function suivi(int $annee, int $mois): ?array
    {
        $i = IntegrationPaie::duDossier($this->contexte->entreprise()->id)->where('annee', $annee)->where('mois', $mois)->with('ecriture:id,numero_piece,statut')->first();

        return $i ? ['ecriture_id' => $i->ecriture_id, 'numero_piece' => $i->ecriture?->numero_piece, 'statut' => $i->ecriture?->statut->value] : null;
    }

    /** @return array{annee: int, mois: int} */
    private function periode(Request $request): array
    {
        $p = $request->validate(['annee' => ['required', 'integer', 'min:2000', 'max:2100'], 'mois' => ['required', 'integer', 'min:1', 'max:12']]);

        return ['annee' => (int) $p['annee'], 'mois' => (int) $p['mois']];
    }
}
