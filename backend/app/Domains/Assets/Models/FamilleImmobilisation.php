<?php

namespace App\Domains\Assets\Models;

use App\Domains\Accounting\Models\Compte;
use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Famille d'immobilisation du dossier : comptes (immobilisation, amortissement, dotation),
 * durée et méthode proposées par défaut aux fiches.
 *
 * @property int $id
 * @property int $entreprise_id
 * @property string $code
 * @property string $libelle
 * @property int $compte_immobilisation_id
 * @property int $compte_amortissement_id
 * @property int $compte_dotation_id
 * @property int $duree_annees
 * @property string $methode
 */
class FamilleImmobilisation extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'familles_immobilisation';

    protected $attributes = ['methode' => 'lineaire'];

    protected $fillable = ['cabinet_id', 'entreprise_id', 'code', 'libelle', 'compte_immobilisation_id', 'compte_amortissement_id', 'compte_dotation_id', 'duree_annees', 'methode'];

    protected function casts(): array
    {
        return ['duree_annees' => 'integer'];
    }

    /** @return BelongsTo<Compte, $this> */
    public function compteImmobilisation(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'compte_immobilisation_id');
    }

    /** @return BelongsTo<Compte, $this> */
    public function compteAmortissement(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'compte_amortissement_id');
    }

    /** @return BelongsTo<Compte, $this> */
    public function compteDotation(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'compte_dotation_id');
    }

    /** @return HasMany<Immobilisation, $this> */
    public function immobilisations(): HasMany
    {
        return $this->hasMany(Immobilisation::class, 'famille_id');
    }
}
