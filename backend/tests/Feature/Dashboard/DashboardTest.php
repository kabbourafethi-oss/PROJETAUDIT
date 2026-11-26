<?php

use App\Domains\Bank\Models\Releve;
use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Dashboard\Models\Annonce;
use Database\Seeders\DemoBanqueSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-11-15 10:00:00');
    $this->cabinet = cabinetInitialise();
    $this->d1 = dossierComplet($this->cabinet, 'D1');
    $this->d2 = dossierComplet($this->cabinet, 'D2');
    $this->admin = utilisateur(RoleCabinet::AdminCabinet, $this->cabinet);
    $this->actingAs($this->admin);

    $c1 = tiersDe($this->d1, 'client', 'C1', '411');
    $f1 = tiersDe($this->d2, 'fournisseur', 'F1', '401');
    // D1 : CA 1 000 en mars, charges 300 en avril ; facture client non réglée
    saisir($this->d1, 'VTE', '2026-03-10', [['411', '1190', '0', $c1], ['707', '0', '1000'], ['43667', '0', '190']]);
    saisir($this->d1, 'OD', '2026-04-10', [['606', '300', '0'], ['541', '0', '300']]);
    // D2 : facture fournisseur non réglée
    saisir($this->d2, 'ACH', '2026-03-10', [['607', '500', '0'], ['401', '0', '500', $f1]]);
});

afterEach(fn () => Carbon::setTestNow());

it('agrège les lignes à lettrer sur tous les dossiers', function () {
    $this->getJson('/api/v1/dashboard/kpis?scope=all')
        ->assertOk()
        ->assertJsonPath('data.lignes_a_lettrer', ['total' => 2, 'dossiers' => 2])
        ->assertJsonPath('data.resultat', null);

    $this->getJson('/api/v1/dashboard/lettrage?scope=all')
        ->assertJsonPath('data.categories', ['clients' => 1, 'fournisseurs' => 1, 'debiteurs_crediteurs' => 0])
        ->assertJsonPath('data.dossiers_concernes', 2)
        ->assertJsonPath('data.dossiers_total', 2);
});

it('restreint au dossier en cours et calcule le résultat de l’exercice', function () {
    $this->withHeaders(enTetesContexte($this->d1))
        ->getJson('/api/v1/dashboard/kpis?scope=current')
        ->assertJsonPath('data.lignes_a_lettrer.total', 1)
        ->assertJsonPath('data.resultat.montant', '700.000');
});

it('exige un dossier ouvert pour le périmètre « dossier en cours »', function () {
    $this->getJson('/api/v1/dashboard/kpis?scope=current')->assertJsonValidationErrors('scope');
});

it('donne le CA et le résultat mensuels', function () {
    $r = $this->withHeaders(enTetesContexte($this->d1))->getJson('/api/v1/dashboard/ca-resultat')->assertOk()->json('data');

    expect($r['mois'])->toHaveCount(12)
        ->and($r['mois'][2])->toMatchArray(['mois' => '2026-03', 'ca' => '1000.000', 'resultat' => '1000.000'])
        ->and($r['mois'][3])->toMatchArray(['ca' => '0.000', 'resultat' => '-300.000'])
        ->and($r['totaux'])->toMatchArray(['ca' => '1000.000', 'resultat' => '700.000']);
});

it('ne montre au collaborateur que ses dossiers', function () {
    $collab = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);
    $collab->entreprisesAffectees()->attach($this->d2);

    $this->actingAs($collab)->getJson('/api/v1/dashboard/lettrage?scope=all')
        ->assertJsonPath('data.dossiers_total', 1)
        ->assertJsonPath('data.par_dossier.0.code', 'D2');
});

it('invalide le cache quand une écriture est enregistrée', function () {
    $this->getJson('/api/v1/dashboard/kpis')->assertJsonPath('data.lignes_a_lettrer.total', 2);

    saisir($this->d2, 'ACH', '2026-05-10', [['607', '10', '0'], ['401', '0', '10', tiersDe($this->d2, 'fournisseur', 'F2', '401')]]);

    $this->getJson('/api/v1/dashboard/kpis')->assertJsonPath('data.lignes_a_lettrer.total', 3);
});

it('signale les relevés à traiter et les dossiers sans relevé récent', function () {
    $compte = DemoBanqueSeeder::creerCompteBancaire($this->d1);
    DemoBanqueSeeder::creerCompteBancaire($this->d2);   // jamais de relevé
    $this->withHeaders(enTetesContexte($this->d1))->post('/api/v1/releves', [
        'compte_bancaire_id' => $compte->id,
        'fichier' => UploadedFile::fake()->createWithContent('r.csv', "Date;Libellé;Référence;Débit;Crédit;Solde\n10/11/2026;COMMISSION;;15;;\n12/11/2026;VIR X;;;100;\n"),
    ], ['Accept' => 'application/json'])->assertCreated();

    $r = $this->getJson('/api/v1/dashboard/releves?scope=all')->json('data');

    expect($r['releves_non_traites'])->toBe(1)
        ->and($r['lignes_a_rapprocher'])->toBe(2)
        ->and($r['par_dossier'][0])->toMatchArray(['code' => 'D1', 'dernier_releve' => '2026-11-12'])
        ->and(collect($r['sans_releve'])->pluck('code')->all())->toBe(['D2']);

    // Seuil paramétrable : à 1 jour, D1 (dernier relevé il y a 3 jours) devient aussi en alerte
    $this->putJson('/api/v1/dashboard/parametres', ['seuil_alerte_releve_jours' => 1])->assertOk();
    expect(collect($this->getJson('/api/v1/dashboard/releves')->json('data.sans_releve'))->pluck('code')->sort()->values()->all())->toBe(['D1', 'D2']);
    expect(Releve::count())->toBe(1);
});

it('liste les prochaines échéances fiscales', function () {
    $e = $this->getJson('/api/v1/dashboard/echeancier')->assertOk()->json('data.echeances');

    expect($e[0])->toMatchArray(['code' => 'DM', 'date' => '2026-11-28', 'jours' => 13])
        ->and(collect($e)->pluck('code')->unique()->sort()->values()->all())->toContain('ACOMPTE');   // 28/12
});

it('enregistre la disposition des widgets par utilisateur', function () {
    $disposition = ['disposition' => [['i' => 'releves', 'x' => 0, 'y' => 0, 'w' => 6, 'h' => 8]], 'masques' => ['taches']];

    $this->putJson('/api/v1/dashboard/disposition', $disposition)->assertOk();
    $this->getJson('/api/v1/dashboard/disposition')->assertJsonPath('data', $disposition);

    $this->actingAs(utilisateur(RoleCabinet::AdminCabinet, $this->cabinet))->getJson('/api/v1/dashboard/disposition')->assertJsonPath('data', null);
});

it('affiche une annonce jusqu’à ce qu’elle soit masquée', function () {
    $a = Annonce::create(['titre' => 'Webinaire', 'contenu' => 'Inscrivez-vous', 'debut' => '2026-11-01']);

    $this->getJson('/api/v1/annonces/actives')->assertJsonCount(1, 'data');

    $this->postJson("/api/v1/annonces/{$a->id}/masquer", ['mode' => 'plus_tard'])->assertNoContent();
    $this->getJson('/api/v1/annonces/actives')->assertJsonCount(0, 'data');

    Carbon::setTestNow('2026-11-23');   // report de 7 jours échu
    $this->getJson('/api/v1/annonces/actives')->assertJsonCount(1, 'data');

    $this->postJson("/api/v1/annonces/{$a->id}/masquer", ['mode' => 'definitif']);
    Carbon::setTestNow('2027-01-01');
    $this->getJson('/api/v1/annonces/actives')->assertJsonCount(0, 'data');
});

it('réserve la gestion des annonces et des paramètres aux administrateurs', function () {
    $this->actingAs(utilisateur(RoleCabinet::Collaborateur, $this->cabinet));

    $this->postJson('/api/v1/annonces', ['titre' => 'X', 'contenu' => 'Y', 'affichage' => 'banniere', 'debut' => '2026-11-01'])->assertForbidden();
    $this->putJson('/api/v1/dashboard/parametres', ['seuil_alerte_releve_jours' => 10])->assertForbidden();
});
