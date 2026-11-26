<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Payroll\Models\TauxSocial;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Taux sociaux du cabinet (Paramétrage paie → Taux sociaux), datés.
 *
 * @extends ReferentielController<TauxSocial>
 */
class TauxSocialController extends ReferentielController
{
    protected array $tris = ['code', 'libelle', 'effet_debut'];

    protected function modele(): string
    {
        return TauxSocial::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return [
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_]{1,20}$/'],
            'libelle' => ['required', 'string', 'max:255'],
            'taux_salarial' => ['required', 'numeric', 'min:0', 'max:100'],
            'taux_patronal' => ['required', 'numeric', 'min:0', 'max:100'],
            'effet_debut' => ['required', 'date'],
            'effet_fin' => ['nullable', 'date', 'after_or_equal:effet_debut'],
        ];
    }
}
