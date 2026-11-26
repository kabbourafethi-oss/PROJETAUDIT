<?php

namespace Database\Seeders;

use App\Domains\Core\Enums\RoleCabinet;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Rôles standards. La matrice de permissions (module × action) arrive avec
 * l'écran « Profile → Gestion profile ».
 */
class RolesSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (RoleCabinet::cases() as $role) {
            Role::findOrCreate($role->value, 'web');
        }
    }
}
