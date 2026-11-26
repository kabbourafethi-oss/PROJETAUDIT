<?php

namespace App\Domains\Core\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $code
 * @property string $libelle
 */
class FormeJuridique extends Model
{
    use BelongsToCabinet, SoftDeletes;

    protected $table = 'formes_juridiques';

    protected $fillable = ['cabinet_id', 'code', 'libelle'];
}
