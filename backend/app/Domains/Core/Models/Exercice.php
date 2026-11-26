<?php

namespace App\Domains\Core\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Enums\StatutExercice;
use Database\Factories\ExerciceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Exercice comptable d'une entreprise.
 *
 * @property int $id
 * @property int $entreprise_id
 * @property string $code
 * @property Carbon $date_debut
 * @property Carbon $date_fin
 * @property StatutExercice $statut
 */
class Exercice extends Model
{
    /** @use HasFactory<ExerciceFactory> */
    use BelongsToCabinet, HasFactory, LogsActivity;

    /** Valeurs par défaut (alignées sur la base) pour les instances non rechargées. */
    protected $attributes = ['statut' => 'ouvert'];

    protected $fillable = ['cabinet_id', 'entreprise_id', 'code', 'date_debut', 'date_fin', 'statut', 'exercice_precedent_id'];

    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
            'statut' => StatutExercice::class,
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    /** @return BelongsTo<Entreprise, $this> */
    public function entreprise(): BelongsTo
    {
        return $this->belongsTo(Entreprise::class);
    }

    /** @return HasMany<Periode, $this> */
    public function periodes(): HasMany
    {
        return $this->hasMany(Periode::class)->orderBy('numero');
    }

    /** @return BelongsTo<Exercice, $this> */
    public function precedent(): BelongsTo
    {
        return $this->belongsTo(Exercice::class, 'exercice_precedent_id');
    }

    protected static function newFactory(): ExerciceFactory
    {
        return ExerciceFactory::new();
    }
}
