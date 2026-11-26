<?php

use App\Domains\Accounting\Actions\ValiderEcritures;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\ModeleEtat;
use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\Exercice;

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
    saisir($d, 'BQ1', '2026-05-20', [['532', '5000', '0'], ['162', '0', '5000']]);              // emprunt
    saisir($d, 'OD', '2026-12-31', [['681', '600', '0'], ['2828', '0', '600']]);              // dotation
    saisir($d, 'BQ1', '2026-06-30', [['627', '45', '0'], ['532', '0', '45']]);                // frais bancaires
    saisir($d, 'CAI', '2026-07-01', [['541', '300', '0'], ['706', '0', '300']]);               // vente au comptant
    saisir($d, 'BQ1', '2026-07-02', [['541', '0', '200'], ['532', '200', '0']]);               // versement caisse → banque
});

function ligneEtat(array $etat, string $code, string $col = 'n'): ?string
{
    return collect($etat['lignes'])->firstWhere('code', $code)[$col] ?? null;
}

it('produit un bilan équilibré dont le résultat égale celui de l’état de résultat', function () {
    $bilan = $this->getJson('/api/v1/etats-financiers/bilan')->assertOk()->json('data');
    $resultat = $this->getJson('/api/v1/etats-financiers/resultat')->json('data');

    // Produits 10 000 + 300 ; charges 4 000 + 600 + 45 → résultat 5 655
    expect($bilan['controle']['equilibre'])->toBeTrue()
        ->and(ligneEtat($bilan['passif'], 'CP5'))->toBe('5655.000')
        ->and(ligneEtat($resultat, 'RN'))->toBe('5655.000')
        ->and(ligneEtat($resultat, 'R1'))->toBe('10300.000')
        ->and(ligneEtat($resultat, 'RE'))->toBe('5655.000')   // 627 (frais bancaires) = autres charges d'exploitation
        ->and(ligneEtat($bilan['actif'], 'AC2'))->toBe('2400.000')   // 3 000 brut − 600 amortissement
        ->and(ligneEtat($bilan['actif'], 'AC5'))->toBe('3900.000')
        ->and(ligneEtat($bilan['actif'], 'AC8'))->toBe('20755.000')  // banque 20 655 + caisse 100
        ->and(ligneEtat($bilan['passif'], 'P1'))->toBe('5000.000');
});

it('concilie les flux de trésorerie, méthodes directe et indirecte', function () {
    $indirect = $this->getJson('/api/v1/etats-financiers/flux?modele=autorise')->assertOk()->json('data');
    $direct = $this->getJson('/api/v1/etats-financiers/flux?modele=reference')->json('data');

    expect($indirect['controle']['ecart'])->toBe('0.000')
        ->and($direct['controle']['ecart'])->toBe('0.000')
        ->and($indirect['controle']['variation'])->toBe('10755.000')
        ->and($direct['controle']['variation'])->toBe('10755.000')
        ->and(ligneEtat($indirect, 'FD'))->toBe('10000.000')
        ->and(ligneEtat($indirect, 'FC'))->toBe('20755.000')
        ->and(ligneEtat($direct, 'G1'))->toBe('8300.000')       // 8 000 clients + 300 comptant
        ->and(ligneEtat($direct, 'G7'))->toBe('5000.000');      // emprunt
});

it('clôture l’exercice et reprend les soldes en à-nouveaux dans N+1', function () {
    $this->getJson('/api/v1/cloture')->assertJsonPath('data.controles.brouillards', 11)->assertJsonPath('data.controles.peut_cloturer', false);
    $this->postJson('/api/v1/cloture')->assertJsonValidationErrors('exercice');

    app(ValiderEcritures::class)->executer($this->dossier->id, Ecriture::pluck('id')->all(), $this->admin->id);
    $r = $this->postJson('/api/v1/cloture')->assertOk()->json('data');
    expect($r['exercice_suivant'])->toBe('2027')->and($r['resultat'])->toBe('5655.000');

    // Plus de saisie possible dans 2026
    $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2026-12-31', [['640', '1', '0'], ['425', '0', '1']]))->assertJsonValidationErrors('date');

    // Dans 2027 : bilan d'ouverture = bilan de clôture 2026, résultat porté au 128
    $x2027 = Exercice::where('code', '2027')->first();
    $this->withHeaders(['X-Exercice-Id' => $x2027->id]);
    $bilan = $this->getJson('/api/v1/etats-financiers/bilan')->json('data');

    expect($bilan['controle']['equilibre'])->toBeTrue()
        ->and(ligneEtat($bilan['actif'], 'ACT'))->toBe(ligneEtat($bilan['actif'], 'ACT', 'n1'))
        ->and(ligneEtat($bilan['passif'], 'CP4'))->toBe('5655.000')       // 128 dans les résultats reportés
        ->and(ligneEtat($bilan['passif'], 'CP5'))->toBe('0.000')
        ->and(ligneEtat($bilan['passif'], 'CP5', 'n1'))->toBe('5655.000');

    // Le détail par tiers des comptes collectifs est conservé (le lettrage peut se poursuivre)
    $an = Ecriture::where('exercice_id', $x2027->id)->where('source', 'a_nouveaux')->with('lignes')->first();
    expect($an->statut->value)->toBe('validee')
        ->and($an->lignes->where('compte_id', compteId($this->dossier, '411'))->first()->tiers_id)->not->toBeNull();
});

it('rouvre un exercice clôturé et supprime les à-nouveaux générés', function () {
    app(ValiderEcritures::class)->executer($this->dossier->id, Ecriture::pluck('id')->all(), $this->admin->id);
    $this->postJson('/api/v1/cloture')->assertOk();

    $this->postJson('/api/v1/cloture/rouvrir')->assertOk();
    expect(Ecriture::where('source', 'a_nouveaux')->whereHas('exercice', fn ($q) => $q->where('code', '2027'))->count())->toBe(0);

    // Nouvelle clôture possible
    $this->postJson('/api/v1/cloture')->assertOk();
});

it('verrouille une période, puis seul l’admin la rouvre', function () {
    $periode = Exercice::where('code', '2026')->first()->periodes()->where('numero', 8)->first();
    $collab = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);
    $collab->entreprisesAffectees()->attach($this->dossier);

    $this->actingAs($collab)->patchJson("/api/v1/periodes/{$periode->id}", ['statut' => 'verrouillee'])->assertOk();
    $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2026-08-10', [['640', '1', '0'], ['425', '0', '1']]))->assertJsonValidationErrors('date');
    $this->patchJson("/api/v1/periodes/{$periode->id}", ['statut' => 'ouverte'])->assertForbidden();

    $this->actingAs($this->admin)->patchJson("/api/v1/periodes/{$periode->id}", ['statut' => 'ouverte'])->assertOk();
});

it('exporte les états en PDF (SCE) et le classeur RNE', function (string $url, string $type) {
    $this->get("/api/v1/etats-financiers/{$url}")->assertOk()->assertHeader('content-type', $type);
})->with([
    ['bilan?format=pdf', 'application/pdf'],
    ['resultat?format=xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
    ['liasse', 'application/pdf'],
    ['rne', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
]);

it('valide les modèles modifiés et sait les réinitialiser', function () {
    $modele = ModeleEtat::where('code', 'RESULTAT')->first();
    $base = ['libelle' => 'X', 'rubriques' => [
        ['code' => 'A', 'libelle' => 'A', 'niveau' => 1, 'type' => 'mouvement', 'sens' => 'credit', 'plages' => '70'],
        ['code' => 'T', 'libelle' => 'T', 'niveau' => 0, 'type' => 'total', 'sens' => 'credit', 'formule' => 'A+B'],
    ]];

    $this->putJson("/api/v1/modeles-etats/{$modele->id}", $base)->assertJsonValidationErrors('rubriques.1.formule');
    $base['rubriques'][0]['plages'] = '70-71';
    $base['rubriques'][1]['formule'] = 'A';
    $this->putJson("/api/v1/modeles-etats/{$modele->id}", $base)->assertJsonValidationErrors('rubriques.0.plages');

    $base['rubriques'][0]['plages'] = '70:71';
    $this->putJson("/api/v1/modeles-etats/{$modele->id}", $base)->assertOk()->assertJsonCount(2, 'data.rubriques');

    $this->postJson("/api/v1/modeles-etats/{$modele->id}/reinitialiser")->assertOk();
    expect($modele->rubriques()->count())->toBeGreaterThan(15);
});
