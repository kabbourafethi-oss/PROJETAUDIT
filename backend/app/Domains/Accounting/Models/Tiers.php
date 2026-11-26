<?php

namespace App\Domains\Accounting\Models;

use App\Domains\Accounting\Enums\TypeTiers;
use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Client, fournisseur ou autre tiers d'un dossier, rattaché à un compte collectif.
 *
 * @property int $id
 * @property int $entreprise_id
 * @property TypeTiers $type
 * @property string $code
 * @property string $nom
 * @property int $compte_id
 */
class Tiers extends Model
{
    use BelongsToCabinet, BelongsToDossier, LogsActivity, SoftDeletes;

    protected $table = 'tiers';

    /** Valeurs par défaut (alignées sur la base) pour les instances non rechargées. */
    protected $attributes = ['actif' => true];

    protected $fillable = [
        'cabinet_id', 'entreprise_id', 'type', 'code', 'nom', 'matricule_fiscal', 'compte_id',
        'adresse', 'telephone', 'email', 'delai_paiement_jours', 'actif',
    ];

    protected function casts(): array
    {
        return ['type' => TypeTiers::class, 'actif' => 'boolean', 'delai_paiement_jours' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    /** @return BelongsTo<Compte, $this> */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class);
    }
}
