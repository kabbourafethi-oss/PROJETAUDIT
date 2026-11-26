<?php

namespace App\Domains\Core\Http\Controllers\Referentiels;

use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\FormeJuridique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** @extends ReferentielController<FormeJuridique> */
class FormeJuridiqueController extends ReferentielController
{
    protected function modele(): string
    {
        return FormeJuridique::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return [
            'code' => ['required', 'string', 'max:20', $this->unique('formes_juridiques', 'code', $existant)],
            'libelle' => ['required', 'string', 'max:255'],
        ];
    }

    protected function suppressionInterdite(Model $modele): ?string
    {
        return Entreprise::where('forme_juridique_id', $modele->getKey())->exists()
            ? 'Cette forme juridique est utilisée par au moins une entreprise.'
            : null;
    }
}
