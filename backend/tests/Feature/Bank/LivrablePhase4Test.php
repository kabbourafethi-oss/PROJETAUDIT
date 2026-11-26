<?php

use App\Domains\Bank\Models\CompteBancaire;
use App\Domains\Bank\Models\LigneReleve;
use App\Domains\Bank\Services\ServiceRapprochement;
use App\Domains\Core\Models\Exercice;
use Database\Seeders\DemoBanqueSeeder;
use Database\Seeders\DemoEcrituresSeeder;
use Database\Seeders\DemoSeeder;

/*
 * Livrable phase 4 : « Rapprochement d'un relevé de démo ».
 */
it('rapproche entièrement le relevé de démonstration', function () {
    $this->seed([DemoSeeder::class, DemoEcrituresSeeder::class, DemoBanqueSeeder::class]);

    $compte = CompteBancaire::withoutGlobalScopes()->orderBy('id')->firstOrFail();
    $exercice = Exercice::withoutGlobalScopes()->where('entreprise_id', $compte->entreprise_id)->where('code', '2026')->firstOrFail();
    $service = app(ServiceRapprochement::class);

    // Après import + rapprochement automatique : seuls les frais bancaires restent à traiter
    $restantes = LigneReleve::where('compte_bancaire_id', $compte->id)->where('statut', 'a_traiter')->get();
    expect($restantes)->toHaveCount(12)
        ->and($restantes->every(fn ($l) => $l->compte_id !== null))->toBeTrue();   // proposés par les règles

    // Avant comptabilisation des frais : l'écart est expliqué par les suspens bancaires
    expect($service->etat($compte, $exercice, '2026-09-30')['ecart'])->toBe('0.000');

    // Génération des écritures de frais → tout est rapproché
    $resultat = $service->genererEcritures($compte, $restantes->pluck('id')->all(), null);
    expect($resultat['creees'])->toBe(12)->and($resultat['erreurs'])->toBe([]);

    $etat = $service->etat($compte, $exercice, '2026-09-30');
    expect($etat['ecart'])->toBe('0.000')
        ->and(collect($etat['suspens_bancaires'])->where('rapprochee', false))->toBeEmpty()
        ->and(LigneReleve::where('compte_bancaire_id', $compte->id)->where('statut', 'a_traiter')->count())->toBe(0);
})->group('lent');
