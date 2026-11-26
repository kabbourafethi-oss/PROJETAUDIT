<?php

namespace App\Domains\Bank\Models;

use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Tiers;
use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Règle d'affectation : « si le libellé du relevé contient X → compte Y (tiers Z) ».
 *
 * @property int $id
 * @property string $nom
 * @property string $motif
 * @property string $mode contient | commence | regex
 * @property string $sens entree | sortie | tous
 * @property int $compte_id
 * @property int|null $tiers_id
 * @property string|null $libelle
 * @property int $priorite
 * @property bool $actif
 */
class RegleAffectation extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'regles_affectation';

    protected $attributes = ['mode' => 'contient', 'sens' => 'tous', 'priorite' => 100, 'actif' => true];

    protected $fillable = ['cabinet_id', 'entreprise_id', 'nom', 'motif', 'mode', 'sens', 'compte_id', 'tiers_id', 'libelle', 'priorite', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean', 'priorite' => 'integer'];
    }

    /** @return BelongsTo<Compte, $this> */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class);
    }

    /** @return BelongsTo<Tiers, $this> */
    public function tiers(): BelongsTo
    {
        return $this->belongsTo(Tiers::class);
    }

    /** La règle s'applique-t-elle à ce libellé et à ce sens (entrée / sortie) ? */
    public function correspond(string $libelle, bool $entree): bool
    {
        if ($this->sens !== 'tous' && ($this->sens === 'entree') !== $entree) {
            return false;
        }

        $texte = mb_strtolower($libelle);
        $motif = mb_strtolower($this->motif);

        return match ($this->mode) {
            'commence' => str_starts_with($texte, $motif),
            'regex' => @preg_match('~'.str_replace('~', '\~', $this->motif).'~iu', $libelle) === 1,
            default => str_contains($texte, $motif),
        };
    }
}
