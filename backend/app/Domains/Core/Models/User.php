<?php

namespace App\Domains\Core\Models;

use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Enums\StatutUtilisateur;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * Utilisateur rattaché à un cabinet.
 * Pas de CabinetScope ici : la table users est lue pendant l'authentification ;
 * les listes d'utilisateurs doivent être filtrées explicitement par cabinet_id.
 *
 * @property int $id
 * @property int $cabinet_id
 * @property string $name
 * @property string $email
 * @property StatutUtilisateur $statut
 * @property array<string, mixed>|null $preferences
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $fillable = ['cabinet_id', 'name', 'email', 'password', 'statut'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'dernier_login_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'statut' => StatutUtilisateur::class,
            'preferences' => 'array',
        ];
    }

    /** @return BelongsTo<Cabinet, $this> */
    public function cabinet(): BelongsTo
    {
        return $this->belongsTo(Cabinet::class);
    }

    /**
     * Dossiers explicitement affectés à l'utilisateur.
     *
     * @return BelongsToMany<Entreprise, $this>
     */
    public function entreprisesAffectees(): BelongsToMany
    {
        return $this->belongsToMany(Entreprise::class)->withTimestamps();
    }

    public function estActif(): bool
    {
        return $this->statut === StatutUtilisateur::Actif;
    }

    /** Vrai si l'utilisateur voit tous les dossiers du cabinet sans affectation. */
    public function voitTousLesDossiers(): bool
    {
        $roles = array_map(
            fn (RoleCabinet $r) => $r->value,
            array_filter(RoleCabinet::cases(), fn (RoleCabinet $r) => $r->voitTousLesDossiers()),
        );

        return $this->hasAnyRole($roles);
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
