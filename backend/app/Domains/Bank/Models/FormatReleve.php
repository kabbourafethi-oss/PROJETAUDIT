<?php

namespace App\Domains\Bank\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use Illuminate\Database\Eloquent\Model;

/**
 * Format d'import d'un relevé (par banque) : correspondance des colonnes du fichier.
 *
 * Champs du mapping : date, libelle, reference, debit, credit, montant (si signé), solde.
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property string|null $separateur
 * @property int $ligne_entete
 * @property string $format_date
 * @property array<string, string> $mapping
 * @property bool $montant_signe
 */
class FormatReleve extends Model
{
    use BelongsToCabinet;

    protected $table = 'formats_releves';

    protected $attributes = ['ligne_entete' => 1, 'format_date' => 'd/m/Y', 'montant_signe' => false];

    protected $fillable = ['cabinet_id', 'code', 'libelle', 'banque', 'separateur', 'ligne_entete', 'format_date', 'mapping', 'montant_signe'];

    protected function casts(): array
    {
        return ['mapping' => 'array', 'montant_signe' => 'boolean', 'ligne_entete' => 'integer'];
    }
}
