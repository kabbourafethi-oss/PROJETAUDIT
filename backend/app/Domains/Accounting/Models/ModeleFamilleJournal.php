<?php

namespace App\Domains\Accounting\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $libelle
 */
class ModeleFamilleJournal extends Model
{
    use BelongsToCabinet;

    protected $table = 'modeles_familles_journaux';

    protected $fillable = ['cabinet_id', 'code', 'libelle'];
}
