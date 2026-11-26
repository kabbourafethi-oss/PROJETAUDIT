<?php

namespace App\Domains\Tax\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Déclaration employeur d'une année (figée une fois clôturée, sauf les informations de dépôt).
 *
 * @property int $id
 * @property int $entreprise_id
 * @property int $annee
 * @property string $statut brouillon | cloturee
 * @property Carbon|null $cloturee_le
 * @property Carbon|null $deposee_le
 * @property string|null $reference_depot
 */
class DeclarationEmployeur extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'declarations_employeur';

    protected $attributes = ['statut' => 'brouillon'];

    protected $fillable = ['cabinet_id', 'entreprise_id', 'annee', 'statut', 'cloturee_le', 'deposee_le', 'reference_depot'];

    protected function casts(): array
    {
        return ['annee' => 'integer', 'cloturee_le' => 'datetime', 'deposee_le' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(function (DeclarationEmployeur $d) {
            $modifiables = ['statut', 'cloturee_le', 'deposee_le', 'reference_depot', 'updated_at'];
            if ($d->getOriginal('statut') === 'cloturee' && $d->statut === 'cloturee' && array_diff(array_keys($d->getDirty()), $modifiables) !== []) {
                throw new LogicException('Une déclaration employeur clôturée ne peut plus être modifiée.');
            }
        });
    }

    /** @return HasMany<LigneDeclarationEmployeur, $this> */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneDeclarationEmployeur::class, 'declaration_id')->orderBy('ordre')->orderBy('id');
    }
}
