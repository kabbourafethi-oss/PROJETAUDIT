<?php

namespace App\Domains\Bank\Http\Controllers;

use App\Domains\Bank\Models\RegleAffectation;
use App\Domains\Core\Http\Controllers\ReferentielController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Règles d'affectation des lignes de relevé (motif de libellé → compte / tiers / libellé).
 *
 * @extends ReferentielController<RegleAffectation>
 */
class RegleAffectationController extends ReferentielController
{
    protected string $droitEcriture = 'ecrire-dossier';

    protected bool $parDossier = true;

    protected array $recherche = ['nom', 'motif'];

    protected array $tris = ['priorite', 'nom'];

    protected array $relations = ['compte:id,numero,libelle', 'tiers:id,code,nom'];

    protected function modele(): string
    {
        return RegleAffectation::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        $entreprise = $this->contexte->entreprise()->id;

        return [
            'nom' => ['required', 'string', 'max:255'],
            'motif' => ['required', 'string', 'max:255', function (string $attr, mixed $valeur, \Closure $echec) use ($request) {
                if ($request->input('mode') === 'regex' && @preg_match('~'.str_replace('~', '\~', (string) $valeur).'~iu', '') === false) {
                    $echec('Expression régulière invalide.');
                }
            }],
            'mode' => ['required', 'in:contient,commence,regex'],
            'sens' => ['required', 'in:entree,sortie,tous'],
            'compte_id' => ['required', 'integer', Rule::exists('plan_comptable', 'id')->where('entreprise_id', $entreprise)],
            'tiers_id' => ['nullable', 'integer', Rule::exists('tiers', 'id')->where('entreprise_id', $entreprise)],
            'libelle' => ['nullable', 'string', 'max:255'],
            'priorite' => ['required', 'integer', 'between:1,999'],
            'actif' => ['boolean'],
        ];
    }
}
