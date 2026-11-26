<?php

namespace App\Domains\Accounting\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $entreprise_id
 * @property string $code
 * @property string $libelle
 */
class FamilleJournal extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'familles_journaux';

    protected $fillable = ['cabinet_id', 'entreprise_id', 'code', 'libelle'];

    /** @return HasMany<Journal, $this> */
    public function journaux(): HasMany
    {
        return $this->hasMany(Journal::class, 'famille_id');
    }
}
