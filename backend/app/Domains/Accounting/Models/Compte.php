<?php

namespace App\Domains\Accounting\Models;

use App\Domains\Accounting\Enums\SensCompte;
use App\Domains\Accounting\Enums\TypeCompte;
use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Compte du plan comptable d'un dossier.
 *
 * @property int $id
 * @property int $entreprise_id
 * @property string $numero
 * @property string $libelle
 * @property int $classe
 * @property TypeCompte $type
 * @property bool $lettrable
 * @property bool $collectif
 * @property SensCompte|null $sens
 * @property bool $actif
 */
class Compte extends Model
{
    use BelongsToCabinet, BelongsToDossier, LogsActivity, SoftDeletes;

    protected $table = 'plan_comptable';

    /** Valeurs par défaut (alignées sur la base) pour les instances non rechargées. */
    protected $attributes = ['type' => 'general', 'lettrable' => false, 'collectif' => false, 'actif' => true];

    protected $fillable = ['cabinet_id', 'entreprise_id', 'numero', 'libelle', 'classe', 'type', 'lettrable', 'collectif', 'sens', 'actif'];

    protected function casts(): array
    {
        return [
            'classe' => 'integer',
            'type' => TypeCompte::class,
            'sens' => SensCompte::class,
            'lettrable' => 'boolean',
            'collectif' => 'boolean',
            'actif' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    /** Classe SCE (1 à 7) déduite du premier chiffre du numéro. */
    public static function classeDe(string $numero): int
    {
        return (int) $numero[0];
    }
}
