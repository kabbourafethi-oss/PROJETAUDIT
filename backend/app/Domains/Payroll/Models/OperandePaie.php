<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use App\Domains\Payroll\Enums\TypeOperande;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Opérande de paie : valeur nommée utilisée par les formules des rubriques.
 * Versionné par date d'effet (effet_debut / effet_fin nuls = toujours valable).
 * La structure de `definition` dépend du type (voir TypeOperande).
 *
 * @property int $id
 * @property int $entreprise_id
 * @property string $code
 * @property string $libelle
 * @property TypeOperande $type
 * @property string|null $memo
 * @property array<string, mixed> $definition
 * @property Carbon|null $effet_debut
 * @property Carbon|null $effet_fin
 */
class OperandePaie extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'operandes_paie';

    protected $fillable = ['cabinet_id', 'entreprise_id', 'code', 'libelle', 'type', 'memo', 'definition', 'effet_debut', 'effet_fin'];

    protected function casts(): array
    {
        return ['type' => TypeOperande::class, 'definition' => 'array', 'effet_debut' => 'date', 'effet_fin' => 'date'];
    }

    /** @param Builder<OperandePaie> $query */
    public function scopeEnVigueurLe(Builder $query, Carbon|string $date): void
    {
        $date = Carbon::parse($date)->toDateString();

        $query->where(fn (Builder $q) => $q->whereNull('effet_debut')->orWhereDate('effet_debut', '<=', $date))
            ->where(fn (Builder $q) => $q->whereNull('effet_fin')->orWhereDate('effet_fin', '>=', $date));
    }
}
