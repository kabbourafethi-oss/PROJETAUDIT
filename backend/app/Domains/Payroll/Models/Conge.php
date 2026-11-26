<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Congé ou absence d'un salarié. Seules les natures « non payées » réduisent le salaire
 * (jours d'absence du bulletin) ; le congé payé réduit le solde de congés.
 *
 * @property int $id
 * @property int $entreprise_id
 * @property int $salarie_id
 * @property string $nature
 * @property Carbon $date_debut
 * @property Carbon $date_fin
 * @property string $jours
 * @property string $statut
 * @property string|null $commentaire
 */
class Conge extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    public const NATURES = [
        'conge_paye' => 'Congé payé',
        'maladie' => 'Congé maladie',
        'absence_payee' => 'Absence autorisée payée',
        'absence_non_payee' => 'Absence non payée',
        'sans_solde' => 'Congé sans solde',
    ];

    /** Natures retenues sur le salaire du mois. */
    public const NON_PAYEES = ['absence_non_payee', 'sans_solde'];

    protected $table = 'conges';

    protected $attributes = ['statut' => 'valide'];

    protected $fillable = ['cabinet_id', 'entreprise_id', 'salarie_id', 'nature', 'date_debut', 'date_fin', 'jours', 'statut', 'commentaire'];

    protected function casts(): array
    {
        return ['date_debut' => 'date', 'date_fin' => 'date', 'jours' => 'decimal:1'];
    }

    /** @return BelongsTo<Salarie, $this> */
    public function salarie(): BelongsTo
    {
        return $this->belongsTo(Salarie::class);
    }
}
