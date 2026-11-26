<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Payroll\Models\MemoPaie;
use App\Domains\Payroll\Models\OperandePaie;
use App\Domains\Payroll\Models\RubriquePaie;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Mémos de paie du dossier (Gestion Mémos).
 *
 * @extends ReferentielController<MemoPaie>
 */
class MemoPaieController extends ReferentielController
{
    protected string $droitEcriture = 'ecrire-dossier';

    protected bool $parDossier = true;

    protected function modele(): string
    {
        return MemoPaie::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return [
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_]{1,20}$/', $this->unique('memos_paie', 'code', $existant)],
            'libelle' => ['required', 'string', 'max:255'],
        ];
    }

    protected function suppressionInterdite(Model $modele): ?string
    {
        /** @var MemoPaie $modele */
        $utilise = OperandePaie::where('entreprise_id', $modele->entreprise_id)->where('memo', $modele->code)->exists()
            || RubriquePaie::where('entreprise_id', $modele->entreprise_id)->where('memo', $modele->code)->exists();

        return $utilise ? 'Ce mémo classe des opérandes ou des rubriques.' : null;
    }
}
