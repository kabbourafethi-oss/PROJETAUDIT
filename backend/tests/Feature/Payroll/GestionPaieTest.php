<?php

use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Payroll\Models\BulletinPaie;
use App\Domains\Payroll\Models\ConventionCollective;
use App\Domains\Payroll\Models\Salarie;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * Phase 8b — congés, pointage, états de paie, intégration comptable, import des salariés.
 */
beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    $this->user = utilisateur(RoleCabinet::AssistantPaie, $this->cabinet);
    $this->user->entreprisesAffectees()->attach($this->dossier);
    $this->actingAs($this->user)->withHeaders(enTetesContexte($this->dossier));
});

function nouveauSalarie(array $champs = []): int
{
    return test()->postJson('/api/v1/paie/salaries', $champs + [
        'matricule' => 'S001', 'nom' => 'Ben Salah', 'prenom' => 'Amine', 'date_embauche' => '2024-03-01', 'cin' => '01234567',
        'regime' => 'CNSS_RG', 'type_paie' => 'mensuelle', 'salaire_base' => '2000', 'chef_famille' => true, 'enfants_charge' => 2,
    ])->assertCreated()->json('data.id');
}

function calculer(int $annee, int $mois, array $elements = []): void
{
    test()->postJson('/api/v1/paie/bulletins/calculer', ['annee' => $annee, 'mois' => $mois, 'elements' => $elements])->assertOk()->assertJsonPath('data.erreurs', []);
}

function lignesBulletin(int $salarieId, int $annee, int $mois): array
{
    $b = BulletinPaie::where('salarie_id', $salarieId)->where('annee', $annee)->where('mois', $mois)->firstOrFail();

    return $b->lignes()->pluck('montant', 'code')->all() + ['_id' => $b->id];
}

function validerMois(int $annee, int $mois): void
{
    $ids = BulletinPaie::where('annee', $annee)->where('mois', $mois)->pluck('id')->all();
    test()->postJson('/api/v1/paie/bulletins/valider', ['ids' => $ids])->assertOk();
}

// ─── Congés et absences ────────────────────────────────────────────────────

it('retient automatiquement les absences non payées du mois, sauf saisie contraire', function () {
    $id = nouveauSalarie();
    // Lundi 2 et mardi 3 mars 2026 : 2 jours ouvrés (calculés)
    $this->postJson('/api/v1/paie/conges', ['salarie_id' => $id, 'nature' => 'absence_non_payee', 'date_debut' => '2026-03-02', 'date_fin' => '2026-03-03', 'statut' => 'valide'])
        ->assertCreated()->assertJsonPath('data.jours', '2.0');
    // Congé payé : sans effet sur le salaire
    $this->postJson('/api/v1/paie/conges', ['salarie_id' => $id, 'nature' => 'conge_paye', 'date_debut' => '2026-03-09', 'date_fin' => '2026-03-14', 'statut' => 'valide'])
        ->assertCreated()->assertJsonPath('data.jours', '6.0');

    calculer(2026, 3);
    // 2 × (2 000 / 26 = 76,923) = 153,846
    expect(lignesBulletin($id, 2026, 3)['ABSENCE'])->toBe('153.846');

    // Une saisie explicite sur le bulletin l'emporte
    calculer(2026, 3, [$id => ['JOURS_ABSENCE' => '0']]);
    expect(lignesBulletin($id, 2026, 3))->not->toHaveKey('ABSENCE');
});

it('calcule le solde de congés payés (jours acquis par mois moins jours pris)', function () {
    $id = nouveauSalarie();
    $this->postJson('/api/v1/paie/conges', ['salarie_id' => $id, 'nature' => 'conge_paye', 'date_debut' => '2026-04-06', 'date_fin' => '2026-04-08', 'statut' => 'valide'])->assertCreated();
    $this->postJson('/api/v1/paie/conges', ['salarie_id' => $id, 'nature' => 'conge_paye', 'date_debut' => '2026-05-04', 'date_fin' => '2026-05-04', 'statut' => 'refuse'])->assertCreated();

    $solde = $this->getJson('/api/v1/paie/conges/soldes?date=2026-06-15')->json('data.0');
    expect($solde['acquis'])->toBe('6.0')->and($solde['pris'])->toBe('3.0')->and($solde['solde'])->toBe('3.0');
});

it('refuse une absence non payée sur un mois dont le bulletin est validé', function () {
    $id = nouveauSalarie();
    calculer(2026, 1);
    validerMois(2026, 1);

    $this->postJson('/api/v1/paie/conges', ['salarie_id' => $id, 'nature' => 'absence_non_payee', 'date_debut' => '2026-01-20', 'date_fin' => '2026-01-20', 'statut' => 'valide'])
        ->assertJsonValidationErrors('date_debut');
    // Un congé payé reste possible
    $this->postJson('/api/v1/paie/conges', ['salarie_id' => $id, 'nature' => 'conge_paye', 'date_debut' => '2026-01-20', 'date_fin' => '2026-01-20', 'statut' => 'valide'])->assertCreated();
});

// ─── Pointage ──────────────────────────────────────────────────────────────

it('alimente les heures du bulletin par le pointage, figé une fois le mois validé', function () {
    $id = nouveauSalarie();
    $this->putJson('/api/v1/paie/pointages?annee=2026&mois=2', ['lignes' => [['salarie_id' => $id, 'heures_normales' => 173.33, 'hs_125' => 8, 'hs_175' => 0]]])
        ->assertOk()->assertJsonPath('data.0.hs_125', '8.00');

    calculer(2026, 2);
    // 2 000 / 173,33 = 11,539 ; 8 × 11,539 × 125 % = 115,390
    expect(lignesBulletin($id, 2026, 2)['HS_125'])->toBe('115.390');

    validerMois(2026, 2);
    $this->putJson('/api/v1/paie/pointages?annee=2026&mois=2', ['lignes' => [['salarie_id' => $id, 'heures_normales' => 173.33, 'hs_125' => 10, 'hs_175' => 0]]])
        ->assertJsonValidationErrors('lignes.0.heures_normales');
    $this->getJson('/api/v1/paie/pointages?annee=2026&mois=2')->assertJsonPath('data.0.verrouille', true);
});

// ─── Intégration comptable ─────────────────────────────────────────────────

it('LIVRABLE — intègre la paie du mois en une écriture équilibrée, conforme au cas chiffré', function () {
    nouveauSalarie();
    calculer(2026, 1, []);
    // Prime de présence de 100 : cas chiffré de la phase 8a
    $id = Salarie::first()->id;
    calculer(2026, 1, [$id => ['PRIME_PRESENCE' => '100']]);

    $this->getJson('/api/v1/paie/integration/apercu?annee=2026&mois=1')->assertJsonValidationErrors('mois'); // rien de validé
    validerMois(2026, 1);

    $apercu = collect($this->getJson('/api/v1/paie/integration/apercu?annee=2026&mois=1')->assertOk()->json('data.apercu'))->keyBy('compte');
    expect($apercu['640']['debit'])->toBe('2100.000')          // brut
        ->and($apercu['647']['debit'])->toBe('366.870')        // CNSS patronale 358,470 + AT 8,400
        ->and($apercu['661']['debit'])->toBe('42.000')         // TFP + FOPROLOS
        ->and($apercu['453']['credit'])->toBe('570.150')       // 203,280 + 366,870
        ->and($apercu['432']['credit'])->toBe('285.791')       // IRPP 277,349 + CSS 8,442
        ->and($apercu['437']['credit'])->toBe('42.000')
        ->and($apercu['425']['credit'])->toBe('1610.929');     // net à payer

    $ecritureId = $this->postJson('/api/v1/paie/integration/integrer', ['annee' => 2026, 'mois' => 1])->assertCreated()->json('data.ecriture_id');
    $e = Ecriture::with('lignes', 'journal')->find($ecritureId);
    expect($e->journal->code)->toBe('PAI')
        ->and($e->date->toDateString())->toBe('2026-01-31')
        ->and($e->statut->value)->toBe('brouillard')
        ->and($e->reference)->toBe('PAIE-2026-01')
        ->and(bcadd((string) $e->lignes->sum('debit'), '0', 3))->toBe('2508.870')
        ->and(bcadd((string) $e->lignes->sum('credit'), '0', 3))->toBe('2508.870');

    // Réintégrer remplace l'écriture au brouillard (même pièce) ; validée, il faut contrepasser
    $this->postJson('/api/v1/paie/integration/integrer', ['annee' => 2026, 'mois' => 1])->assertCreated()->assertJsonPath('data.ecriture_id', $ecritureId);
    $this->withHeaders(enTetesContexte($this->dossier))->postJson('/api/v1/ecritures/valider', ['ids' => [$ecritureId]])->assertOk();
    $this->postJson('/api/v1/paie/integration/integrer', ['annee' => 2026, 'mois' => 1])->assertJsonValidationErrors('mois');
    $this->getJson('/api/v1/paie/integration/suivi?annee=2026')->assertJsonPath('data.0.statut', 'validee');
});

it("refuse l'intégration si une rubrique n'a pas de compte", function () {
    nouveauSalarie();
    $this->postJson('/api/v1/paie/rubriques', [
        'code' => 'PRIME_X', 'libelle' => 'Prime exceptionnelle', 'ordre' => 60, 'type' => 'brut', 'sens' => 'gain', 'formule' => 'MONTANT',
        'base' => '75', 'c_brut' => 1, 'c_cot_sal' => 0, 'c_cot_pat' => 0, 'c_imposable' => 1, 'c_net' => 1,
    ])->assertCreated();
    calculer(2026, 1);
    validerMois(2026, 1);

    $this->getJson('/api/v1/paie/integration/apercu?annee=2026&mois=1')
        ->assertJsonValidationErrors('modele')
        ->assertJsonFragment(['Rubriques sans compte dans le modèle d’intégration : PRIME_X.']);
});

// ─── États ─────────────────────────────────────────────────────────────────

it('produit journal, récapitulatif, déclaration CNSS et ordre de virement', function () {
    $a = nouveauSalarie(['rib' => '12345678901234567890', 'banque' => 'BIAT']);
    $b = nouveauSalarie(['matricule' => 'S002', 'nom' => 'Trabelsi', 'prenom' => 'Nour', 'cin' => '07654321', 'salaire_base' => '1500', 'chef_famille' => false, 'enfants_charge' => 0]);
    foreach ([1, 2] as $m) {
        calculer(2026, $m);
        validerMois(2026, $m);
    }

    $journal = $this->getJson('/api/v1/paie/etats/journal?annee=2026&mois=1')->assertOk()->json('data');
    expect($journal['lignes'])->toHaveCount(2)->and($journal['totaux']['brut'])->toBe('3500.000');

    $recap = collect($this->getJson('/api/v1/paie/etats/recapitulatif?annee=2026&mois=1')->json('data'))->keyBy('code');
    expect($recap['SAL_BASE']['montant'])->toBe('3500.000')->and($recap['SAL_BASE']['salaries'])->toBe(2);

    $cnss = $this->getJson('/api/v1/paie/etats/cnss?annee=2026&trimestre=1')->assertOk()->json('data');
    expect($cnss['totaux']['m1'])->toBe('3500.000')->and($cnss['totaux']['m3'])->toBe('0.000')->and($cnss['totaux']['total'])->toBe('7000.000')
        // 9,68 % de 7 000 = 677,600 ; 17,07 % = 1 194,900 ; 0,4 % = 28,000
        ->and($cnss['cotisations']['salariale'])->toBe('677.600')
        ->and($cnss['cotisations']['patronale'])->toBe('1194.900')
        ->and($cnss['cotisations']['total'])->toBe('1900.500');

    $virement = $this->getJson('/api/v1/paie/etats/virement?annee=2026&mois=2')->json('data');
    expect($virement['virements'])->toHaveCount(2)->and($virement['rib_manquants'])->toBe(1);

    $this->get('/api/v1/paie/etats/journal?annee=2026&mois=1&format=xlsx')->assertOk();
    $this->get('/api/v1/paie/etats/cnss?annee=2026&trimestre=1&format=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get("/api/v1/paie/etats/salaries/{$a}/certificat?annee=2026")->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get("/api/v1/paie/etats/salaries/{$b}/attestation?annee=2026")->assertOk()->assertHeader('content-type', 'application/pdf');

    $annuel = $this->getJson("/api/v1/paie/etats/salaries/{$a}/certificat?annee=2026&format=json")->json('data');
    expect($annuel['mois'])->toBe(2)->and($annuel['irpp'])->toBe(bcmul('2', BulletinPaie::where('salarie_id', $a)->where('mois', 1)->value('montants')['IRPP'], 3));
});

// ─── Import des salariés ───────────────────────────────────────────────────

it('importe des salariés depuis un CSV, tout ou rien', function () {
    $csv = "Matricule;Nom;Prénom;CIN;Date d'embauche;Salaire de base;Chef de famille;Enfants;RIB\n"
        ."S010;Haddad;Karim;11223344;01/02/2025;1 250,500;oui;2;\n"
        ."S011;Gharbi;Ines;123;15/03/2025;980;non;0;\n";
    $fichier = UploadedFile::fake()->createWithContent('salaries.csv', $csv);

    $this->post('/api/v1/paie/salaries/import', ['fichier' => $fichier], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('data.erreurs.0.ligne', 3);
    expect(Salarie::count())->toBe(0);

    $csv = str_replace(';123;', ';12345678;', $csv);
    $this->post('/api/v1/paie/salaries/import', ['fichier' => UploadedFile::fake()->createWithContent('salaries.csv', $csv)], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.importes', 2);
    $s = Salarie::where('matricule', 'S010')->first();
    expect($s->salaire_base)->toBe('1250.500')->and($s->chef_famille)->toBeTrue()->and($s->enfants_charge)->toBe(2)
        ->and($s->date_embauche->toDateString())->toBe('2025-02-01');
});

// ─── Conventions collectives ───────────────────────────────────────────────

it('retrouve le salaire minimal conventionnel en vigueur', function () {
    $admin = utilisateur(RoleCabinet::AdminCabinet, $this->cabinet);
    $convention = ConventionCollective::where('cabinet_id', $this->cabinet->id)->where('code', 'COMMERCE')->firstOrFail();
    foreach ([['2024-05-01', '600'], ['2025-05-01', '640']] as [$effet, $salaire]) {
        $this->actingAs($admin)->postJson('/api/v1/grilles-salaires', ['convention_id' => $convention->id, 'categorie' => 'A', 'echelon' => '3', 'salaire_base' => $salaire, 'effet_debut' => $effet])->assertCreated();
    }

    expect($convention->salaireMinimal('A', '3', Carbon::parse('2025-01-15')))->toBe('600.000')
        ->and($convention->salaireMinimal('A', '3', Carbon::parse('2026-01-15')))->toBe('640.000')
        ->and($convention->salaireMinimal('B', '1', Carbon::parse('2026-01-15')))->toBeNull();
});
