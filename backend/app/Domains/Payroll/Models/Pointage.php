<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;

/**
 * Pointage mensuel d'un salarié (heures normales et supplémentaires).
 *
 * @property int $id
 * @property int $salarie_id
 * @property int $annee
 * @property int $mois
 * @property string $heures_normales
 * @property string $hs_125
 * @property string $hs_175
 */
class Pointage extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'pointages';

    protected $fillable = ['cabinet_id', 'entreprise_id', 'salarie_id', 'annee', 'mois', 'heures_normales', 'hs_125', 'hs_175'];

    protected function casts(): array
    {
        return ['annee' => 'integer', 'mois' => 'integer', 'heures_normales' => 'decimal:2', 'hs_125' => 'decimal:2', 'hs_175' => 'decimal:2'];
    }
}
