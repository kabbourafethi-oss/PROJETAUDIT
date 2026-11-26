<?php

namespace App\Domains\Core\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Enums\StatutPeriode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Période (mois) d'un exercice : ouverte → verrouillée → clôturée.
 *
 * @property int $id
 * @property int $exercice_id
 * @property int $numero
 * @property Carbon $date_debut
 * @property Carbon $date_fin
 * @property StatutPeriode $statut
 */
class Periode extends Model
{
    use BelongsToCabinet;

    protected $fillable = ['cabinet_id', 'exercice_id', 'numero', 'date_debut', 'date_fin', 'statut'];

    protected function casts(): array
    {
        return [
            'numero' => 'integer',
            'date_debut' => 'date',
            'date_fin' => 'date',
            'statut' => StatutPeriode::class,
        ];
    }

    /** @return BelongsTo<Exercice, $this> */
    public function exercice(): BelongsTo
    {
        return $this->belongsTo(Exercice::class);
    }
}
