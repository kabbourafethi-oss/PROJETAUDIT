<?php

namespace App\Domains\Bank\Http\Controllers;

use App\Domains\Bank\Models\CompteBancaire;
use App\Domains\Bank\Models\FormatReleve;
use App\Domains\Core\Http\Controllers\ReferentielController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Formats de relevés (paramétrage du cabinet, un par banque / type de fichier).
 * Le mapping associe les champs (date, libelle, reference, debit, credit, montant, solde)
 * aux en-têtes de colonnes du fichier.
 *
 * @extends ReferentielController<FormatReleve>
 */
class FormatReleveController extends ReferentielController
{
    protected function modele(): string
    {
        return FormatReleve::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        $signe = $request->boolean('montant_signe');

        return [
            'code' => ['required', 'string', 'max:20', $this->unique('formats_releves', 'code', $existant)],
            'libelle' => ['required', 'string', 'max:255'],
            'banque' => ['nullable', 'string', 'max:100'],
            'separateur' => ['nullable', Rule::in([';', ',', '|', "\t"])],
            'ligne_entete' => ['required', 'integer', 'between:1,50'],
            'format_date' => ['required', 'in:d/m/Y,d-m-Y,Y-m-d,d/m/y,d.m.Y'],
            'montant_signe' => ['boolean'],
            'mapping' => ['required', 'array'],
            'mapping.date' => ['required', 'string', 'max:100'],
            'mapping.libelle' => ['required', 'string', 'max:100'],
            'mapping.reference' => ['nullable', 'string', 'max:100'],
            'mapping.debit' => [$signe ? 'nullable' : 'required', 'string', 'max:100'],
            'mapping.credit' => [$signe ? 'nullable' : 'required', 'string', 'max:100'],
            'mapping.montant' => [$signe ? 'required' : 'nullable', 'string', 'max:100'],
            'mapping.solde' => ['nullable', 'string', 'max:100'],
        ];
    }

    protected function preparer(array $donnees, ?Model $existant): array
    {
        $donnees['mapping'] = array_filter((array) $donnees['mapping'], fn ($v) => $v !== null && $v !== '');

        return $donnees;
    }

    protected function suppressionInterdite(Model $modele): ?string
    {
        return CompteBancaire::where('format_releve_id', $modele->getKey())->exists()
            ? 'Ce format est utilisé par des comptes bancaires.'
            : null;
    }
}
