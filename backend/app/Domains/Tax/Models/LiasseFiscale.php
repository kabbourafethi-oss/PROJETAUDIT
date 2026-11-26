<?php

namespace App\Domains\Tax\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use App\Domains\Core\Models\Exercice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Liasse fiscale d'un exercice : seules les valeurs saisies sont conservées, le reste est recalculé.
 *
 * @property int $id
 * @property int $entreprise_id
 * @property int $exercice_id
 * @property string $statut brouillon | validee
 * @property Carbon|null $validee_le
 */
class LiasseFiscale extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'liasses_fiscales';

    protected $attributes = ['statut' => 'brouillon'];

    protected $fillable = ['cabinet_id', 'entreprise_id', 'exercice_id', 'statut', 'validee_le'];

    protected function casts(): array
    {
        return ['validee_le' => 'datetime'];
    }

    /** @return HasMany<SaisieLiasse, $this> */
    public function saisies(): HasMany
    {
        return $this->hasMany(SaisieLiasse::class);
    }

    /** @return BelongsTo<Exercice, $this> */
    public function exercice(): BelongsTo
    {
        return $this->belongsTo(Exercice::class);
    }
}
