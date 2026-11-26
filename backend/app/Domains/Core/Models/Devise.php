<?php

namespace App\Domains\Core\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property int $decimales
 * @property string|null $taux
 */
class Devise extends Model
{
    use BelongsToCabinet, SoftDeletes;

    protected $table = 'devises';

    protected $fillable = ['cabinet_id', 'code', 'libelle', 'symbole', 'decimales', 'taux'];

    protected function casts(): array
    {
        return ['decimales' => 'integer', 'taux' => 'decimal:6'];
    }
}
