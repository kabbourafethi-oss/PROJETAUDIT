<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Taux social du cabinet (CNSS par régime, FOPROLOS…), en pourcentage, avec période de validité.
 *
 * @property int $id
 * @property int $cabinet_id
 * @property string $code
 * @property string $libelle
 * @property string $taux_salarial
 * @property string $taux_patronal
 * @property Carbon $effet_debut
 * @property Carbon|null $effet_fin
 */
class TauxSocial extends Model
{
    use BelongsToCabinet;

    protected $table = 'taux_sociaux';

    protected $fillable = ['cabinet_id', 'code', 'libelle', 'taux_salarial', 'taux_patronal', 'effet_debut', 'effet_fin'];

    protected function casts(): array
    {
        return ['taux_salarial' => 'decimal:4', 'taux_patronal' => 'decimal:4', 'effet_debut' => 'date', 'effet_fin' => 'date'];
    }

    /** @param Builder<TauxSocial> $query */
    public function scopeEnVigueurLe(Builder $query, Carbon|string $date): void
    {
        $date = Carbon::parse($date)->toDateString();

        $query->whereDate('effet_debut', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('effet_fin')->orWhereDate('effet_fin', '>=', $date));
    }
}
