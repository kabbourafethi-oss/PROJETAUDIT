<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Enums\TypeJournal;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Core\Support\Formats;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** @extends ReferentielController<Journal> */
class JournalController extends ReferentielController
{
    protected string $droitEcriture = 'ecrire-dossier';

    protected bool $parDossier = true;

    protected array $filtres = ['type', 'famille_id', 'actif'];

    protected array $relations = ['famille:id,code,libelle', 'contrepartie:id,numero,libelle'];

    protected function modele(): string
    {
        return Journal::class;
    }

    protected function suppressionInterdite(Model $modele): ?string
    {
        return Ecriture::where('journal_id', $modele->getKey())->exists()
            ? 'Ce journal contient des écritures. Désactivez-le plutôt que de le supprimer.'
            : null;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        $entreprise = $this->contexte->entreprise()->id;

        return [
            'code' => ['required', 'string', 'regex:'.Formats::CODE_COURT, $this->unique('journaux', 'code', $existant)],
            'libelle' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(TypeJournal::class)],
            'famille_id' => ['nullable', 'integer', Rule::exists('familles_journaux', 'id')->where('entreprise_id', $entreprise)],
            'contrepartie_id' => [
                'nullable',
                Rule::requiredIf(fn () => TypeJournal::tryFrom((string) $request->input('type'))?->exigeContrepartie() ?? false),
                'integer',
                Rule::exists('plan_comptable', 'id')->where('entreprise_id', $entreprise)->whereNull('deleted_at'),
            ],
            'actif' => ['boolean'],
            'controle_doublon' => ['boolean'],
            'numerotation' => ['sometimes', Rule::in(['annuelle', 'mensuelle'])],
            'provisoire' => ['boolean'],
            'integre' => ['boolean'],
        ];
    }

    /** La numérotation ne change plus une fois des pièces enregistrées (numéros déjà attribués). */
    protected function preparer(array $donnees, ?Model $existant): array
    {
        if ($existant instanceof Journal && isset($donnees['numerotation']) && $donnees['numerotation'] !== $existant->numerotation
            && Ecriture::where('journal_id', $existant->id)->exists()) {
            throw ValidationException::withMessages(['numerotation' => 'Ce journal contient des écritures : sa numérotation ne peut plus changer.']);
        }

        return parent::preparer($donnees, $existant);
    }
}
