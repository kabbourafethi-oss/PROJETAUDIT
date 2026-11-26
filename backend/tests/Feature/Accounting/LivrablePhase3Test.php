<?php

use App\Domains\Accounting\Services\Etats\Balance;
use App\Domains\Accounting\Services\Etats\FiltresEtat;
use App\Domains\Core\Models\Exercice;
use Database\Seeders\DemoEcrituresSeeder;
use Database\Seeders\DemoSeeder;

/*
 * Livrable phase 3 : « Balance équilibrée sur les données de démo ».
 */
it('produit une balance équilibrée pour chaque dossier de démonstration', function () {
    $this->seed([DemoSeeder::class, DemoEcrituresSeeder::class]);

    $exercices = Exercice::withoutGlobalScopes()->where('code', '2026')->get();
    expect($exercices)->toHaveCount(10);

    foreach ($exercices as $x) {
        foreach ([true, false] as $brouillard) {
            $b = app(Balance::class)->calculer(new FiltresEtat($x, $x->date_debut, $x->date_fin, inclureBrouillard: $brouillard));
            expect($b['equilibree'])->toBeTrue()
                ->and($b['totaux']['mvt_d'])->toBe($b['totaux']['mvt_c'])
                ->and(count($b['lignes']))->toBeGreaterThan(5);
        }
    }
})->group('lent');
