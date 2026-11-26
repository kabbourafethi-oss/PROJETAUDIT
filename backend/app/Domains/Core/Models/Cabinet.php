<?php

namespace App\Domains\Core\Models;

use Database\Factories\CabinetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Cabinet d'expertise comptable (tenant).
 *
 * @property int $id
 * @property string $nom
 * @property array<string, mixed>|null $parametres
 */
class Cabinet extends Model
{
    /** @use HasFactory<CabinetFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['nom', 'matricule_fiscal', 'adresse', 'telephone', 'email', 'logo_path', 'parametres'];

    protected function casts(): array
    {
        return ['parametres' => 'array'];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<Entreprise, $this> */
    public function entreprises(): HasMany
    {
        return $this->hasMany(Entreprise::class);
    }

    protected static function newFactory(): CabinetFactory
    {
        return CabinetFactory::new();
    }
}
