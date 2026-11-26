<?php

namespace App\Domains\Assets\Models;

use App\Domains\Accounting\Models\Ecriture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Dotation comptabilisée (part d'une écriture de dotation ou de cession).
 * Supprimer l'écriture au brouillard supprime la dotation (clé étrangère en cascade).
 *
 * @property int $id
 * @property int $immobilisation_id
 * @property int $exercice_id
 * @property int $ecriture_id
 * @property Carbon $jusqu_au
 * @property string $montant
 * @property string $nature
 */
class Dotation extends Model
{
    protected $table = 'dotations';

    protected $fillable = ['immobilisation_id', 'exercice_id', 'ecriture_id', 'jusqu_au', 'montant', 'nature'];

    protected function casts(): array
    {
        return ['jusqu_au' => 'date', 'montant' => 'decimal:3'];
    }

    /** @return BelongsTo<Ecriture, $this> */
    public function ecriture(): BelongsTo
    {
        return $this->belongsTo(Ecriture::class);
    }
}
