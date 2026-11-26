<?php

namespace App\Domains\Assets\Http\Controllers;

use App\Domains\Assets\Models\FamilleImmobilisation;
use App\Domains\Assets\Models\Immobilisation;
use App\Domains\Core\Http\Controllers\ReferentielController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Familles d'immobilisation du dossier.
 *
 * @extends ReferentielController<FamilleImmobilisation>
 */
class FamilleImmobilisationController extends ReferentielController
{
    protected string $droitEcriture = 'ecrire-dossier';

    protected bool $parDossier = true;

    protected array $relations = ['compteImmobilisation:id,numero,libelle', 'compteAmortissement:id,numero,libelle', 'compteDotation:id,numero,libelle'];

    protected function modele(): string
    {
        return FamilleImmobilisation::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        $entreprise = $this->contexte->entreprise()->id;
        $compte = fn (string $prefixe) => Rule::exists('plan_comptable', 'id')->where('entreprise_id', $entreprise)->where(fn ($q) => $q->where('numero', 'like', "{$prefixe}%"));

        return [
            'code' => ['required', 'string', 'max:20', $this->unique('familles_immobilisation', 'code', $existant)],
            'libelle' => ['required', 'string', 'max:255'],
            'compte_immobilisation_id' => ['required', 'integer', $compte('2')],
            'compte_amortissement_id' => ['required', 'integer', $compte('28')],
            'compte_dotation_id' => ['required', 'integer', $compte('68')],
            'duree_annees' => ['required', 'integer', 'between:1,50'],
            'methode' => ['required', 'in:lineaire,degressif'],
        ];
    }

    protected function suppressionInterdite(Model $modele): ?string
    {
        return Immobilisation::where('famille_id', $modele->getKey())->exists() ? 'Des immobilisations appartiennent à cette famille.' : null;
    }
}
