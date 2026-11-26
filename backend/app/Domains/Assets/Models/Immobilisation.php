<?php

namespace App\Domains\Assets\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Fiche d'immobilisation.
 *
 * @property int $id
 * @property int $cabinet_id
 * @property int $entreprise_id
 * @property int $famille_id
 * @property string $code
 * @property string $libelle
 * @property Carbon $date_acquisition
 * @property Carbon $date_mise_en_service
 * @property string $valeur_origine
 * @property string $methode
 * @property int $duree_annees
 * @property string|null $fournisseur
 * @property string|null $reference_facture
 * @property Carbon|null $date_cession
 * @property string|null $prix_cession
 * @property int|null $ecriture_cession_id
 */
class Immobilisation extends Model
{
    use BelongsToCabinet, BelongsToDossier, LogsActivity, SoftDeletes;

    protected $table = 'immobilisations';

    protected $fillable = [
        'cabinet_id', 'entreprise_id', 'famille_id', 'code', 'libelle', 'date_acquisition', 'date_mise_en_service',
        'valeur_origine', 'methode', 'duree_annees', 'fournisseur', 'reference_facture', 'date_cession', 'prix_cession', 'ecriture_cession_id',
    ];

    protected function casts(): array
    {
        return [
            'date_acquisition' => 'date',
            'date_mise_en_service' => 'date',
            'date_cession' => 'date',
            'valeur_origine' => 'decimal:3',
            'prix_cession' => 'decimal:3',
            'duree_annees' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    public function estCedee(): bool
    {
        return $this->date_cession !== null;
    }

    /** @return BelongsTo<FamilleImmobilisation, $this> */
    public function famille(): BelongsTo
    {
        return $this->belongsTo(FamilleImmobilisation::class, 'famille_id');
    }

    /** @return HasMany<Dotation, $this> */
    public function dotations(): HasMany
    {
        return $this->hasMany(Dotation::class);
    }
}
