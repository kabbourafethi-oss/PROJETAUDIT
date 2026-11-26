<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Bulletin de paie d'un salarié pour un mois. Un bulletin validé est figé.
 *
 * @property int $id
 * @property int $entreprise_id
 * @property int $salarie_id
 * @property int $annee
 * @property int $mois
 * @property string $statut brouillard | valide
 * @property array<string, string>|null $elements
 * @property string $brut
 * @property string $cot_sal
 * @property string $cot_pat
 * @property string $imposable
 * @property string $net
 * @property array<string, string>|null $montants
 * @property array<string, string>|null $trace
 * @property Carbon|null $valide_le
 */
class BulletinPaie extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'bulletins_paie';

    protected $attributes = ['statut' => 'brouillard'];

    protected $fillable = [
        'cabinet_id', 'entreprise_id', 'salarie_id', 'annee', 'mois', 'statut', 'elements',
        'brut', 'cot_sal', 'cot_pat', 'imposable', 'net', 'montants', 'trace', 'created_by', 'valide_le',
    ];

    protected function casts(): array
    {
        return [
            'annee' => 'integer', 'mois' => 'integer', 'elements' => 'array', 'montants' => 'array', 'trace' => 'array',
            'brut' => 'decimal:3', 'cot_sal' => 'decimal:3', 'cot_pat' => 'decimal:3', 'imposable' => 'decimal:3', 'net' => 'decimal:3',
            'valide_le' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Un bulletin validé ne se recalcule ni ne se supprime.
        static::updating(function (BulletinPaie $b) {
            if ($b->getOriginal('statut') === 'valide') {
                throw new LogicException('Un bulletin validé ne peut plus être modifié.');
            }
        });
        static::deleting(function (BulletinPaie $b) {
            if ($b->getOriginal('statut') === 'valide') {
                throw new LogicException('Un bulletin validé ne peut pas être supprimé.');
            }
        });
    }

    /** @return BelongsTo<Salarie, $this> */
    public function salarie(): BelongsTo
    {
        return $this->belongsTo(Salarie::class)->withTrashed();
    }

    /** @return HasMany<LigneBulletin, $this> */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneBulletin::class)->orderBy('ordre');
    }

    public function estValide(): bool
    {
        return $this->statut === 'valide';
    }
}
