<?php

use App\Domains\Accounting\Actions\ValiderEcritures;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\LigneEcriture;
use App\Domains\Core\Enums\RoleCabinet;

beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    $this->user = utilisateur(RoleCabinet::AdminCabinet, $this->cabinet);
    $this->actingAs($this->user)->withHeaders(enTetesContexte($this->dossier));
    $this->c1 = tiersDe($this->dossier, 'client', 'C1', '411');
    $this->c2 = tiersDe($this->dossier, 'client', 'C2', '411');
    $this->compte411 = compteId($this->dossier, '411');
});

/** Facture client (411 au débit) et renvoie l'id de la ligne 411. */
function facture(string $date, string $ttc, int $tiers, ?string $ref = null): int
{
    $e = saisir(test()->dossier, 'VTE', $date, [['411', $ttc, '0', $tiers], ['707', '0', $ttc]]);
    if ($ref) {
        $e->update(['reference' => $ref]);
    }

    return $e->lignes->firstWhere('compte_id', test()->compte411)->id;
}

/** Règlement client (411 au crédit) et renvoie l'id de la ligne 411. */
function reglement(string $date, string $montant, int $tiers, ?string $ref = null): int
{
    $e = saisir(test()->dossier, 'BQ1', $date, [['532', $montant, '0'], ['411', '0', $montant, $tiers]]);
    if ($ref) {
        $e->update(['reference' => $ref]);
    }

    return $e->lignes->firstWhere('compte_id', test()->compte411)->id;
}

it('lettre manuellement une facture et son règlement (codes AA puis AB)', function () {
    $f1 = facture('2026-03-01', '1190', $this->c1);
    $r1 = reglement('2026-03-20', '1190', $this->c1);
    $f2 = facture('2026-04-01', '500', $this->c1);
    $r2 = reglement('2026-04-20', '500', $this->c1);

    $this->postJson('/api/v1/lettrage', ['ligne_ids' => [$f1, $r1]])->assertCreated()->assertJsonPath('data.code', 'AA')->assertJsonPath('data.type', 'total');
    $this->postJson('/api/v1/lettrage', ['ligne_ids' => [$f2, $r2]])->assertJsonPath('data.code', 'AB');

    expect(LigneEcriture::whereIn('id', [$f1, $r1])->pluck('lettrage_id')->unique())->toHaveCount(1);
});

it('lettre des lignes validées sans enfreindre leur immuabilité', function () {
    $f = facture('2026-03-01', '100', $this->c1);
    $r = reglement('2026-03-02', '100', $this->c1);
    app(ValiderEcritures::class)->executer($this->dossier->id, Ecriture::pluck('id')->all(), $this->user->id);

    $this->postJson('/api/v1/lettrage', ['ligne_ids' => [$f, $r]])->assertCreated();

    // Toute autre modification d'une ligne validée reste interdite
    expect(fn () => LigneEcriture::find($f)->update(['debit' => '1']))->toThrow(LogicException::class);
});

it('refuse un lettrage déséquilibré sauf en partiel', function () {
    $f = facture('2026-03-01', '1000', $this->c1);
    $r = reglement('2026-03-20', '600', $this->c1);

    $this->postJson('/api/v1/lettrage', ['ligne_ids' => [$f, $r]])->assertJsonValidationErrors('lignes');
    $this->postJson('/api/v1/lettrage', ['ligne_ids' => [$f, $r], 'partiel' => true])
        ->assertCreated()->assertJsonPath('data.type', 'partiel')->assertJsonPath('data.ecart', '400.000');
});

it('refuse de lettrer des tiers différents ou des lignes déjà lettrées', function () {
    $f = facture('2026-03-01', '100', $this->c1);
    $r = reglement('2026-03-20', '100', $this->c2);
    $this->postJson('/api/v1/lettrage', ['ligne_ids' => [$f, $r]])->assertJsonValidationErrors('lignes');

    $r1 = reglement('2026-03-21', '100', $this->c1);
    $this->postJson('/api/v1/lettrage', ['ligne_ids' => [$f, $r1]])->assertCreated();
    $r2 = reglement('2026-03-22', '100', $this->c1);
    $this->postJson('/api/v1/lettrage', ['ligne_ids' => [$f, $r2], 'partiel' => true])->assertJsonValidationErrors('lignes');
});

it('délettre et libère les lignes', function () {
    $f = facture('2026-03-01', '100', $this->c1);
    $r = reglement('2026-03-20', '100', $this->c1);
    $id = $this->postJson('/api/v1/lettrage', ['ligne_ids' => [$f, $r]])->json('data.id');

    $this->deleteJson("/api/v1/lettrage/{$id}")->assertNoContent();
    expect(LigneEcriture::whereIn('id', [$f, $r])->whereNotNull('lettrage_id')->count())->toBe(0);
});

it('lettre automatiquement par référence, montant et combinaison', function () {
    // Référence commune
    facture('2026-02-01', '300', $this->c1, 'FV-9');
    reglement('2026-02-15', '300', $this->c1, 'FV-9');
    // Montant exact (tiers C2)
    facture('2026-03-01', '777.777', $this->c2);
    reglement('2026-03-10', '777.777', $this->c2);
    // Combinaison : un règlement de 1 500 solde deux factures (1 000 + 500)
    facture('2026-04-01', '1000', $this->c1);
    facture('2026-04-05', '500', $this->c1);
    reglement('2026-04-30', '1500', $this->c1);
    // Reste non lettrable
    facture('2026-05-01', '123', $this->c1);

    $this->postJson('/api/v1/lettrage/auto', ['compte_id' => $this->compte411, 'strategies' => ['reference', 'montant', 'combinaison'], 'max_lignes' => 4, 'jours' => 60])
        ->assertOk()
        ->assertJsonPath('data.lettrages', 3)
        ->assertJsonPath('data.lignes', 7);

    $restantes = $this->getJson("/api/v1/lettrage/comptes/{$this->compte411}/lignes")->json('data.lignes');
    expect($restantes)->toHaveCount(1)->and($restantes[0]['debit'])->toBe('123.000');
});

it('résume le reste à lettrer par compte', function () {
    facture('2026-03-01', '100', $this->c1);
    reglement('2026-03-20', '40', $this->c1);

    $compte = collect($this->getJson('/api/v1/lettrage/comptes')->json('data'))->firstWhere('numero', '411');
    expect($compte)->toMatchArray(['lignes_non_lettrees' => 2, 'solde_non_lettre' => '60.000']);
});
