<?php

namespace App\Domains\Tax\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ligne d'annexe de la déclaration employeur (un bénéficiaire, une nature de retenue).
 *
 * @property int $id
 * @property int $declaration_id
 * @property int $ordre
 * @property int $annexe
 * @property string $code
 * @property int|null $salarie_id
 * @property int|null $tiers_id
 * @property string $nature_personne personne_physique | salarie | personne_morale
 * @property string|null $type_identifiant
 * @property string|null $identifiant
 * @property string $beneficiaire
 * @property string|null $adresse
 * @property string|null $situation_familiale
 * @property int|null $enfants
 * @property string|null $emploi
 * @property string|null $taux
 * @property string $assiette
 * @property string $retenue
 * @property string $css
 * @property string $net_servi
 * @property bool $manuelle
 */
class LigneDeclarationEmployeur extends Model
{
    protected $table = 'lignes_declaration_employeur';

    public $timestamps = false;

    protected $fillable = ['declaration_id', 'ordre', 'annexe', 'code', 'salarie_id', 'tiers_id', 'nature_personne', 'type_identifiant', 'identifiant', 'beneficiaire', 'adresse', 'situation_familiale', 'enfants', 'emploi', 'taux', 'assiette', 'retenue', 'css', 'net_servi', 'manuelle'];

    protected function casts(): array
    {
        return [
            'ordre' => 'integer', 'annexe' => 'integer', 'enfants' => 'integer', 'taux' => 'decimal:4', 'assiette' => 'decimal:3', 'retenue' => 'decimal:3',
            'css' => 'decimal:3', 'net_servi' => 'decimal:3', 'manuelle' => 'boolean',
        ];
    }
}
