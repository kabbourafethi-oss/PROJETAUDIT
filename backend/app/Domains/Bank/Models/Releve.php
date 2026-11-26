<?php

namespace App\Domains\Bank\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Relevé bancaire importé.
 *
 * @property int $id
 * @property int $entreprise_id
 * @property int $compte_bancaire_id
 * @property string $fichier_nom
 * @property Carbon|null $date_debut
 * @property Carbon|null $date_fin
 * @property string|null $solde_final
 * @property int $nb_lignes
 * @property int $nb_doublons
 */
class Releve extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'releves';

    protected $fillable = ['cabinet_id', 'entreprise_id', 'compte_bancaire_id', 'fichier_nom', 'date_debut', 'date_fin', 'solde_final', 'nb_lignes', 'nb_doublons', 'user_id'];

    protected function casts(): array
    {
        return ['date_debut' => 'date', 'date_fin' => 'date', 'solde_final' => 'decimal:3'];
    }

    /** @return HasMany<LigneReleve, $this> */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneReleve::class)->orderBy('date')->orderBy('id');
    }

    /** @return BelongsTo<CompteBancaire, $this> */
    public function compteBancaire(): BelongsTo
    {
        return $this->belongsTo(CompteBancaire::class);
    }
}
