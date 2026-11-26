<?php

namespace App\Domains\Accounting\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;

/**
 * Journal d'un import de fichier (rapport d'erreurs ligne par ligne).
 *
 * @property int $id
 * @property int $cabinet_id
 * @property int $entreprise_id
 * @property int $exercice_id
 * @property int|null $user_id
 * @property string $type
 * @property string $fichier_nom
 * @property string $fichier_chemin
 * @property array<string, string> $mapping
 * @property string $statut
 * @property int $nb_lignes
 * @property int $nb_erreurs
 * @property int $nb_ecritures
 * @property array<string, mixed>|null $rapport
 */
class Import extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'imports';

    protected $fillable = [
        'cabinet_id', 'entreprise_id', 'exercice_id', 'user_id', 'type', 'fichier_nom', 'fichier_chemin',
        'mapping', 'statut', 'nb_lignes', 'nb_erreurs', 'nb_ecritures', 'rapport',
    ];

    protected function casts(): array
    {
        return ['mapping' => 'array', 'rapport' => 'array'];
    }
}
