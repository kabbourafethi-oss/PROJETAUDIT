<?php

namespace App\Domains\Tax\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ligne d'une déclaration mensuelle (montant d'une rubrique).
 *
 * @property int $id
 * @property int $declaration_id
 * @property int|null $rubrique_dm_id
 * @property int $ordre
 * @property string $code
 * @property string $libelle
 * @property string $section
 * @property string|null $code_rapport
 * @property string $assiette
 * @property string|null $taux
 * @property string $montant
 * @property bool $saisie
 */
class LigneDeclarationMensuelle extends Model
{
    protected $table = 'lignes_declaration_mensuelle';

    public $timestamps = false;

    protected $fillable = ['declaration_id', 'rubrique_dm_id', 'ordre', 'code', 'libelle', 'section', 'code_rapport', 'assiette', 'taux', 'montant', 'saisie'];

    protected function casts(): array
    {
        return ['ordre' => 'integer', 'assiette' => 'decimal:3', 'taux' => 'decimal:4', 'montant' => 'decimal:3', 'saisie' => 'boolean'];
    }
}
