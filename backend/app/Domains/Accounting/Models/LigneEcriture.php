<?php

namespace App\Domains\Accounting\Models;

use App\Domains\Accounting\Enums\StatutEcriture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Ligne d'écriture. Isolée par cabinet via son écriture (pas de cabinet_id propre) :
 * toujours la requêter à travers Ecriture ou avec une jointure sur ecritures.
 *
 * @property int $id
 * @property int $ecriture_id
 * @property int $ordre
 * @property int $compte_id
 * @property int|null $tiers_id
 * @property string|null $libelle
 * @property string $debit
 * @property string $credit
 * @property Carbon|null $echeance
 * @property int|null $lettrage_id
 */
class LigneEcriture extends Model
{
    protected $table = 'lignes_ecriture';

    public $timestamps = false;

    /** Champs de suivi modifiables même après validation (ils ne changent pas l'écriture). */
    public const CHAMPS_DE_SUIVI = ['lettrage_id', 'rapprochement_id'];

    protected $attributes = ['debit' => '0.000', 'credit' => '0.000'];

    protected $fillable = ['ecriture_id', 'ordre', 'compte_id', 'tiers_id', 'libelle', 'debit', 'credit', 'echeance', 'taux_taxe_id', 'operation_tresorerie_id', 'analytique'];

    protected function casts(): array
    {
        return [
            'ordre' => 'integer',
            'debit' => 'decimal:3',
            'credit' => 'decimal:3',
            'echeance' => 'date',
            'analytique' => 'array',
        ];
    }

    protected static function booted(): void
    {
        $estValidee = fn (LigneEcriture $ligne) => Ecriture::withoutGlobalScopes()->whereKey($ligne->ecriture_id)->toBase()->value('statut') === StatutEcriture::Validee->value;

        // Seuls le lettrage et le rapprochement peuvent évoluer sur une ligne validée.
        static::updating(function (LigneEcriture $ligne) use ($estValidee) {
            $champsModifies = array_keys($ligne->getDirty());
            if (array_diff($champsModifies, self::CHAMPS_DE_SUIVI) !== [] && $estValidee($ligne)) {
                throw new LogicException("Les lignes d'une écriture validée sont immuables.");
            }
        });
        static::deleting(function (LigneEcriture $ligne) use ($estValidee) {
            if ($estValidee($ligne)) {
                throw new LogicException("Les lignes d'une écriture validée sont immuables.");
            }
        });
    }

    /** @return BelongsTo<Ecriture, $this> */
    public function ecriture(): BelongsTo
    {
        return $this->belongsTo(Ecriture::class);
    }

    /** @return BelongsTo<Compte, $this> */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class);
    }

    /** @return BelongsTo<Tiers, $this> */
    public function tiers(): BelongsTo
    {
        return $this->belongsTo(Tiers::class);
    }

    /** @return BelongsTo<OperationTresorerie, $this> */
    public function operationTresorerie(): BelongsTo
    {
        return $this->belongsTo(OperationTresorerie::class);
    }
}
