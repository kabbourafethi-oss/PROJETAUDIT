<?php

use App\Domains\Accounting\Models\ModeleEtat;
use App\Domains\Accounting\Services\EtatsFinanciers\GenerateurEtat;
use App\Domains\Core\Models\Exercice;
use App\Support\Montant;
use Database\Seeders\DemoBanqueSeeder;
use Database\Seeders\DemoEcrituresSeeder;
use Database\Seeders\DemoSeeder;

/*
 * Livrable phase 6 : « PDF conformes au SCE » — états cohérents sur toutes les données de démo.
 */
it('produit des états financiers cohérents pour chaque dossier de démonstration', function () {
    $this->seed([DemoSeeder::class, DemoEcrituresSeeder::class, DemoBanqueSeeder::class]);
    $generateur = app(GenerateurEtat::class);
    $modeles = ModeleEtat::withoutGlobalScopes()->with('rubriques')->get()->keyBy('code');

    foreach (Exercice::withoutGlobalScopes()->where('code', '2026')->get() as $x) {
        $v = fn (string $modele) => $generateur->valeurs($modeles[$modele], $x);
        $actif = $v('BILAN_ACTIF');
        $passif = $v('BILAN_PASSIF');
        $resultat = $v('RESULTAT');

        expect((string) $actif['ACT'])->toBe((string) $passif['CPP'])                 // bilan équilibré
            ->and((string) $passif['CP5'])->toBe((string) $resultat['RN'])             // même résultat
            ->and($actif['ACT']->isPositive())->toBeTrue();

        foreach (['FLUX_AUTORISE' => ['FV', 'FD', 'FC'], 'FLUX_REFERENCE' => ['GV', 'GD', 'GC']] as $modele => [$var, $debut, $fin]) {
            $f = $v($modele);
            expect(Montant::texte($f[$debut]->plus($f[$var])))->toBe(Montant::texte($f[$fin]));   // flux conciliés
        }
    }
})->group('lent');
