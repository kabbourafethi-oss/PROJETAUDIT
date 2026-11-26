<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Payroll\Models\ListePaie;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Listes de paramétrage paie du dossier (qualifications, fonctions, départements…).
 *
 * @extends ReferentielController<ListePaie>
 */
class ListePaieController extends ReferentielController
{
    protected string $droitEcriture = 'ecrire-dossier';

    protected bool $parDossier = true;

    protected array $recherche = ['libelle'];

    protected array $tris = ['libelle'];

    protected array $filtres = ['type'];

    protected function modele(): string
    {
        return ListePaie::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        $entreprise = $this->contexte->entreprise()->id;

        return [
            'type' => ['required', Rule::in(ListePaie::TYPES)],
            'libelle' => ['required', 'string', 'max:255',
                Rule::unique('listes_paie', 'libelle')->where('entreprise_id', $entreprise)->where('type', $request->input('type'))->ignore($existant?->getKey())],
        ];
    }
}
