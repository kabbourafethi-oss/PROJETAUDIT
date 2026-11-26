<?php

namespace App\Domains\Tax\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;

/**
 * Rattachement explicite d'une ligne d'écriture à une rubrique DM (null : ligne exclue de la DM).
 *
 * @property int $id
 * @property int $ligne_ecriture_id
 * @property int|null $rubrique_dm_id
 */
class AffectationDm extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'affectations_dm';

    protected $fillable = ['cabinet_id', 'entreprise_id', 'ligne_ecriture_id', 'rubrique_dm_id'];
}
