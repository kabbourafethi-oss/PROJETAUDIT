<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;

/**
 * Valeur d'une liste de paramétrage paie (qualification, fonction, département, type de contrat…).
 *
 * @property int $id
 * @property int $entreprise_id
 * @property string $type
 * @property string $libelle
 */
class ListePaie extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    public const TYPES = ['qualification', 'fonction', 'departement', 'type_contrat', 'etablissement', 'motif_depart', 'nature_absence'];

    protected $table = 'listes_paie';

    protected $fillable = ['cabinet_id', 'entreprise_id', 'type', 'libelle'];
}
