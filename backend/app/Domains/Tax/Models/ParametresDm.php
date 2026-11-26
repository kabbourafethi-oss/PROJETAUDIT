<?php

namespace App\Domains\Tax\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèle d'intégration de la DM : journal, compte de paiement, compte de crédit de TVA, jour d'échéance.
 *
 * @property int $id
 * @property int $entreprise_id
 * @property string $journal_code
 * @property string $compte_paiement
 * @property string $compte_credit_tva
 * @property int $jour_echeance
 */
class ParametresDm extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'parametres_dm';

    protected $attributes = ['journal_code' => 'OD', 'compte_paiement' => '532', 'compte_credit_tva' => '43668', 'jour_echeance' => 28];

    protected $fillable = ['cabinet_id', 'entreprise_id', 'journal_code', 'compte_paiement', 'compte_credit_tva', 'jour_echeance'];

    protected function casts(): array
    {
        return ['jour_echeance' => 'integer'];
    }
}
