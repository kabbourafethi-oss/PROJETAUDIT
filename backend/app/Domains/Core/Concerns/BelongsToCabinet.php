<?php

namespace App\Domains\Core\Concerns;

use App\Domains\Core\Models\Cabinet;
use App\Domains\Core\Scopes\CabinetScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * À utiliser sur tout modèle métier portant une colonne cabinet_id.
 * - applique le CabinetScope (isolation des tenants) ;
 * - renseigne cabinet_id à la création à partir de l'utilisateur connecté.
 *
 * @mixin Model
 */
trait BelongsToCabinet
{
    public static function bootBelongsToCabinet(): void
    {
        static::addGlobalScope(new CabinetScope);

        static::creating(function (Model $model): void {
            if ($model->getAttribute('cabinet_id') === null && Auth::user() !== null) {
                $model->setAttribute('cabinet_id', Auth::user()->cabinet_id);
            }
        });
    }

    /** @return BelongsTo<Cabinet, $this> */
    public function cabinet(): BelongsTo
    {
        return $this->belongsTo(Cabinet::class);
    }
}
