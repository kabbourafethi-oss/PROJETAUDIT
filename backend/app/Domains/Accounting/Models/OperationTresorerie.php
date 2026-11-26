<?php

namespace App\Domains\Accounting\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;

/**
 * Type d'opération de trésorerie du dossier (écran « Flux de trésorerie »).
 *
 * Affecté aux lignes de trésorerie (banque, caisse) des écritures. Dans l'état des flux
 * en méthode directe, le mouvement d'une ligne affectée est classé dans la rubrique
 * de l'opération, au lieu d'être déduit des comptes de contrepartie.
 *
 * @property int $id
 * @property int $entreprise_id
 * @property string $code
 * @property string $libelle
 * @property string|null $rubrique
 * @property bool $visible
 * @property int $ordre
 */
class OperationTresorerie extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'operations_tresorerie';

    protected $attributes = ['visible' => true, 'ordre' => 0];

    protected $fillable = ['cabinet_id', 'entreprise_id', 'code', 'libelle', 'rubrique', 'visible', 'ordre'];

    protected function casts(): array
    {
        return ['visible' => 'boolean', 'ordre' => 'integer'];
    }
}
