<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Models\LigneEcriture;
use App\Domains\Accounting\Models\OperationTresorerie;
use App\Domains\Core\Http\Controllers\ReferentielController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Opérations de trésorerie du dossier (Comptabilité générale → Flux de trésorerie).
 *
 * @extends ReferentielController<OperationTresorerie>
 */
class OperationTresorerieController extends ReferentielController
{
    protected string $droitEcriture = 'ecrire-dossier';

    protected bool $parDossier = true;

    protected array $tris = ['ordre', 'code', 'libelle'];

    protected array $filtres = ['visible', 'rubrique'];

    protected function modele(): string
    {
        return OperationTresorerie::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return [
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_]{1,20}$/', $this->unique('operations_tresorerie', 'code', $existant)],
            'libelle' => ['required', 'string', 'max:255'],
            'rubrique' => ['nullable', 'string', 'regex:/^[A-Z0-9]{1,10}$/'],
            'visible' => ['boolean'],
            'ordre' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    protected function suppressionInterdite(Model $modele): ?string
    {
        return LigneEcriture::where('operation_tresorerie_id', $modele->getKey())->exists()
            ? 'Cette opération est utilisée par des écritures : masquez-la plutôt que de la supprimer.'
            : null;
    }
}
