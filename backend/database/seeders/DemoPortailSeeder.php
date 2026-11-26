<?php

namespace Database\Seeders;

use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\Cabinet;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\User;
use Illuminate\Database\Seeder;

/**
 * Portail client (phase 10b) : un compte client de démonstration, affecté au premier dossier.
 *
 * Compte de test (environnement local uniquement), mot de passe : « password »
 *  - client@comptapro.test → client (portail de dépôt des pièces, dossier D001)
 */
class DemoPortailSeeder extends Seeder
{
    public function run(): void
    {
        $cabinet = Cabinet::query()->orderBy('id')->firstOrFail();
        $dossier = Entreprise::withoutGlobalScopes()->where('cabinet_id', $cabinet->id)->orderBy('id')->firstOrFail();

        $client = User::query()->where('email', 'client@comptapro.test')->first()
            ?? User::factory()->for($cabinet)->role(RoleCabinet::Client->value)->create(['name' => 'Client Démo', 'email' => 'client@comptapro.test']);
        $client->entreprisesAffectees()->syncWithoutDetaching([$dossier->id]);
    }
}
