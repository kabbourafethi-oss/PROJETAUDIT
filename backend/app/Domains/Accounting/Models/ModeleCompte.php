<?php

namespace App\Domains\Accounting\Models;

use App\Domains\Accounting\Enums\SensCompte;
use App\Domains\Accounting\Enums\TypeCompte;
use App\Domains\Core\Concerns\BelongsToCabinet;
use Illuminate\Database\Eloquent\Model;

/**
 * Compte du modèle de plan comptable du cabinet.
 *
 * @property int $id
 * @property string $numero
 * @property string $libelle
 * @property int $classe
 * @property TypeCompte $type
 * @property bool $lettrable
 * @property bool $collectif
 * @property SensCompte|null $sens
 */
class ModeleCompte extends Model
{
    use BelongsToCabinet;

    protected $table = 'modeles_comptes';

    /** Valeurs par défaut (alignées sur la base) pour les instances non rechargées. */
    protected $attributes = ['type' => 'general', 'lettrable' => false, 'collectif' => false];

    protected $fillable = ['cabinet_id', 'numero', 'libelle', 'classe', 'type', 'lettrable', 'collectif', 'sens'];

    protected function casts(): array
    {
        return [
            'classe' => 'integer',
            'type' => TypeCompte::class,
            'sens' => SensCompte::class,
            'lettrable' => 'boolean',
            'collectif' => 'boolean',
        ];
    }
}
