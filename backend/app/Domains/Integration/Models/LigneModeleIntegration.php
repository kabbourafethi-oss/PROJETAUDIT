<?php

namespace App\Domains\Integration\Models;

use App\Domains\Accounting\Models\Compte;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne d'un modèle d'intégration : un type de montant de la pièce porté sur un compte, dans un sens.
 * Sans compte, la ligne « Montant TTC » va au compte du tiers ; les autres doivent avoir un compte.
 *
 * @property int $id
 * @property int $modele_integration_id
 * @property int $ordre
 * @property string $type_montant
 * @property int|null $compte_id
 * @property int|null $operation_tresorerie_id
 * @property string $sens debit | credit | debit_credit
 * @property-read Compte|null $compte
 */
class LigneModeleIntegration extends Model
{
    protected $table = 'lignes_modele_integration';

    public $timestamps = false;

    protected $fillable = ['modele_integration_id', 'ordre', 'type_montant', 'compte_id', 'operation_tresorerie_id', 'sens'];

    protected function casts(): array
    {
        return ['ordre' => 'integer'];
    }

    /** @return BelongsTo<Compte, $this> */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class);
    }
}
