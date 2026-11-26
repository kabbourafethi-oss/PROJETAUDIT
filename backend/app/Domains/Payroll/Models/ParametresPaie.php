<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;

/**
 * Paramètres de paie d'un dossier (onglet « Paramètre IRPP », taux AT et TFP…).
 *
 * @property int $id
 * @property int $entreprise_id
 * @property string $mode_irpp mensuel | ajuste
 * @property int $mois_reference
 * @property string $taux_accident_travail
 * @property string $taux_tfp
 * @property string $regime_defaut
 * @property string $heures_mensuelles
 */
class ParametresPaie extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'parametres_paie';

    protected $attributes = ['mode_irpp' => 'mensuel', 'mois_reference' => 12, 'taux_accident_travail' => '0.4000', 'taux_tfp' => '1.0000', 'regime_defaut' => 'CNSS_RG', 'heures_mensuelles' => '173.33'];

    protected $fillable = ['cabinet_id', 'entreprise_id', 'mode_irpp', 'mois_reference', 'taux_accident_travail', 'taux_tfp', 'regime_defaut', 'heures_mensuelles', 'jours_conge_mois', 'jours_semaine'];

    protected function casts(): array
    {
        return ['mois_reference' => 'integer', 'taux_accident_travail' => 'decimal:4', 'taux_tfp' => 'decimal:4', 'heures_mensuelles' => 'decimal:2', 'jours_conge_mois' => 'decimal:2', 'jours_semaine' => 'integer'];
    }
}
