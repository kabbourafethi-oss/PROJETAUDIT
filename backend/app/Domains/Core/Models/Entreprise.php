<?php

namespace App\Domains\Core\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Enums\RegimeFiscal;
use App\Domains\Core\Enums\StatutEntreprise;
use Database\Factories\EntrepriseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Entreprise cliente (« dossier »).
 *
 * @property int $id
 * @property int $cabinet_id
 * @property string $code
 * @property string $raison_sociale
 * @property RegimeFiscal $regime_fiscal
 * @property StatutEntreprise $statut
 * @property Carbon|null $date_creation
 * @property string|null $capital
 * @property int|null $devise_id
 */
class Entreprise extends Model
{
    /** @use HasFactory<EntrepriseFactory> */
    use BelongsToCabinet, HasFactory, LogsActivity, SoftDeletes;

    /** Valeurs par défaut (alignées sur la base) pour les instances non rechargées. */
    protected $attributes = ['statut' => 'actif', 'regime_fiscal' => 'reel', 'assujetti_tva' => true];

    protected $fillable = [
        'cabinet_id', 'code', 'raison_sociale', 'nom_commercial', 'matricule_fiscal', 'rne',
        'forme_juridique_id', 'activite_id', 'devise_id',
        'regime_fiscal', 'assujetti_tva', 'adresse', 'ville', 'date_creation', 'capital',
        'responsable_id', 'statut', 'couleur',
    ];

    protected function casts(): array
    {
        return [
            'regime_fiscal' => RegimeFiscal::class,
            'statut' => StatutEntreprise::class,
            'assujetti_tva' => 'boolean',
            'date_creation' => 'date',
            'capital' => 'decimal:3',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    /** @return HasMany<Exercice, $this> */
    public function exercices(): HasMany
    {
        return $this->hasMany(Exercice::class);
    }

    /** @return BelongsTo<User, $this> */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    /** @return BelongsTo<FormeJuridique, $this> */
    public function formeJuridique(): BelongsTo
    {
        return $this->belongsTo(FormeJuridique::class);
    }

    /** @return BelongsTo<Activite, $this> */
    public function activite(): BelongsTo
    {
        return $this->belongsTo(Activite::class);
    }

    /** @return BelongsTo<Devise, $this> */
    public function devise(): BelongsTo
    {
        return $this->belongsTo(Devise::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function collaborateurs(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * Restreint aux dossiers visibles par l'utilisateur :
     * tous pour admin/expert, sinon uniquement les dossiers affectés.
     *
     * @param  Builder<Entreprise>  $query
     */
    public function scopeAccessiblesPar(Builder $query, User $user): void
    {
        if ($user->voitTousLesDossiers()) {
            return;
        }

        $query->whereHas('collaborateurs', fn (Builder $q) => $q->whereKey($user->id));
    }

    public function estAccessiblePar(User $user): bool
    {
        if ($this->cabinet_id !== $user->cabinet_id) {
            return false;
        }

        return $user->voitTousLesDossiers()
            || $this->collaborateurs()->whereKey($user->id)->exists();
    }

    protected static function newFactory(): EntrepriseFactory
    {
        return EntrepriseFactory::new();
    }
}
