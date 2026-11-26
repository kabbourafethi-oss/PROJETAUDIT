<?php

namespace App\Domains\Accounting\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modèle d'état financier du cabinet (bilan actif / passif, état de résultat, flux).
 *
 * @property int $id
 * @property int $cabinet_id
 * @property string $code
 * @property string $libelle
 * @property string $type
 * @property string|null $comptes_tresorerie
 */
class ModeleEtat extends Model
{
    use BelongsToCabinet;

    protected $table = 'modeles_etats';

    protected $fillable = ['cabinet_id', 'code', 'libelle', 'type', 'comptes_tresorerie'];

    /** @return HasMany<RubriqueEtat, $this> */
    public function rubriques(): HasMany
    {
        return $this->hasMany(RubriqueEtat::class)->orderBy('ordre');
    }
}
