<?php

namespace Database\Factories;

use App\Domains\Core\Enums\StatutUtilisateur;
use App\Domains\Core\Models\Cabinet;
use App\Domains\Core\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password;

    public function definition(): array
    {
        return [
            'cabinet_id' => Cabinet::factory(),
            'name' => fake('fr_FR')->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'statut' => StatutUtilisateur::Actif,
            'remember_token' => Str::random(10),
        ];
    }

    public function suspendu(): static
    {
        return $this->state(fn () => ['statut' => StatutUtilisateur::Suspendu]);
    }

    /** Attribue un rôle après création (le rôle doit exister). */
    public function role(string $role): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole($role));
    }
}
