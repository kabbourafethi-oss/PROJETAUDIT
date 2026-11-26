<?php

namespace App\Domains\Bank\Http\Controllers;

use App\Domains\Bank\Models\CompteBancaire;
use App\Domains\Bank\Models\Releve;
use App\Domains\Core\Http\Controllers\ReferentielController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Comptes bancaires du dossier : RIB ↔ compte 532x ↔ journal de banque ↔ format de relevé.
 *
 * @extends ReferentielController<CompteBancaire>
 */
class CompteBancaireController extends ReferentielController
{
    protected string $droitEcriture = 'ecrire-dossier';

    protected bool $parDossier = true;

    protected array $recherche = ['libelle', 'banque', 'rib'];

    protected array $tris = ['libelle', 'banque'];

    protected array $relations = ['compte:id,numero,libelle', 'journal:id,code,libelle', 'format:id,code,libelle'];

    protected function modele(): string
    {
        return CompteBancaire::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        $entreprise = $this->contexte->entreprise()->id;

        return [
            'libelle' => ['required', 'string', 'max:255'],
            'banque' => ['required', 'string', 'max:100'],
            'rib' => ['nullable', 'regex:/^\d{20}$/'],
            'compte_id' => ['required', 'integer', Rule::exists('plan_comptable', 'id')->where('entreprise_id', $entreprise)->where('type', 'banque')],
            'journal_id' => ['required', 'integer', Rule::exists('journaux', 'id')->where('entreprise_id', $entreprise)->where('type', 'banque')],
            'format_releve_id' => ['nullable', 'integer', Rule::exists('formats_releves', 'id')->where('cabinet_id', $this->cabinetId())],
            'actif' => ['boolean'],
        ];
    }

    protected function suppressionInterdite(Model $modele): ?string
    {
        return Releve::where('compte_bancaire_id', $modele->getKey())->exists()
            ? 'Des relevés ont été importés sur ce compte. Désactivez-le plutôt.'
            : null;
    }
}
