<?php

use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\ModeleEcriture;
use App\Domains\Accounting\Services\GenerateurModele;
use App\Domains\Core\Enums\RoleCabinet;
use App\Support\Montant;

beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    $this->actingAs(utilisateur(RoleCabinet::AdminCabinet, $this->cabinet))->withHeaders(enTetesContexte($this->dossier));
    $this->fournisseur = tiersDe($this->dossier, 'fournisseur', 'F1', '401');
});

/** @param list<array{0: string, 1: string, 2: string, 3?: string}> $lignes [compte, sens, formule, taux] */
function modele(string $code, array $lignes): array
{
    return [
        'code' => $code, 'libelle' => "Modèle {$code}",
        'lignes' => array_map(fn ($l) => [
            'compte_id' => compteId(test()->dossier, $l[0]), 'sens' => $l[1], 'formule' => $l[2], 'taux_taxe_code' => $l[3] ?? null,
        ], $lignes),
    ];
}

/** Lignes générées indexées par numéro de compte → [débit, crédit]. */
function generer(int $modeleId, string $ttc, ?int $tiers = null): array
{
    $lignes = test()->postJson("/api/v1/modeles-ecriture/{$modeleId}/generer", ['ttc' => $ttc, 'date' => '2026-05-10', 'tiers_id' => $tiers])
        ->assertOk()->json('data.lignes');

    $parCompte = [];
    foreach ($lignes as $l) {
        $numero = Compte::find($l['compte_id'])->numero;
        $parCompte[$numero] = [$l['debit'], $l['credit'], $l['tiers_id']];
    }

    return $parCompte;
}

it('génère une vente TVA 19 % avec timbre à partir du TTC', function () {
    $id = $this->postJson('/api/v1/modeles-ecriture', modele('VTE', [
        ['411', 'debit', 'ttc'], ['707', 'credit', 'ht'], ['43667', 'credit', 'tva', 'TVA19'], ['437', 'credit', 'timbre', 'TIMBRE'],
    ]))->assertCreated()->json('data.id');

    $client = tiersDe($this->dossier, 'client', 'C1', '411');
    $l = generer($id, '1191.000', $client);

    expect($l['411'])->toBe(['1191.000', '0.000', $client])
        ->and($l['707'][1])->toBe('1000.000')
        ->and($l['43667'][1])->toBe('190.000')
        ->and($l['437'][1])->toBe('1.000');
});

it('génère des honoraires avec retenue à la source', function () {
    $id = $this->postJson('/api/v1/modeles-ecriture', modele('HON', [
        ['622', 'debit', 'ht'], ['43662', 'debit', 'tva', 'TVA19'], ['401', 'credit', 'net'], ['432', 'credit', 'rs', 'RS_HON'],
    ]))->json('data.id');

    $l = generer($id, '1190.000', $this->fournisseur);

    expect($l['622'][0])->toBe('1000.000')
        ->and($l['43662'][0])->toBe('190.000')
        ->and($l['432'][1])->toBe('119.000')
        ->and($l['401'][1])->toBe('1071.000');
});

it('calcule le FODEC avant la TVA et absorbe les arrondis dans le HT', function () {
    $id = $this->postJson('/api/v1/modeles-ecriture', modele('FOD', [
        ['607', 'debit', 'ht'], ['4367', 'debit', 'fodec', 'FODEC'], ['43662', 'debit', 'tva', 'TVA19'], ['401', 'credit', 'ttc'],
    ]))->json('data.id');

    // HT 1000 → FODEC 10 → TVA (1010 × 19 %) = 191,900 → TTC 1201,900
    $l = generer($id, '1201.900', $this->fournisseur);
    expect($l['607'][0])->toBe('1000.000')->and($l['4367'][0])->toBe('10.000')->and($l['43662'][0])->toBe('191.900');

    // Montant « difficile » : l'écriture reste équilibrée au millime
    $l = generer($id, '777.777', $this->fournisseur);
    $debit = Montant::somme([$l['607'][0], $l['4367'][0], $l['43662'][0]]);
    expect((string) $debit)->toBe('777.777');
});

it('produit une écriture acceptée par la saisie', function () {
    $id = $this->postJson('/api/v1/modeles-ecriture', modele('ACH', [['607', 'debit', 'ht'], ['43662', 'debit', 'tva', 'TVA19'], ['401', 'credit', 'ttc']]))->json('data.id');
    $lignes = $this->postJson("/api/v1/modeles-ecriture/{$id}/generer", ['ttc' => '595.000', 'date' => '2026-05-10', 'tiers_id' => $this->fournisseur])->json('data.lignes');

    $this->postJson('/api/v1/ecritures', [
        'journal_id' => journalId($this->dossier, 'ACH'), 'date' => '2026-05-10', 'libelle' => 'Achat', 'reference' => 'FA-001', 'source' => 'modele', 'lignes' => $lignes,
    ])->assertCreated()->assertJsonPath('data.source', 'modele');
});

it('signale un taux absent à la date de la pièce', function () {
    $id = $this->postJson('/api/v1/modeles-ecriture', modele('X', [['607', 'debit', 'ht'], ['43662', 'debit', 'tva', 'INEXISTANT'], ['401', 'credit', 'ttc']]))->json('data.id');

    $this->postJson("/api/v1/modeles-ecriture/{$id}/generer", ['ttc' => '100', 'date' => '2026-05-10'])->assertJsonValidationErrors('modele');
});

it('isole les modèles par dossier', function () {
    $autre = dossierComplet($this->cabinet, 'D2');
    $m = ModeleEcriture::create(['entreprise_id' => $autre->id, 'code' => 'Z', 'libelle' => 'Z']);

    $this->postJson("/api/v1/modeles-ecriture/{$m->id}/generer", ['ttc' => '100', 'date' => '2026-05-10'])->assertNotFound();
    expect(app(GenerateurModele::class))->toBeInstanceOf(GenerateurModele::class);
});
