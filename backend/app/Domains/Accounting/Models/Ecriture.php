<?php

namespace App\Domains\Accounting\Models;

use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Enums\StatutEcriture;
use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use App\Domains\Core\Models\Exercice;
use App\Domains\Core\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * En-tête d'écriture comptable (pièce).
 * Une écriture validée est immuable : seule la contrepassation permet de la corriger.
 *
 * @property int $id
 * @property int $cabinet_id
 * @property int $entreprise_id
 * @property int $exercice_id
 * @property int $journal_id
 * @property int $numero_piece
 * @property int $mois_numerotation 0 en numérotation annuelle, sinon mois de la pièce
 * @property Carbon $date
 * @property Carbon|null $date_operation
 * @property string $libelle
 * @property string|null $reference
 * @property StatutEcriture $statut
 * @property SourceEcriture $source
 * @property int|null $contrepassation_de_id
 * @property Carbon|null $validated_at
 */
class Ecriture extends Model
{
    use BelongsToCabinet, BelongsToDossier, LogsActivity;

    protected $table = 'ecritures';

    protected $attributes = ['statut' => 'brouillard', 'source' => 'manuelle'];

    protected $fillable = [
        'cabinet_id', 'entreprise_id', 'exercice_id', 'journal_id', 'numero_piece', 'mois_numerotation', 'date', 'date_operation', 'libelle',
        'reference', 'statut', 'source', 'document_id', 'contrepassation_de_id', 'import_id',
        'created_by', 'validated_by', 'validated_at',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'date_operation' => 'date',
            'numero_piece' => 'integer',
            'mois_numerotation' => 'integer',
            'statut' => StatutEcriture::class,
            'source' => SourceEcriture::class,
            'validated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Garde-fou d'immuabilité, indépendant des contrôleurs.
        static::updating(function (Ecriture $e) {
            if ($e->getOriginal('statut') === StatutEcriture::Validee) {
                throw new LogicException("L'écriture validée {$e->numero_piece} ne peut pas être modifiée.");
            }
        });
        static::deleting(function (Ecriture $e) {
            if ($e->getOriginal('statut') === StatutEcriture::Validee) {
                throw new LogicException("L'écriture validée {$e->numero_piece} ne peut pas être supprimée.");
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    public function estValidee(): bool
    {
        return $this->statut === StatutEcriture::Validee;
    }

    /** @return HasMany<LigneEcriture, $this> */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneEcriture::class)->orderBy('ordre');
    }

    /** @return BelongsTo<Journal, $this> */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /** @return BelongsTo<Exercice, $this> */
    public function exercice(): BelongsTo
    {
        return $this->belongsTo(Exercice::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Ecriture, $this> */
    public function contrepassationDe(): BelongsTo
    {
        return $this->belongsTo(Ecriture::class, 'contrepassation_de_id');
    }
}
