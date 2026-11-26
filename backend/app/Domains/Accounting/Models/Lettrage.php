<?php

namespace App\Domains\Accounting\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Groupe de lignes lettrées sur un compte (code AA, AB…).
 *
 * @property int $id
 * @property int $entreprise_id
 * @property int $compte_id
 * @property string $code
 * @property string $type
 * @property string $ecart
 * @property string $origine
 */
class Lettrage extends Model
{
    use BelongsToCabinet, BelongsToDossier, LogsActivity;

    protected $table = 'lettrages';

    protected $fillable = ['cabinet_id', 'entreprise_id', 'compte_id', 'code', 'type', 'ecart', 'origine', 'user_id'];

    protected function casts(): array
    {
        return ['ecart' => 'decimal:3'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable();
    }

    /** @return HasMany<LigneEcriture, $this> */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneEcriture::class);
    }

    /** @return BelongsTo<Compte, $this> */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class);
    }
}
