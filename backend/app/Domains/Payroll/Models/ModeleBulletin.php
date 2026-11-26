<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Modèle de bulletin : sélection de rubriques appliquée aux salariés qui y sont rattachés.
 *
 * @property int $id
 * @property int $entreprise_id
 * @property string $code
 * @property string $libelle
 */
class ModeleBulletin extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'modeles_bulletin';

    protected $fillable = ['cabinet_id', 'entreprise_id', 'code', 'libelle'];

    /** @return BelongsToMany<RubriquePaie, $this> */
    public function rubriques(): BelongsToMany
    {
        return $this->belongsToMany(RubriquePaie::class, 'modele_bulletin_rubrique', 'modele_bulletin_id', 'rubrique_paie_id');
    }
}
