<?php

use App\Domains\Bank\Models\LigneReleve;
use App\Domains\Core\Enums\RoleCabinet;
use Database\Seeders\DemoBanqueSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    $this->actingAs(utilisateur(RoleCabinet::AdminCabinet, $this->cabinet))->withHeaders(enTetesContexte($this->dossier));
    $this->compte = DemoBanqueSeeder::creerCompteBancaire($this->dossier);
    $this->client = tiersDe($this->dossier, 'client', 'C1', '411');
});

function releve(string $lignes, string $nom = 'releve.csv'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nom, "Date;Libellé;Référence;Débit;Crédit;Solde\n".$lignes);
}

function importer(UploadedFile $fichier): TestResponse
{
    return test()->post('/api/v1/releves', ['compte_bancaire_id' => test()->compte->id, 'fichier' => $fichier], ['Accept' => 'application/json']);
}

it('importe un relevé, applique les règles et écarte les doublons', function () {
    $csv = "05/03/2026;VIR CLIENT C1;;;1 190,000;1190,000\n"
        ."28/03/2026;COMMISSION TENUE DE COMPTE;;15,000;;1175,000\n"
        ."28/03/2026;COMMISSION TENUE DE COMPTE;;15,000;;1160,000\n";   // deux frais identiques le même jour : légitimes

    importer(releve($csv))->assertCreated()->assertJsonPath('data.nb_lignes', 3)->assertJsonPath('data.solde_final', '1160.000');

    $frais = LigneReleve::where('libelle', 'COMMISSION TENUE DE COMPTE')->get();
    expect($frais)->toHaveCount(2)
        ->and($frais->every(fn ($l) => $l->compte_id === compteId($this->dossier, '627')))->toBeTrue();

    // Ré-import du même fichier : tout est doublon
    importer(releve($csv, 'releve-bis.csv'))->assertCreated()->assertJsonPath('data.nb_lignes', 0)->assertJsonPath('data.nb_doublons', 3);
});

it('signale les colonnes absentes ou les dates invalides', function () {
    $this->post('/api/v1/releves', ['compte_bancaire_id' => $this->compte->id, 'fichier' => UploadedFile::fake()->createWithContent('x.csv', "Jour;Texte\n01/01/2026;x\n")], ['Accept' => 'application/json'])
        ->assertJsonValidationErrors('fichier');
    importer(releve("31/02/2026;X;;10;;\n"))->assertJsonValidationErrors('fichier');
});

it('génère et rapproche les écritures des lignes affectées', function () {
    importer(releve("28/03/2026;COMMISSION TENUE DE COMPTE;;15,000;;\n"));
    $ligne = LigneReleve::first();

    $this->postJson('/api/v1/releves/generer-ecritures', ['compte_bancaire_id' => $this->compte->id, 'ids' => [$ligne->id]])
        ->assertOk()->assertJsonPath('data.creees', 1);

    $ligne->refresh();
    expect($ligne->statut)->toBe('rapprochee')
        ->and($ligne->ecriture_id)->not->toBeNull();

    $e = $this->getJson("/api/v1/ecritures/{$ligne->ecriture_id}")->json('data');
    expect($e['source'])->toBe('releve')
        ->and(collect($e['lignes'])->map(fn ($l) => [$l['compte']['numero'], $l['debit'], $l['credit']])->all())
        ->toBe([['532', '0.000', '15.000'], ['627', '15.000', '0.000']]);
});

it('rapproche manuellement en contrôlant montant et sens, puis délie', function () {
    $e = saisir($this->dossier, 'BQ1', '2026-03-04', [['532', '1190', '0'], ['411', '0', '1190', $this->client]]);
    $ligne532 = $e->lignes->firstWhere('compte_id', compteId($this->dossier, '532'))->id;
    importer(releve("05/03/2026;VIR CLIENT;;;1190;\n06/03/2026;CHEQUE;;1190;;\n"));
    [$entree, $sortie] = LigneReleve::orderBy('date')->get()->all();

    $base = ['compte_bancaire_id' => $this->compte->id, 'ligne_ecriture_id' => $ligne532];
    $this->postJson('/api/v1/rapprochement', $base + ['ligne_releve_id' => $sortie->id])->assertJsonValidationErrors('rapprochement');
    $this->postJson('/api/v1/rapprochement', $base + ['ligne_releve_id' => $entree->id])->assertOk();
    $this->postJson('/api/v1/rapprochement', $base + ['ligne_releve_id' => $entree->id])->assertJsonValidationErrors('rapprochement');

    $this->postJson('/api/v1/rapprochement/delier', ['compte_bancaire_id' => $this->compte->id, 'ligne_releve_id' => $entree->id])->assertOk();
    expect($entree->fresh()->statut)->toBe('a_traiter');
});

it('rapproche automatiquement dans la tolérance de dates', function () {
    saisir($this->dossier, 'BQ1', '2026-03-01', [['532', '500', '0'], ['706', '0', '500']]);
    saisir($this->dossier, 'BQ1', '2026-03-01', [['532', '800', '0'], ['706', '0', '800']]);
    importer(releve("03/03/2026;VIR A;;;500;\n20/03/2026;VIR B;;;800;\n"));

    $this->postJson('/api/v1/rapprochement/auto', ['compte_bancaire_id' => $this->compte->id, 'jours' => 5])->assertJsonPath('data.rapprochees', 1);
    $this->postJson('/api/v1/rapprochement/auto', ['compte_bancaire_id' => $this->compte->id, 'jours' => 30])->assertJsonPath('data.rapprochees', 1);
});

it("produit l'état de rapprochement avec les suspens à la date", function () {
    saisir($this->dossier, 'AN', '2026-01-01', [['532', '1000', '0'], ['101', '0', '1000']]);
    saisir($this->dossier, 'BQ1', '2026-03-29', [['622', '200', '0'], ['532', '0', '200']]);   // débité le 01/04 par la banque
    importer(releve("01/04/2026;VIR HONORAIRES;;200;;800\n31/03/2026;AGIOS DEBITEURS;;7,500;;992,500\n"));
    $this->postJson('/api/v1/rapprochement/auto', ['compte_bancaire_id' => $this->compte->id, 'jours' => 5]);

    $etat = $this->getJson("/api/v1/rapprochement/etat?compte_bancaire_id={$this->compte->id}&date=2026-03-31")->json('data');

    expect($etat['solde_comptable'])->toBe('800.000')
        ->and($etat['solde_releve'])->toBe('992.500')
        ->and($etat['suspens_comptables'])->toHaveCount(1)       // virement du 29/03, rapproché au 01/04
        ->and($etat['suspens_bancaires'])->toHaveCount(1)         // agios non comptabilisés
        ->and($etat['ecart'])->toBe('0.000');
});

it('exporte l’état de rapprochement en PDF', function () {
    $this->get("/api/v1/rapprochement/etat?compte_bancaire_id={$this->compte->id}&format=pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('isole les comptes bancaires par dossier', function () {
    $autre = dossierComplet($this->cabinet, 'D2');
    $compteAutre = DemoBanqueSeeder::creerCompteBancaire($autre);

    $this->getJson("/api/v1/rapprochement?compte_bancaire_id={$compteAutre->id}")->assertNotFound();
});
