<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;

/**
 * Mémo : catégorie de classement des opérandes et rubriques (BRUT, IMPOT, COTISATION, TRANCHE…).
 *
 * @property int $id
 * @property int $entreprise_id
 * @property string $code
 * @property string $libelle
 */
class MemoPaie extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'memos_paie';

    protected $fillable = ['cabinet_id', 'entreprise_id', 'code', 'libelle'];
}
