<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Payroll\Models\GrilleSalaire;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Grilles de salaires des conventions collectives (salaire de base minimal par catégorie /
 * échelon, daté).
 *
 * @extends ReferentielController<GrilleSalaire>
 */
class GrilleSalaireController extends ReferentielController
{
    protected array $recherche = ['categorie', 'echelon'];

    protected array $tris = ['categorie', 'echelon', 'effet_debut'];

    protected array $filtres = ['convention_id', 'categorie'];

    protected array $relations = ['convention:id,code,libelle'];

    protected function modele(): string
    {
        return GrilleSalaire::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return [
            'convention_id' => ['required', 'integer', Rule::exists('conventions_collectives', 'id')->where('cabinet_id', $this->cabinetId())],
            'categorie' => ['required', 'string', 'max:20'],
            'echelon' => ['required', 'string', 'max:20'],
            'salaire_base' => ['required', 'numeric', 'min:0', 'max:999999'],
            'effet_debut' => ['required', 'date'],
        ];
    }
}
