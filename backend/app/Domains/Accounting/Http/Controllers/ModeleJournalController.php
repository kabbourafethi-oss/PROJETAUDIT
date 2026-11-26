<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Enums\TypeJournal;
use App\Domains\Accounting\Models\ModeleJournal;
use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Core\Support\Formats;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** @extends ReferentielController<ModeleJournal> */
class ModeleJournalController extends ReferentielController
{
    protected array $filtres = ['type'];

    protected function modele(): string
    {
        return ModeleJournal::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        $cabinet = $this->cabinetId();

        return [
            'code' => ['required', 'string', 'regex:'.Formats::CODE_COURT, $this->unique('modeles_journaux', 'code', $existant)],
            'libelle' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(TypeJournal::class)],
            'famille_code' => ['nullable', Rule::exists('modeles_familles_journaux', 'code')->where('cabinet_id', $cabinet)],
            'contrepartie_numero' => [
                'nullable',
                Rule::requiredIf(fn () => TypeJournal::tryFrom((string) $request->input('type'))?->exigeContrepartie() ?? false),
                Rule::exists('modeles_comptes', 'numero')->where('cabinet_id', $cabinet),
            ],
        ];
    }
}
