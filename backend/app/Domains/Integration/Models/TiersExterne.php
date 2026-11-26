<?php

namespace App\Domains\Integration\Models;

use App\Domains\Accounting\Models\Tiers;
use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Tiers de la source externe (client ou fournisseur) et son tiers comptable dans le dossier.
 *
 * @property int $id
 * @property int $cabinet_id
 * @property int $entreprise_id
 * @property string $identifiant
 * @property string $type client | fournisseur
 * @property string|null $raison_sociale
 * @property string|null $nom
 * @property string|null $prenom
 * @property string|null $matricule_fiscal
 * @property int|null $tiers_id
 * @property-read Tiers|null $tiers
 */
class TiersExterne extends Model
{
    use BelongsToCabinet, BelongsToDossier, SoftDeletes;

    protected $table = 'tiers_externes';

    protected $fillable = ['cabinet_id', 'entreprise_id', 'identifiant', 'type', 'raison_sociale', 'nom', 'prenom', 'matricule_fiscal', 'tiers_id'];

    /** @return BelongsTo<Tiers, $this> */
    public function tiers(): BelongsTo
    {
        return $this->belongsTo(Tiers::class);
    }

    public function designation(): string
    {
        return $this->raison_sociale ?: trim(($this->nom ?? '').' '.($this->prenom ?? '')) ?: $this->identifiant;
    }
}
