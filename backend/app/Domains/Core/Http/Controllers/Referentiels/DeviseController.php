<?php

namespace App\Domains\Core\Http\Controllers\Referentiels;

use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Core\Models\Devise;
use App\Domains\Core\Models\Entreprise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** @extends ReferentielController<Devise> */
class DeviseController extends ReferentielController
{
    protected function modele(): string
    {
        return Devise::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return [
            'code' => ['required', 'string', 'size:3', 'alpha', $this->unique('devises', 'code', $existant)],
            'libelle' => ['required', 'string', 'max:255'],
            'symbole' => ['nullable', 'string', 'max:10'],
            'decimales' => ['required', 'integer', 'between:0,3'],
            'taux' => ['nullable', 'decimal:0,6', 'gt:0'],
        ];
    }

    protected function preparer(array $donnees, ?Model $existant): array
    {
        $donnees['code'] = strtoupper((string) $donnees['code']);

        return $donnees;
    }

    protected function suppressionInterdite(Model $modele): ?string
    {
        return Entreprise::where('devise_id', $modele->getKey())->exists()
            ? 'Cette devise est utilisée par au moins une entreprise.'
            : null;
    }
}
