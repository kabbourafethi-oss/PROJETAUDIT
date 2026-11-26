<?php

namespace App\Domains\Core\Http\Controllers\Referentiels;

use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Core\Models\Activite;
use App\Domains\Core\Models\Entreprise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** @extends ReferentielController<Activite> */
class ActiviteController extends ReferentielController
{
    protected function modele(): string
    {
        return Activite::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return [
            'code' => ['required', 'string', 'max:20', $this->unique('activites', 'code', $existant)],
            'libelle' => ['required', 'string', 'max:255'],
        ];
    }

    protected function suppressionInterdite(Model $modele): ?string
    {
        return Entreprise::where('activite_id', $modele->getKey())->exists()
            ? 'Cette activité est utilisée par au moins une entreprise.'
            : null;
    }
}
