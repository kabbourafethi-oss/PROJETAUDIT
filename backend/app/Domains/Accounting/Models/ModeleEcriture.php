<?php

namespace App\Domains\Accounting\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modèle d'écriture : génère les lignes (HT, TVA, timbre, RS…) à partir d'un TTC.
 *
 * @property int $id
 * @property int $entreprise_id
 * @property string $code
 * @property string $libelle
 * @property int|null $journal_id
 */
class ModeleEcriture extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'modeles_ecriture';

    protected $fillable = ['cabinet_id', 'entreprise_id', 'code', 'libelle', 'journal_id'];

    /** @return HasMany<LigneModeleEcriture, $this> */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneModeleEcriture::class)->orderBy('ordre');
    }

    /** @return BelongsTo<Journal, $this> */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }
}
