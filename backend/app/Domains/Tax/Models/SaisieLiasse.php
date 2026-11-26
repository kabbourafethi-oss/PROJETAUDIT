<?php

namespace App\Domains\Tax\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Valeur saisie (ou forcée) d'une ligne de liasse.
 *
 * @property int $id
 * @property int $liasse_fiscale_id
 * @property string $code
 * @property string $valeur
 */
class SaisieLiasse extends Model
{
    protected $table = 'saisies_liasse';

    public $timestamps = false;

    protected $fillable = ['liasse_fiscale_id', 'code', 'valeur'];

    protected function casts(): array
    {
        return ['valeur' => 'decimal:3'];
    }
}
