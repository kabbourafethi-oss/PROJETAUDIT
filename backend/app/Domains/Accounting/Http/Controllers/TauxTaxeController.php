<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Enums\TypeTaxe;
use App\Domains\Accounting\Models\TauxTaxe;
use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Core\Support\Formats;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Taux de taxes du cabinet, avec période de validité. Deux versions d'un même code
 * ne peuvent pas se chevaucher dans le temps.
 *
 * @extends ReferentielController<TauxTaxe>
 */
class TauxTaxeController extends ReferentielController
{
    protected array $tris = ['code', 'libelle', 'effet_debut'];

    protected array $filtres = ['type', 'code'];

    protected function modele(): string
    {
        return TauxTaxe::class;
    }

    protected function filtrerIndex(Builder $query, Request $request): void
    {
        $request->validate(['en_vigueur_le' => ['nullable', 'date']]);

        if ($request->filled('en_vigueur_le')) {
            $query->enVigueurLe($request->string('en_vigueur_le')->toString());
        }
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        $fixe = TypeTaxe::tryFrom((string) $request->input('type'))?->estMontantFixe() ?? false;

        return [
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_]{1,20}$/'],
            'libelle' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(TypeTaxe::class)],
            'taux' => [Rule::requiredIf(! $fixe), 'nullable', 'decimal:0,4', 'between:0,100'],
            'montant_fixe' => [Rule::requiredIf($fixe), 'nullable', 'decimal:0,3', 'min:0'],
            'compte_numero' => ['nullable', 'string', 'regex:'.Formats::NUMERO_COMPTE],
            'effet_debut' => ['required', 'date'],
            'effet_fin' => ['nullable', 'date', 'after_or_equal:effet_debut'],
        ];
    }

    protected function preparer(array $donnees, ?Model $existant): array
    {
        $fixe = TypeTaxe::from((string) $donnees['type'])->estMontantFixe();
        $donnees[$fixe ? 'taux' : 'montant_fixe'] = null;

        $chevauchement = TauxTaxe::query()
            ->where('code', $donnees['code'])
            ->when($existant, fn (Builder $q) => $q->whereKeyNot($existant->getKey()))
            ->where(fn (Builder $q) => $q->whereNull('effet_fin')->orWhereDate('effet_fin', '>=', $donnees['effet_debut']))
            ->when($donnees['effet_fin'] ?? null, fn (Builder $q, $fin) => $q->whereDate('effet_debut', '<=', $fin))
            ->exists();

        if ($chevauchement) {
            throw ValidationException::withMessages([
                'effet_debut' => "Une autre version du taux {$donnees['code']} est déjà en vigueur sur cette période. Clôturez-la (date de fin) avant d'en créer une nouvelle.",
            ]);
        }

        return $donnees;
    }
}
