<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Enums\TypeTiers;
use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Tiers;
use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Core\Support\Formats;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** @extends ReferentielController<Tiers> */
class TiersController extends ReferentielController
{
    protected string $droitEcriture = 'ecrire-dossier';

    protected bool $parDossier = true;

    protected array $recherche = ['code', 'nom', 'matricule_fiscal'];

    protected array $tris = ['code', 'nom'];

    protected array $filtres = ['type', 'compte_id', 'actif'];

    protected array $relations = ['compte:id,numero,libelle'];

    protected function modele(): string
    {
        return Tiers::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return [
            'type' => ['required', Rule::enum(TypeTiers::class)],
            'code' => ['required', 'string', 'max:20', $this->unique('tiers', 'code', $existant)],
            'nom' => ['required', 'string', 'max:255'],
            'matricule_fiscal' => ['nullable', 'string', 'regex:'.Formats::MATRICULE_FISCAL],
            'compte_id' => [
                'required', 'integer',
                Rule::exists('plan_comptable', 'id')
                    ->where('entreprise_id', $this->contexte->entreprise()->id)
                    ->where('collectif', true)
                    ->whereNull('deleted_at'),
            ],
            'adresse' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'delai_paiement_jours' => ['nullable', 'integer', 'between:0,365'],
            'actif' => ['boolean'],
        ];
    }

    protected function preparer(array $donnees, ?Model $existant): array
    {
        $attendu = TypeTiers::from((string) $donnees['type'])->typeCompteAttendu();
        $compte = Compte::findOrFail($donnees['compte_id']);

        if ($attendu !== null && $compte->type !== $attendu) {
            throw ValidationException::withMessages([
                'compte_id' => "Le compte {$compte->numero} n'est pas un compte collectif de type « {$attendu->value} ».",
            ]);
        }

        return $donnees;
    }
}
