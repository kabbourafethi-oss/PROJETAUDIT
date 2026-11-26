<?php

namespace App\Domains\Tax\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;

/**
 * Ligne de la liasse fiscale d'un dossier (code F6001… repris de Kompta).
 *
 * @property int $id
 * @property int $entreprise_id
 * @property string $formulaire actif | passif | resultat | flux | fiscal
 * @property int $ordre
 * @property string $code
 * @property string $libelle
 * @property string $type RUBRIQUE | COMPTE | SAISIE_MANUELLE | COMPTE_SAISIE | FORMULE | FORMULE_SAISIE
 * @property int $niveau
 * @property string|null $parent_code
 * @property string $calcul
 * @property string $sens
 * @property string|null $plages
 * @property string|null $formule
 */
class LigneLiasse extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    public const CALCULS = ['solde', 'mouvement', 'variation', 'total', 'total_positif', 'total_negatif', 'tresorerie_debut', 'tresorerie_fin', 'saisie'];

    protected $table = 'lignes_liasse';

    public $timestamps = false;

    protected $fillable = ['cabinet_id', 'entreprise_id', 'formulaire', 'ordre', 'code', 'libelle', 'type', 'niveau', 'parent_code', 'calcul', 'sens', 'plages', 'formule'];

    protected function casts(): array
    {
        return ['ordre' => 'integer', 'niveau' => 'integer'];
    }
}
