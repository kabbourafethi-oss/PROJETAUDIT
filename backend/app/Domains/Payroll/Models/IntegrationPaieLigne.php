<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;

/**
 * Ligne du modèle d'intégration paie : le total du mois d'une rubrique (ou du net à payer)
 * est porté au débit et/ou au crédit des comptes indiqués (numéros du plan du dossier).
 *
 * @property int $id
 * @property int $entreprise_id
 * @property string $source
 * @property string|null $compte_debit
 * @property string|null $compte_credit
 * @property string|null $libelle
 */
class IntegrationPaieLigne extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    public const NET = 'NET';

    protected $table = 'integration_paie_lignes';

    protected $fillable = ['cabinet_id', 'entreprise_id', 'source', 'compte_debit', 'compte_credit', 'libelle'];
}
