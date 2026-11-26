<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Payroll\Models\ConventionCollective;
use App\Domains\Payroll\Models\Salarie;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Configuration → Convention collective (référentiel du cabinet).
 *
 * @extends ReferentielController<ConventionCollective>
 */
class ConventionController extends ReferentielController
{
    protected function modele(): string
    {
        return ConventionCollective::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return [
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_]{1,30}$/', $this->unique('conventions_collectives', 'code', $existant)],
            'libelle' => ['required', 'string', 'max:255'],
        ];
    }

    protected function suppressionInterdite(Model $modele): ?string
    {
        return Salarie::withoutGlobalScopes()->where('convention_id', $modele->getKey())->exists()
            ? 'Des salariés relèvent de cette convention.'
            : null;
    }
}
