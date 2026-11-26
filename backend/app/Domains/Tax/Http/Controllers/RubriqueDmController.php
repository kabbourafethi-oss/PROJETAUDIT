<?php

namespace App\Domains\Tax\Http\Controllers;

use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Tax\Models\RubriqueDm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Déclaration mensuelle → Configuration DM : rubriques du dossier.
 *
 * @extends ReferentielController<RubriqueDm>
 */
class RubriqueDmController extends ReferentielController
{
    protected string $droitEcriture = 'ecrire-dossier';

    protected bool $parDossier = true;

    protected array $tris = ['ordre', 'code', 'libelle'];

    protected array $filtres = ['section', 'type_montant', 'actif'];

    protected function modele(): string
    {
        return RubriqueDm::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return [
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_]{1,20}$/', $this->unique('rubriques_dm', 'code', $existant)],
            'libelle' => ['required', 'string', 'max:255'],
            'section' => ['required', Rule::in(array_keys(RubriqueDm::SECTIONS))],
            'code_rapport' => ['nullable', 'string', 'max:10'],
            'ordre' => ['required', 'integer', 'min:0', 'max:9999'],
            'type_montant' => ['required', Rule::in(['compte', 'paie', 'fixe'])],
            'type_assiette' => ['required', Rule::in(['fixe', 'retenue_taux', 'paie', 'aucune'])],
            'comptes' => ['nullable', 'array', 'max:20'],
            'comptes.*' => ['string', 'regex:/^[1-7]\d{0,9}$/'],
            'sens' => ['required', Rule::in(['credit', 'debit'])],
            'signe' => ['required', 'integer', Rule::in([-1, 1])],
            'taux' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'taux_taxe_code' => ['nullable', 'string', 'max:20'],
            'source_paie' => ['nullable', 'string', 'max:20'],
            'par_defaut' => ['boolean'],
            'effet_fin' => ['nullable', 'date'],
            'actif' => ['boolean'],
        ];
    }

    /** Cohérence : comptes pour un montant « compte », rubrique de paie pour « paie », taux pour une assiette déduite. */
    protected function preparer(array $donnees, ?Model $existant): array
    {
        $erreurs = [];
        if ($donnees['type_montant'] === 'compte' && empty($donnees['comptes'])) {
            $erreurs['comptes'] = 'Indiquez au moins un compte.';
        }
        if (($donnees['type_montant'] === 'paie' || $donnees['type_assiette'] === 'paie') && empty($donnees['source_paie']) && $donnees['type_montant'] === 'paie') {
            $erreurs['source_paie'] = 'Indiquez la rubrique de paie source (ex. IRPP).';
        }
        if ($donnees['type_assiette'] === 'retenue_taux' && empty($donnees['taux'])) {
            $erreurs['taux'] = 'Une assiette déduite de la retenue exige un taux.';
        }
        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }
        $donnees['source_paie'] = isset($donnees['source_paie']) ? strtoupper($donnees['source_paie']) : null;

        return $donnees;
    }
}
