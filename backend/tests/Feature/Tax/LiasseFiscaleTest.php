<?php

use App\Domains\Accounting\Models\Compte;
use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Tax\Models\LigneLiasse;

/**
 * Phase 9b — liasse fiscale : structure Kompta (F6001…), calcul sur les comptes, saisies,
 * contrôle de cohérence, validation et export. Cas chiffré identique au test des états financiers.
 */
beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    $this->admin = utilisateur(RoleCabinet::AdminCabinet, $this->cabinet);
    $this->actingAs($this->admin)->withHeaders(enTetesContexte($this->dossier));
    $c = tiersDe($this->dossier, 'client', 'C1', '411');
    $f = tiersDe($this->dossier, 'fournisseur', 'F1', '401');

    $d = $this->dossier;
    saisir($d, 'AN', '2026-01-01', [['532', '10000', '0'], ['101', '0', '10000']]);
    saisir($d, 'VTE', '2026-02-10', [['411', '11900', '0', $c], ['707', '0', '10000'], ['43667', '0', '1900']]);
    saisir($d, 'BQ1', '2026-03-05', [['532', '8000', '0'], ['411', '0', '8000', $c]]);
    saisir($d, 'ACH', '2026-03-12', [['607', '4000', '0'], ['401', '0', '4000', $f]]);
    saisir($d, 'BQ1', '2026-04-01', [['401', '2500', '0', $f], ['532', '0', '2500']]);
    saisir($d, 'OD', '2026-05-01', [['228', '3000', '0'], ['404', '0', '3000', tiersDe($d, 'fournisseur', 'F2', '404')]]);
    saisir($d, 'BQ1', '2026-05-20', [['532', '5000', '0'], ['162', '0', '5000']]);
    saisir($d, 'OD', '2026-12-31', [['681', '600', '0'], ['2828', '0', '600']]);
    saisir($d, 'BQ1', '2026-06-30', [['627', '45', '0'], ['532', '0', '45']]);
    saisir($d, 'CAI', '2026-07-01', [['541', '300', '0'], ['706', '0', '300']]);
    saisir($d, 'BQ1', '2026-07-02', [['541', '0', '200'], ['532', '200', '0']]);
});

function liasse(?string $formulaire = null): array
{
    return test()->getJson('/api/v1/liasse'.($formulaire ? "?formulaire={$formulaire}" : ''))->assertOk()->json('data');
}

function valeurLiasse(array $data, string $code, string $col = 'n'): ?string
{
    return collect($data['lignes'])->firstWhere('code', $code)[$col] ?? null;
}

it('installe la structure Kompta de la liasse (codes, types, formulaires)', function () {
    $data = liasse();
    $parFormulaire = collect($data['lignes'])->countBy('formulaire')->all();

    expect($parFormulaire)->toBe(['actif' => 204, 'passif' => 53, 'resultat' => 89, 'flux' => 27, 'fiscal' => 108])
        ->and(collect($data['lignes'])->firstWhere('code', 'F60010004'))->toMatchArray(['type' => 'COMPTE', 'parent_code' => 'F60010003', 'plages' => '211'])
        ->and(collect($data['lignes'])->firstWhere('code', 'F60012068')['formule'])->toBe('F60010068-F60011068')
        ->and(collect($data['lignes'])->firstWhere('code', 'F60050056')['calcul'])->toBe('total_positif')
        ->and($data['liasse']['statut'])->toBe('brouillon');
    // Idempotent : un second appel ne duplique pas les lignes
    liasse();
    expect(LigneLiasse::where('entreprise_id', $this->dossier->id)->count())->toBe(481);
});

it('LIVRABLE — calcule bilan, résultat, flux et résultat fiscal conformes au cas chiffré', function () {
    $d = liasse();

    expect(valeurLiasse($d, 'F60010017'))->toBe('3000.000')          // 228 brut
        ->and(valeurLiasse($d, 'F60011017'))->toBe('600.000')        // amortissement 2828
        ->and(valeurLiasse($d, 'F60012017'))->toBe('2400.000')       // net
        ->and(valeurLiasse($d, 'F60012045'))->toBe('3900.000')       // clients
        ->and(valeurLiasse($d, 'F60012065'))->toBe('20655.000')      // banque
        ->and(valeurLiasse($d, 'F60012066'))->toBe('100.000')        // caisse
        ->and(valeurLiasse($d, 'F60012068'))->toBe('27055.000')      // total des actifs
        ->and(valeurLiasse($d, 'F60020002'))->toBe('10000.000')
        ->and(valeurLiasse($d, 'F60020007'))->toBe('5655.000')
        ->and(valeurLiasse($d, 'F60020012'))->toBe('5000.000')       // emprunt 162
        ->and(valeurLiasse($d, 'F60020033'))->toBe('1500.000')
        ->and(valeurLiasse($d, 'F60020035'))->toBe('3000.000')       // fournisseur d'immobilisations 404
        ->and(valeurLiasse($d, 'F60020041'))->toBe('1900.000')       // TVA collectée
        ->and(valeurLiasse($d, 'F60020053'))->toBe('27055.000')
        ->and(valeurLiasse($d, 'F60030002'))->toBe('10300.000')
        ->and(valeurLiasse($d, 'F60030020'))->toBe('4645.000')
        ->and(valeurLiasse($d, 'F60030061'))->toBe('5655.000')
        ->and(valeurLiasse($d, 'F60030089'))->toBe('5655.000')
        ->and(valeurLiasse($d, 'F60040001'))->toBe('8755.000')       // 5 655 + 600 − 3 900 + 1 900 + 4 500
        ->and(valeurLiasse($d, 'F60040011'))->toBe('-3000.000')
        ->and(valeurLiasse($d, 'F60040017'))->toBe('5000.000')
        ->and(valeurLiasse($d, 'F60040025'))->toBe('10755.000')
        ->and(valeurLiasse($d, 'F60040026'))->toBe('10000.000')
        ->and(valeurLiasse($d, 'F60040027'))->toBe('20755.000')
        ->and(valeurLiasse($d, 'F60050002'))->toBe('5655.000')
        ->and(valeurLiasse($d, 'F60050101'))->toBe('5655.000')
        ->and(valeurLiasse($d, 'F60050102'))->toBe('0.000')
        ->and(valeurLiasse($d, 'F60010004', 'n1'))->toBeNull();      // pas d'exercice précédent

    $controle = $this->getJson('/api/v1/liasse/controle')->assertOk()->json('data');
    expect($controle['ok'])->toBeTrue()->and($controle['controles'])->toHaveCount(5);
});

it('reprend les saisies dans les formules et signale une valeur forcée incohérente', function () {
    // Cadeaux non déductibles réintégrés : 200
    $this->putJson('/api/v1/liasse/saisies/F60050009', ['valeur' => '200'])->assertOk()->assertJsonPath('data.lignes.8.n', '200.000');
    $d = liasse('fiscal');
    expect(valeurLiasse($d, 'F60050003'))->toBe('200.000')
        ->and(valeurLiasse($d, 'F60050045'))->toBe('200.000')
        ->and(valeurLiasse($d, 'F60050055'))->toBe('5855.000')
        ->and(valeurLiasse($d, 'F60050101'))->toBe('5855.000')
        ->and(collect($d['lignes'])->firstWhere('code', 'F60050009')['saisie'])->toBeTrue()
        ->and(collect($d['lignes'])->every(fn ($l) => $l['formulaire'] === 'fiscal'))->toBeTrue();

    // Valeur forcée sur une ligne calculée : le bilan n'est plus équilibré
    $this->putJson('/api/v1/liasse/saisies/F60010065', ['valeur' => '20000'])->assertOk();
    $c = $this->getJson('/api/v1/liasse/controle')->json('data');
    expect($c['ok'])->toBeFalse()->and($c['controles'][0]['ecart'])->toBe('-655.000');
    expect(valeurLiasse(liasse('actif'), 'F60010065', 'calcule'))->toBe('20655.000');

    // Effacer la saisie rétablit le calcul
    $this->putJson('/api/v1/liasse/saisies/F60010065', ['valeur' => null])->assertOk();
    expect($this->getJson('/api/v1/liasse/controle')->json('data.ok'))->toBeTrue();
});

it('signale les comptes non repris et accepte un paramétrage corrigé', function () {
    Compte::withoutGlobalScopes()->create([
        'cabinet_id' => $this->cabinet->id, 'entreprise_id' => $this->dossier->id, 'numero' => '190', 'libelle' => 'Compte d’attente', 'classe' => 1, 'type' => 'general',
    ]);
    saisir($this->dossier, 'OD', '2026-08-01', [['190', '50', '0'], ['532', '0', '50']]);
    $c = $this->getJson('/api/v1/liasse/controle')->json('data.controles');
    expect(end($c)['ok'])->toBeFalse()->and(end($c)['libelle'])->toContain('190');

    $ligne = LigneLiasse::where('entreprise_id', $this->dossier->id)->where('code', 'F60010067')->first();
    $this->putJson("/api/v1/liasse/lignes/{$ligne->id}", ['calcul' => 'solde', 'sens' => 'debit', 'plages' => '19'])->assertOk();
    $c = $this->getJson('/api/v1/liasse/controle')->json('data.controles');
    expect(end($c)['ok'])->toBeTrue()->and($c[0]['ok'])->toBeTrue()
        ->and($c[2]['ok'])->toBeFalse()->and($c[2]['ecart'])->toBe('50.000');   // 190 absent des variations du tableau de flux

    // Formule ou plage invalide refusée
    $this->putJson("/api/v1/liasse/lignes/{$ligne->id}", ['calcul' => 'total', 'sens' => 'debit', 'formule' => 'F60010001+XYZ'])->assertJsonValidationErrors('formule');
    $this->putJson("/api/v1/liasse/lignes/{$ligne->id}", ['calcul' => 'solde', 'sens' => 'debit', 'plages' => '4A'])->assertJsonValidationErrors('plages');
});

it('fige la liasse validée et l’exporte', function () {
    $this->postJson('/api/v1/liasse/valider')->assertOk()->assertJsonPath('data.liasse.statut', 'validee');
    $this->putJson('/api/v1/liasse/saisies/F60050009', ['valeur' => '1'])->assertJsonValidationErrors('liasse');
    $this->postJson('/api/v1/liasse/rouvrir')->assertOk()->assertJsonPath('data.liasse.statut', 'brouillon');

    $this->get('/api/v1/liasse/export?formulaire=actif&format=xlsx')->assertOk()->assertDownload();
    $this->get('/api/v1/liasse/export?formulaire=fiscal&format=pdf')->assertOk();
});
