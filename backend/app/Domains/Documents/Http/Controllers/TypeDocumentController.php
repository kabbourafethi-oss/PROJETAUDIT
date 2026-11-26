<?php

namespace App\Domains\Documents\Http\Controllers;

use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Documents\Models\Document;
use App\Domains\Documents\Models\TypeDocument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Types de documents du cabinet (référentiel) : code, libellé, famille du classeur,
 * nature de la proposition d'écriture et journal proposé.
 *
 * @extends ReferentielController<TypeDocument>
 */
class TypeDocumentController extends ReferentielController
{
    protected bool $parDossier = false;

    protected array $tris = ['code', 'libelle'];

    protected array $filtres = ['famille_document_id', 'actif'];

    protected array $relations = ['famille'];

    protected function modele(): string
    {
        return TypeDocument::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return [
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_]{1,30}$/', $this->unique('types_documents', 'code', $existant)],
            'libelle' => ['required', 'string', 'max:100'],
            'famille_document_id' => ['nullable', 'integer', Rule::exists('familles_documents', 'id')->where('cabinet_id', $this->cabinetId())],
            'nature' => ['nullable', Rule::in(TypeDocument::NATURES)],
            'journal_code' => ['nullable', 'string', 'max:10'],
            'actif' => ['boolean'],
        ];
    }

    protected function suppressionInterdite(Model $modele): ?string
    {
        return Document::withoutGlobalScopes()->where('type_document_id', $modele->getKey())->exists()
            ? 'Ce type est utilisé par des documents : désactivez-le plutôt.'
            : null;
    }
}
