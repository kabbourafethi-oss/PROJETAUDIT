<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Models\FamilleJournal;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Core\Support\Formats;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** @extends ReferentielController<FamilleJournal> */
class FamilleJournalController extends ReferentielController
{
    protected string $droitEcriture = 'ecrire-dossier';

    protected bool $parDossier = true;

    protected function modele(): string
    {
        return FamilleJournal::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return [
            'code' => ['required', 'string', 'regex:'.Formats::CODE_COURT, $this->unique('familles_journaux', 'code', $existant)],
            'libelle' => ['required', 'string', 'max:255'],
        ];
    }

    protected function suppressionInterdite(Model $modele): ?string
    {
        return Journal::where('famille_id', $modele->getKey())->exists()
            ? 'Des journaux appartiennent à cette famille.'
            : null;
    }
}
