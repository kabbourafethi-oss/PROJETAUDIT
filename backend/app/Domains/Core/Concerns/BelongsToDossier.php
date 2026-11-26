<?php

namespace App\Domains\Core\Concerns;

use App\Domains\Core\Models\Entreprise;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modèle rattaché à un dossier (entreprise_id). À combiner avec BelongsToCabinet.
 *
 * @mixin Model
 */
trait BelongsToDossier
{
    /** @return BelongsTo<Entreprise, $this> */
    public function entreprise(): BelongsTo
    {
        return $this->belongsTo(Entreprise::class);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeDuDossier(Builder $query, int $entrepriseId): void
    {
        $query->where($this->qualifyColumn('entreprise_id'), $entrepriseId);
    }
}
