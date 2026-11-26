<?php

use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Payroll\Models\BulletinPaie;
use App\Domains\Payroll\Models\ParametresPaie;

/**
 * Phase 8a — livrable : bulletins conformes à des cas chiffrés à la main, au millime.
 */
beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    $this->user = utilisateur(RoleCabinet::AssistantPaie, $this->cabinet);
    $this->user->entreprisesAffectees()->attach($this->dossier);
    $this->actingAs($this->user)->withHeaders(enTetesContexte($this->dossier));
});

function salarie(array $champs = []): int
{
    return test()->postJson('/api/v1/paie/salaries', $champs + [
        'matricule' => 'S001', 'nom' => 'Ben Salah', 'prenom' => 'Amine', 'date_embauche' => '2024-03-01',
        'regime' => 'CNSS_RG', 'type_paie' => 'mensuelle', 'salaire_base' => '2000', 'chef_famille' => false, 'enfants_charge' => 0,
    ])->assertCreated()->json('data.id');
}

/** Calcule le bulletin d'un salarié et le renvoie (avec ses lignes, montant par code). */
function bulletin(int $salarieId, int $annee, int $mois, array $elements = []): array
{
    test()->postJson('/api/v1/paie/bulletins/calculer', ['annee' => $annee, 'mois' => $mois, 'salarie_ids' => [$salarieId], 'elements' => [$salarieId => $elements]])
        ->assertOk()->assertJsonPath('data.erreurs', []);
    $id = BulletinPaie::where('salarie_id', $salarieId)->where('annee', $annee)->where('mois', $mois)->value('id');
    $b = test()->getJson("/api/v1/paie/bulletins/{$id}")->assertOk()->json('data');
    $b['l'] = collect($b['lignes'])->pluck('montant', 'code')->all();

    return $b;
}

it('LIVRABLE — calcule un bulletin mensuel conforme au cas chiffré (chef de famille, 2 enfants)', function () {
    $id = salarie(['chef_famille' => true, 'enfants_charge' => 2]);
    $b = bulletin($id, 2026, 1, ['PRIME_PRESENCE' => '100']);

    // Brut 2 100 ; CNSS 9,68 % = 203,280 ; imposable 1 896,720 → 22 760,640 / an
    // frais pro 10 % plafonnés à 2 000 ; déductions 300 + 2 × 100 = 500 ; assiette 20 260,640
    // IRPP 750 + 2 500 + 260,640 × 30 % = 3 328,192 → 277,349 / mois ; CSS 0,5 % × 20 260,640 = 101,303 → 8,442 / mois
    // CSS (20 260,640 − 5 000) × 0,5 % = 76,3032 → 6,359 / mois
    expect($b['brut'])->toBe('2100.000')
        ->and($b['l']['SAL_BASE'])->toBe('2000.000')
        ->and($b['l']['PRIME_PRES'])->toBe('100.000')
        ->and($b['l']['CNSS'])->toBe('203.280')
        ->and($b['cot_sal'])->toBe('203.280')
        ->and($b['imposable'])->toBe('1896.720')
        ->and($b['trace']['ASSIETTE_IRPP'])->toBe('20260.640')
        ->and($b['trace']['IRPP_ANNUEL'])->toBe('3328.192')
        ->and($b['l']['IRPP'])->toBe('277.349')
        ->and($b['l']['CSS'])->toBe('8.442')
        ->and($b['net'])->toBe('1610.929');

    // Charges patronales : CNSS 17,07 % = 358,470 ; AT 0,4 % = 8,400 ; TFP 1 % = 21 ; FOPROLOS 1 % = 21
    expect($b['l']['CNSS_PAT'])->toBe('358.470')
        ->and($b['l']['ACC_TRAV'])->toBe('8.400')
        ->and($b['l']['TFP'])->toBe('21.000')
        ->and($b['l']['FOPROLOS'])->toBe('21.000')
        ->and($b['cot_pat'])->toBe('408.870');

    // Les sous-totaux sont affichés, les rubriques nulles (heures sup, avance…) ne le sont pas
    expect($b['l'])->toHaveKey('TOT_BRUT')->not->toHaveKey('HS_125')->not->toHaveKey('AVANCE');
});

it('calcule heures supplémentaires, absences, indemnité non soumise et avance', function () {
    $id = salarie(['salaire_base' => '2600']);
    $b = bulletin($id, 2026, 1, ['HS_125' => '10', 'JOURS_ABSENCE' => '2', 'IND_TRANSPORT' => '60', 'AVANCE' => '150']);

    // Taux horaire 2 600 / 173,33 = 15,000 ; HS 10 × 15 × 125 % = 187,500 ; absence 2 × (2 600 / 26) = 200
    expect($b['l']['HS_125'])->toBe('187.500')
        ->and($b['l']['ABSENCE'])->toBe('200.000')
        ->and($b['brut'])->toBe('2587.500')
        ->and($b['l']['IND_TRANSPORT'])->toBe('60.000')
        ->and($b['l']['AVANCE'])->toBe('150.000');

    // Net = imposable − IRPP − CSS + transport − avance
    $attendu = bcsub(bcsub(bcsub(bcadd($b['imposable'], '60', 3), $b['l']['IRPP'], 3), $b['l']['CSS'], 3), '150', 3);
    expect($b['net'])->toBe($attendu);
});

it("applique l'IRPP ajusté (régularisation sur les mois restants)", function () {
    ParametresPaie::where('entreprise_id', $this->dossier->id)->update(['mode_irpp' => 'ajuste']);
    $id = salarie(['salaire_base' => '1500']);

    // Janvier, salaire constant : identique au mode mensuel
    // imposable 1 354,800 → 16 257,600 − 1 625,760 = 14 631,840 → IRPP 750 + 1 157,960 = 1 907,960 → 158,997
    $janvier = bulletin($id, 2026, 1);
    expect($janvier['l']['IRPP'])->toBe('158.997')->and($janvier['l']['CSS'])->toBe('6.097');
    $this->postJson('/api/v1/paie/bulletins/valider', ['ids' => [$janvier['id']]])->assertOk();

    // Février avec une prime de 1 200 : brut 2 700, imposable 2 438,640, 11 mois restants
    // base 1 354,800 + 2 438,640 × 11 = 28 179,840 → assiette 26 179,840 → IRPP annuel 5 103,952
    // IRPP du mois = (5 103,952 − 158,997) / 11 = 449,541   (mode mensuel : 452,425)
    $fevrier = bulletin($id, 2026, 2, ['PRIME_PRESENCE' => '1200']);
    expect($fevrier['imposable'])->toBe('2438.640')
        ->and($fevrier['trace']['CUMUL_IRPP_ANT'])->toBe('158.997')
        ->and($fevrier['trace']['IRPP_ANNUEL'])->toBe('5103.952')
        ->and($fevrier['l']['IRPP'])->toBe('449.541');

    ParametresPaie::where('entreprise_id', $this->dossier->id)->update(['mode_irpp' => 'mensuel']);
    expect(bulletin($id, 2026, 2, ['PRIME_PRESENCE' => '1200'])['l']['IRPP'])->toBe('452.425');
});

it('fige un bulletin validé et impose la validation dans l’ordre des mois', function () {
    $id = salarie();
    $janvier = bulletin($id, 2026, 1);
    $fevrier = bulletin($id, 2026, 2);

    $this->postJson('/api/v1/paie/bulletins/valider', ['ids' => [$fevrier['id']]])->assertJsonValidationErrors('ids');
    $this->postJson('/api/v1/paie/bulletins/valider', ['ids' => [$janvier['id'], $fevrier['id']]])->assertOk()->assertJsonPath('data.valides', 2);

    // Recalcul ignoré, modification et suppression refusées
    $this->postJson('/api/v1/paie/bulletins/calculer', ['annee' => 2026, 'mois' => 1])->assertJsonPath('data.calcules', 0);
    $this->putJson("/api/v1/paie/bulletins/{$janvier['id']}/elements", ['elements' => ['PRIME_PRESENCE' => '50']])->assertJsonValidationErrors('bulletin');
    $this->deleteJson("/api/v1/paie/bulletins/{$janvier['id']}")->assertJsonValidationErrors('bulletin');
});

it('recalcule un brouillard quand on change ses éléments variables', function () {
    $id = salarie();
    $b = bulletin($id, 2026, 3);

    $this->putJson("/api/v1/paie/bulletins/{$b['id']}/elements", ['elements' => ['PRIME_RENDEMENT' => '300']])
        ->assertOk()
        ->assertJsonPath('data.brut', '2300.000')
        ->assertJsonPath('data.elements.PRIME_RENDEMENT', '300');
});

it('utilise la version du barème en vigueur sur le mois calculé', function () {
    $id = salarie();
    // Barème fictif « 2027 » : 10 % au premier dinar
    $this->postJson('/api/v1/paie/operandes', [
        'code' => 'IRPP_ANNUEL', 'libelle' => 'Barème test 2027', 'type' => 'tranche', 'memo' => 'TRANCHE', 'effet_debut' => '2027-01-01',
        'definition' => ['base' => 'ASSIETTE_IRPP', 'mode' => 'progressif', 'lignes' => [['de' => '0', 'a' => null, 'taux' => '10']]],
    ])->assertCreated();

    $b2026 = bulletin($id, 2026, 12);
    $b2027 = bulletin($id, 2027, 1);
    expect($b2026['trace']['IRPP_ANNUEL'])->not->toBe($b2027['trace']['IRPP_ANNUEL'])
        ->and($b2027['trace']['IRPP_ANNUEL'])->toBe(bcmul($b2027['trace']['ASSIETTE_IRPP'], '0.10', 3));
});

it('signale clairement une erreur de paramétrage', function () {
    $id = salarie();
    $rubrique = $this->postJson('/api/v1/paie/rubriques', [
        'code' => 'PRIME_X', 'libelle' => 'Prime mal paramétrée', 'ordre' => 60, 'type' => 'brut', 'sens' => 'gain', 'formule' => 'MONTANT',
        'base' => 'OPERANDE_INEXISTANT', 'c_brut' => 1, 'c_cot_sal' => 0, 'c_cot_pat' => 0, 'c_imposable' => 1, 'c_net' => 1,
    ])->assertCreated();

    $this->postJson('/api/v1/paie/bulletins/calculer', ['annee' => 2026, 'mois' => 1])
        ->assertOk()
        ->assertJsonPath('data.calcules', 0)
        ->assertJsonPath('data.erreurs.0.message', 'Opérande « OPERANDE_INEXISTANT » inconnu ou hors période de validité (rubrique PRIME_X).');

    // Une formule qui utilise un terme vide est refusée à l'enregistrement
    $this->postJson('/api/v1/paie/rubriques', [
        'code' => 'PRIME_Y', 'libelle' => 'Sans base', 'ordre' => 61, 'type' => 'brut', 'sens' => 'gain', 'formule' => 'BT',
        'taux' => '10', 'c_brut' => 1, 'c_cot_sal' => 0, 'c_cot_pat' => 0, 'c_imposable' => 1, 'c_net' => 1,
    ])->assertJsonValidationErrors('base');
});

it('détecte une formule circulaire', function () {
    $this->postJson('/api/v1/paie/operandes', ['code' => 'BOUCLE_A', 'libelle' => 'A', 'type' => 'calcul', 'definition' => ['lignes' => [['op' => '+', 'valeur' => 'BOUCLE_B']]]])->assertCreated();
    $this->postJson('/api/v1/paie/operandes', ['code' => 'BOUCLE_B', 'libelle' => 'B', 'type' => 'calcul', 'definition' => ['lignes' => [['op' => '+', 'valeur' => 'BOUCLE_A']]]])->assertCreated();
    $this->postJson('/api/v1/paie/rubriques', [
        'code' => 'BOUCLE', 'libelle' => 'Boucle', 'ordre' => 60, 'type' => 'brut', 'sens' => 'gain', 'formule' => 'MONTANT',
        'base' => 'BOUCLE_A', 'c_brut' => 1, 'c_cot_sal' => 0, 'c_cot_pat' => 0, 'c_imposable' => 1, 'c_net' => 1,
    ])->assertCreated();
    salarie();

    $this->postJson('/api/v1/paie/bulletins/calculer', ['annee' => 2026, 'mois' => 1])
        ->assertJsonPath('data.erreurs.0.message', 'Formule circulaire : BOUCLE_A → BOUCLE_B → BOUCLE_A.');
});

it('valide la définition des opérandes selon leur type', function () {
    $this->postJson('/api/v1/paie/operandes', ['code' => 'T1', 'libelle' => 'Tranches', 'type' => 'tranche', 'definition' => [
        'base' => 'BRUT', 'mode' => 'progressif', 'lignes' => [['de' => '100', 'a' => '50', 'taux' => '5']],
    ]])->assertJsonValidationErrors('definition.lignes.0.a');
    $this->postJson('/api/v1/paie/operandes', ['code' => 'S1', 'libelle' => 'Champ', 'type' => 'salarie', 'definition' => ['champ' => 'inconnu']])
        ->assertJsonValidationErrors('definition.champ');
});

it('limite les rubriques au modèle de bulletin du salarié', function () {
    $horaire = $this->getJson('/api/v1/paie/modeles-bulletin')->collect('data')->firstWhere('code', 'HORAIRE');
    $id = salarie(['type_paie' => 'horaire', 'salaire_base' => '0', 'taux_horaire' => '5.500', 'modele_bulletin_id' => $horaire['id']]);

    $b = bulletin($id, 2026, 1, ['HEURES_TRAV' => '160']);
    expect($b['l']['SAL_HORAIRE'])->toBe('880.000')->and($b['l'])->not->toHaveKey('SAL_BASE');
});

it('produit la fiche de paie en PDF', function () {
    $id = salarie();
    $b = bulletin($id, 2026, 1);

    $this->get("/api/v1/paie/bulletins/{$b['id']}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
});

it("refuse le calcul avant l'embauche et isole les dossiers", function () {
    $id = salarie(['date_embauche' => '2026-06-01']);
    $this->postJson('/api/v1/paie/bulletins/calculer', ['annee' => 2026, 'mois' => 3, 'salarie_ids' => [$id]])->assertJsonPath('data.calcules', 0);

    $autre = dossierComplet($this->cabinet, 'D999');
    // Dossier non affecté : accès refusé ; affecté : le salarié d'un autre dossier reste invisible
    $this->withHeaders(enTetesContexte($autre))->getJson("/api/v1/paie/salaries/{$id}")->assertForbidden();
    $this->user->entreprisesAffectees()->attach($autre);
    $this->withHeaders(enTetesContexte($autre))->getJson("/api/v1/paie/salaries/{$id}")->assertNotFound();
});

it("applique les déductions pour enfants de l'article 40", function () {
    // 5 enfants à charge dont 1 étudiant sans bourse, plus 1 enfant infirme :
    // chef 300 + étudiant 1 000 (parmi les 4 premiers) + 3 autres × 100 (places restantes) + infirme 2 000 = 3 600
    $id = salarie(['salaire_base' => '1000', 'chef_famille' => true, 'enfants_charge' => 5, 'enfants_etudiants' => 1, 'enfants_handicapes' => 1]);
    $b = bulletin($id, 2026, 1);

    expect($b['trace']['DEDUCTIONS'])->toBe('3600.000')
        // imposable 903,200 × 12 = 10 838,400 − 1 083,840 − 3 600 = 6 154,560 → IRPP 1 154,560 × 15 % = 173,184
        ->and($b['trace']['ASSIETTE_IRPP'])->toBe('6154.560')
        ->and($b['trace']['IRPP_ANNUEL'])->toBe('173.184');
});

it('affiche toujours les lignes IRPP et CSS, même nulles', function () {
    // 400 DT brut : assiette annuelle sous 5 000 DT, IRPP et CSS nuls mais présents
    $id = salarie(['salaire_base' => '400']);
    $b = bulletin($id, 2026, 1);

    expect($b['l']['IRPP'])->toBe('0.000')->and($b['l']['CSS'])->toBe('0.000');
});

it('applique les taux et barèmes en vigueur sur le mois : janvier 2024 (paramétrage Kompta)', function () {
    // 2024 : CNSS 9,18 % (version 2009-2024), barème 2018-2024, CSS 0,5 % (depuis 2023)
    // brut 2 000 ; CNSS 183,600 ; imposable 1 816,400 → 21 796,800 − 2 000 − 500 = 19 296,800
    // IRPP (19 296,800 − 5 000) × 26 % = 3 717,168 → 309,764 / mois ; CSS 0,5 % × 19 296,800 = 96,484 → 8,040 / mois
    $id = salarie(['date_embauche' => '2020-01-01', 'chef_famille' => true, 'enfants_charge' => 2]);
    $b = bulletin($id, 2024, 1);

    expect($b['l']['CNSS'])->toBe('183.600')
        ->and($b['trace']['IRPP_ANNUEL'])->toBe('3717.168')
        ->and($b['l']['IRPP'])->toBe('309.764')
        ->and($b['l']['CSS'])->toBe('8.040');

    // 2022 : CSS à 1 % de l'assiette
    expect(bulletin($id, 2022, 1)['trace']['TAUX_CSS'])->toBe('1.000');
});
