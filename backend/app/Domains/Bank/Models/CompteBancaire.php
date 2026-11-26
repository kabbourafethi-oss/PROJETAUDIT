<?php

namespace App\Domains\Bank\Models;

use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Compte bancaire d'un dossier : relie le RIB au compte comptable (532x) et au journal de banque.
 *
 * @property int $id
 * @property int $cabinet_id
 * @property int $entreprise_id
 * @property string $libelle
 * @property string $banque
 * @property string|null $rib
 * @property int $compte_id
 * @property int $journal_id
 * @property int|null $format_releve_id
 * @property bool $actif
 */
class CompteBancaire extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'comptes_bancaires';

    protected $attributes = ['actif' => true];

    protected $fillable = ['cabinet_id', 'entreprise_id', 'libelle', 'banque', 'rib', 'compte_id', 'journal_id', 'format_releve_id', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    /** @return BelongsTo<Compte, $this> */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class);
    }

    /** @return BelongsTo<Journal, $this> */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /** @return BelongsTo<FormatReleve, $this> */
    public function format(): BelongsTo
    {
        return $this->belongsTo(FormatReleve::class, 'format_releve_id');
    }
}
