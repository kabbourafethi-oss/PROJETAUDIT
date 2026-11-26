<?php

namespace App\Domains\Assets\Http\Controllers;

use App\Domains\Assets\Models\ModeleFamilleImmobilisation;
use App\Domains\Core\Http\Controllers\ReferentielController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Modèles de familles d'immobilisation du cabinet (copiés dans chaque nouveau dossier).
 *
 * @extends ReferentielController<ModeleFamilleImmobilisation>
 */
class ModeleFamilleImmobilisationController extends ReferentielController
{
    protected function modele(): string
    {
        return ModeleFamilleImmobilisation::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return [
            'code' => ['required', 'string', 'max:20', $this->unique('modeles_familles_immobilisation', 'code', $existant)],
            'libelle' => ['required', 'string', 'max:255'],
            'compte_immobilisation' => ['required', 'regex:/^2\d{1,9}$/'],
            'compte_amortissement' => ['required', 'regex:/^28\d{0,8}$/'],
            'compte_dotation' => ['required', 'regex:/^68\d{0,8}$/'],
            'duree_annees' => ['required', 'integer', 'between:1,50'],
            'methode' => ['required', 'in:lineaire,degressif'],
        ];
    }
}
