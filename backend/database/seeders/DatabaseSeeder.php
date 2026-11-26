<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesSeeder::class,
            DemoSeeder::class,
            DemoEcrituresSeeder::class,
            DemoBanqueSeeder::class,
            DemoImmobilisationsSeeder::class,
            DemoPaieSeeder::class,
            DemoPortailSeeder::class,
        ]);
    }
}
