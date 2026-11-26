<?php

namespace App\Domains\Bank\Models;

use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\LigneEcriture;
use App\Domains\Accounting\Models\Tiers;
use App\Support\Montant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Ligne de relevé. Sens du point de vue de la BANQUE :
 *   débit  = sortie d'argent  ↔ crédit du compte 532 en comptabilité ;
 *   crédit = entrée d'argent  ↔ débit du compte 532.
 * Isolée par cabinet via son compte bancaire.
 *
 * @property int $id
 * @property int $releve_id
 * @property int $compte_bancaire_id
 * @property Carbon $date
 * @property string $libelle
 * @property string|null $reference
 * @property string $debit
 * @property string $credit
 * @property string|null $solde
 * @property string $empreinte
 * @property string $statut a_traiter | rapprochee | ignoree
 * @property int|null $regle_id
 * @property int|null $compte_id
 * @property int|null $tiers_id
 * @property string|null $libelle_ecriture
 * @property int|null $ligne_ecriture_id
 * @property int|null $ecriture_id
 */
class LigneReleve extends Model
{
    protected $table = 'lignes_releve';

    protected $attributes = ['debit' => '0.000', 'credit' => '0.000', 'statut' => 'a_traiter'];

    protected $fillable = [
        'releve_id', 'compte_bancaire_id', 'date', 'libelle', 'reference', 'debit', 'credit', 'solde', 'empreinte',
        'statut', 'regle_id', 'compte_id', 'tiers_id', 'libelle_ecriture', 'ligne_ecriture_id', 'ecriture_id',
    ];

    protected function casts(): array
    {
        return ['date' => 'date', 'debit' => 'decimal:3', 'credit' => 'decimal:3', 'solde' => 'decimal:3'];
    }

    /** Entrée d'argent sur le compte bancaire. */
    public function estEntree(): bool
    {
        return Montant::de($this->credit)->isPositive();
    }

    /** Montant absolu de la ligne. */
    public function montant(): string
    {
        return $this->estEntree() ? $this->credit : $this->debit;
    }

    /** @return BelongsTo<CompteBancaire, $this> */
    public function compteBancaire(): BelongsTo
    {
        return $this->belongsTo(CompteBancaire::class);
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

    /** @return BelongsTo<LigneEcriture, $this> */
    public function ligneEcriture(): BelongsTo
    {
        return $this->belongsTo(LigneEcriture::class);
    }
}
