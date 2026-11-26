<?php

namespace App\Domains\Accounting\Models;

use App\Domains\Accounting\Enums\TypeTaxe;
use App\Domains\Core\Concerns\BelongsToCabinet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Taux de taxe (TVA, FODEC, timbre, retenue à la source…) avec période de validité.
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property TypeTaxe $type
 * @property string|null $taux
 * @property string|null $montant_fixe
 * @property string|null $compte_numero
 * @property Carbon $effet_debut
 * @property Carbon|null $effet_fin
 */
class TauxTaxe extends Model
{
    use BelongsToCabinet, LogsActivity;

    protected $table = 'taux_taxes';

    protected $fillable = ['cabinet_id', 'code', 'libelle', 'type', 'taux', 'montant_fixe', 'compte_numero', 'effet_debut', 'effet_fin'];

    protected function casts(): array
    {
        return [
            'type' => TypeTaxe::class,
            'taux' => 'decimal:4',
            'montant_fixe' => 'decimal:3',
            'effet_debut' => 'date',
            'effet_fin' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    /**
     * Taux en vigueur à une date donnée.
     *
     * @param  Builder<TauxTaxe>  $query
     */
    public function scopeEnVigueurLe(Builder $query, Carbon|string $date): void
    {
        $date = Carbon::parse($date)->toDateString();

        $query->whereDate('effet_debut', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('effet_fin')->orWhereDate('effet_fin', '>=', $date));
    }
}
