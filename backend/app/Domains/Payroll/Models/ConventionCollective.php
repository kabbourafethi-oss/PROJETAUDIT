<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Convention collective sectorielle (référentiel du cabinet) et sa grille de salaires.
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 */
class ConventionCollective extends Model
{
    use BelongsToCabinet;

    protected $table = 'conventions_collectives';

    protected $fillable = ['cabinet_id', 'code', 'libelle'];

    /** @return HasMany<GrilleSalaire, $this> */
    public function grilles(): HasMany
    {
        return $this->hasMany(GrilleSalaire::class, 'convention_id');
    }

    /** Salaire de base minimal en vigueur à une date pour une catégorie / un échelon. */
    public function salaireMinimal(string $categorie, string $echelon, Carbon $date): ?string
    {
        return $this->grilles()
            ->where('categorie', $categorie)->where('echelon', $echelon)
            ->whereDate('effet_debut', '<=', $date->toDateString())
            ->orderByDesc('effet_debut')
            ->value('salaire_base');
    }
}
