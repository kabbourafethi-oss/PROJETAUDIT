<?php

namespace App\Domains\Accounting\Models;

use App\Domains\Accounting\Enums\TypeJournal;
use App\Domains\Core\Concerns\BelongsToCabinet;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property TypeJournal $type
 * @property string|null $famille_code
 * @property string|null $contrepartie_numero
 */
class ModeleJournal extends Model
{
    use BelongsToCabinet;

    protected $table = 'modeles_journaux';

    protected $fillable = ['cabinet_id', 'code', 'libelle', 'type', 'famille_code', 'contrepartie_numero'];

    protected function casts(): array
    {
        return ['type' => TypeJournal::class];
    }
}
