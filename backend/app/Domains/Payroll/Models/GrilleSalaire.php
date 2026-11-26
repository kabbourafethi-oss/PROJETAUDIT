<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Ligne de grille de salaires d'une convention : salaire de base minimal d'une catégorie /
 * d'un échelon à partir d'une date.
 *
 * @property int $id
 * @property int $convention_id
 * @property string $categorie
 * @property string $echelon
 * @property string $salaire_base
 * @property Carbon $effet_debut
 */
class GrilleSalaire extends Model
{
    use BelongsToCabinet;

    protected $table = 'grilles_salaires';

    protected $fillable = ['cabinet_id', 'convention_id', 'categorie', 'echelon', 'salaire_base', 'effet_debut'];

    protected function casts(): array
    {
        return ['salaire_base' => 'decimal:3', 'effet_debut' => 'date'];
    }

    /** @return BelongsTo<ConventionCollective, $this> */
    public function convention(): BelongsTo
    {
        return $this->belongsTo(ConventionCollective::class, 'convention_id');
    }
}
