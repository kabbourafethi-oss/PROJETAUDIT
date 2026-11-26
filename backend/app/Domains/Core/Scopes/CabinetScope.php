<?php

namespace App\Domains\Core\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Filtre automatiquement les requêtes sur le cabinet de l'utilisateur connecté.
 * Sans utilisateur connecté (console, seeders, jobs), aucun filtre n'est appliqué :
 * les jobs doivent donc toujours filtrer explicitement par cabinet_id.
 *
 * @implements Scope<Model>
 */
class CabinetScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $user = Auth::user();

        if ($user !== null) {
            $builder->where($model->qualifyColumn('cabinet_id'), $user->cabinet_id);
        }
    }
}
