<?php

namespace App\Domains\Tax\Models;

use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Déclaration mensuelle d'un mois (version 0 = principale, 1.. = rectificatives).
 * Une déclaration clôturée ou ignorée est figée.
 *
 * @property int $id
 * @property int $entreprise_id
 * @property int $annee
 * @property int $mois
 * @property string $type
 * @property int $version
 * @property string $statut brouillon | cloturee | ignoree
 * @property string $total_retenues
 * @property string $tva_due
 * @property string $credit_tva_anterieur
 * @property string $credit_tva_reporte
 * @property string $total_taxes
 * @property string $total_a_payer
 * @property int $lignes_brouillard
 * @property int $lignes_non_affectees
 * @property int|null $ecriture_id
 * @property Carbon|null $cloturee_le
 * @property Carbon|null $deposee_le
 * @property string|null $reference_depot
 */
class DeclarationMensuelle extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'declarations_mensuelles';

    protected $attributes = ['type' => 'principale', 'version' => 0, 'statut' => 'brouillon'];

    protected $fillable = [
        'cabinet_id', 'entreprise_id', 'annee', 'mois', 'type', 'version', 'statut', 'total_retenues', 'tva_due',
        'credit_tva_anterieur', 'credit_tva_reporte', 'total_taxes', 'total_a_payer', 'lignes_brouillard', 'lignes_non_affectees',
        'ecriture_id', 'cloturee_le', 'deposee_le', 'reference_depot',
    ];

    protected function casts(): array
    {
        return [
            'annee' => 'integer', 'mois' => 'integer', 'version' => 'integer',
            'total_retenues' => 'decimal:3', 'tva_due' => 'decimal:3', 'credit_tva_anterieur' => 'decimal:3',
            'credit_tva_reporte' => 'decimal:3', 'total_taxes' => 'decimal:3', 'total_a_payer' => 'decimal:3',
            'lignes_brouillard' => 'integer', 'lignes_non_affectees' => 'integer',
            'cloturee_le' => 'datetime', 'deposee_le' => 'date',
        ];
    }

    protected static function booted(): void
    {
        // Figée une fois clôturée : seuls le dépôt et l'écriture d'intégration peuvent encore évoluer
        static::updating(function (DeclarationMensuelle $d) {
            $modifiables = ['deposee_le', 'reference_depot', 'ecriture_id', 'updated_at'];
            if ($d->getOriginal('statut') !== 'brouillon' && array_diff(array_keys($d->getDirty()), $modifiables) !== []) {
                throw new LogicException('Une déclaration clôturée ou ignorée ne peut plus être modifiée.');
            }
        });
    }

    /** @return HasMany<LigneDeclarationMensuelle, $this> */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneDeclarationMensuelle::class, 'declaration_id')->orderBy('ordre');
    }

    /** @return BelongsTo<Ecriture, $this> */
    public function ecriture(): BelongsTo
    {
        return $this->belongsTo(Ecriture::class);
    }

    public function estFigee(): bool
    {
        return $this->statut !== 'brouillon';
    }
}
