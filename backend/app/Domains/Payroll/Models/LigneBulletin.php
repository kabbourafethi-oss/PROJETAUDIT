<?php

namespace App\Domains\Payroll\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ligne d'un bulletin (rubrique calculée). Isolée par cabinet via son bulletin.
 *
 * @property int $id
 * @property int $bulletin_paie_id
 * @property int $ordre
 * @property string $code
 * @property string $libelle
 * @property string $sens
 * @property string|null $nombre
 * @property string|null $base
 * @property string|null $taux
 * @property string $montant
 * @property bool $imprimable
 */
class LigneBulletin extends Model
{
    protected $table = 'lignes_bulletin';

    public $timestamps = false;

    protected $fillable = ['bulletin_paie_id', 'ordre', 'code', 'libelle', 'sens', 'nombre', 'base', 'taux', 'montant', 'imprimable'];

    protected function casts(): array
    {
        return ['ordre' => 'integer', 'nombre' => 'decimal:4', 'base' => 'decimal:3', 'taux' => 'decimal:4', 'montant' => 'decimal:3', 'imprimable' => 'boolean'];
    }
}
