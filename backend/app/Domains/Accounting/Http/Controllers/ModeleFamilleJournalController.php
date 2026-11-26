<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Models\ModeleFamilleJournal;
use App\Domains\Accounting\Models\ModeleJournal;
use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Core\Support\Formats;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** @extends ReferentielController<ModeleFamilleJournal> */
class ModeleFamilleJournalController extends ReferentielController
{
    protected function modele(): string
    {
        return ModeleFamilleJournal::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return [
            'code' => ['required', 'string', 'regex:'.Formats::CODE_COURT, $this->unique('modeles_familles_journaux', 'code', $existant)],
            'libelle' => ['required', 'string', 'max:255'],
        ];
    }

    protected function suppressionInterdite(Model $modele): ?string
    {
        return ModeleJournal::where('famille_code', $modele->getAttribute('code'))->exists()
            ? 'Des modèles de journaux utilisent cette famille.'
            : null;
    }
}
