<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Intégration comptable d'un mois de paie (une écriture par mois et par dossier).
 *
 * @property int $id
 * @property int $entreprise_id
 * @property int $annee
 * @property int $mois
 * @property int|null $ecriture_id
 */
class IntegrationPaie extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'integrations_paie';

    protected $fillable = ['cabinet_id', 'entreprise_id', 'annee', 'mois', 'ecriture_id'];

    /** @return BelongsTo<Ecriture, $this> */
    public function ecriture(): BelongsTo
    {
        return $this->belongsTo(Ecriture::class);
    }
}
