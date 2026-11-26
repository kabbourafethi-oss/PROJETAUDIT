<?php

namespace App\Domains\Accounting\Models;

use App\Domains\Accounting\Enums\TypeJournal;
use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property int $entreprise_id
 * @property int|null $famille_id
 * @property string $code
 * @property string $libelle
 * @property TypeJournal $type
 * @property int|null $contrepartie_id
 * @property bool $actif
 * @property bool $controle_doublon n° de document unique dans le journal et l'exercice
 * @property string $numerotation annuelle | mensuelle
 * @property bool $provisoire écritures non validables (simulations, brouillons permanents)
 * @property bool $integre alimenté par intégration uniquement (pas de saisie manuelle)
 */
class Journal extends Model
{
    use BelongsToCabinet, BelongsToDossier, LogsActivity, SoftDeletes;

    protected $table = 'journaux';

    /** Valeurs par défaut (alignées sur la base) pour les instances non rechargées. */
    protected $attributes = ['actif' => true, 'controle_doublon' => false, 'numerotation' => 'mensuelle', 'provisoire' => false, 'integre' => false];

    protected $fillable = [
        'cabinet_id', 'entreprise_id', 'famille_id', 'code', 'libelle', 'type', 'contrepartie_id', 'actif',
        'controle_doublon', 'numerotation', 'provisoire', 'integre',
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeJournal::class, 'actif' => 'boolean', 'controle_doublon' => 'boolean',
            'provisoire' => 'boolean', 'integre' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    /** @return BelongsTo<FamilleJournal, $this> */
    public function famille(): BelongsTo
    {
        return $this->belongsTo(FamilleJournal::class, 'famille_id');
    }

    /** @return BelongsTo<Compte, $this> */
    public function contrepartie(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'contrepartie_id');
    }
}
