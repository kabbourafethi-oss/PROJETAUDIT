<?php

use App\Domains\Accounting\Actions\ValiderEcritures;
use App\Domains\Core\Enums\RoleCabinet;

beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    $this->user = utilisateur(RoleCabinet::AdminCabinet, $this->cabinet);
    $this->actingAs($this->user)->withHeaders(enTetesContexte($this->dossier));
    $c = tiersDe($this->dossier, 'client', 'C1', '411');
    $c2 = tiersDe($this->dossier, 'client', 'C2', '411');

    // Janvier : à-nouveaux + vente ; mars : encaissement ; avril : vente au brouillard
    $an = saisir($this->dossier, 'AN', '2026-01-01', [['532', '5000', '0'], ['101', '0', '5000']]);
    $v1 = saisir($this->dossier, 'VTE', '2026-01-15', [['411', '1190', '0', $c], ['707', '0', '1000'], ['43667', '0', '190']]);
    $r1 = saisir($this->dossier, 'BQ1', '2026-03-05', [['532', '1190', '0'], ['411', '0', '1190', $c]]);
    saisir($this->dossier, 'VTE', '2026-04-20', [['411', '238', '0', $c2], ['707', '0', '200'], ['43667', '0', '38']]);
    app(ValiderEcritures::class)->executer($this->dossier->id, [$an->id, $v1->id, $r1->id], $this->user->id);
});

function ligneBalance(array $lignes, string $numero): array
{
    return collect($lignes)->firstWhere('numero', $numero) ?? [];
}

it('calcule une balance équilibrée avec soldes', function () {
    $b = $this->getJson('/api/v1/etats/balance')->assertOk()->json('data');

    expect($b['equilibree'])->toBeTrue()
        ->and($b['totaux']['mvt_d'])->toBe('7618.000')
        ->and($b['totaux']['mvt_c'])->toBe('7618.000')
        ->and(ligneBalance($b['lignes'], '532'))->toMatchArray(['solde_d' => '6190.000', 'solde_c' => '0.000'])
        ->and(ligneBalance($b['lignes'], '411'))->toMatchArray(['mvt_d' => '1428.000', 'mvt_c' => '1190.000', 'solde_d' => '238.000'])
        ->and(ligneBalance($b['lignes'], '707'))->toMatchArray(['solde_c' => '1200.000']);
});

it('sépare ouverture et mouvements selon la période', function () {
    $b = $this->getJson('/api/v1/etats/balance?du=2026-02-01&au=2026-12-31')->json('data');

    expect(ligneBalance($b['lignes'], '532'))->toMatchArray(['ouv_d' => '5000.000', 'mvt_d' => '1190.000', 'solde_d' => '6190.000'])
        ->and(ligneBalance($b['lignes'], '707'))->toMatchArray(['ouv_c' => '1000.000', 'mvt_c' => '200.000'])
        ->and($b['equilibree'])->toBeTrue();
});

it('exclut le brouillard sur demande et filtre par plage de comptes', function () {
    $b = $this->getJson('/api/v1/etats/balance?inclure_brouillard=0&compte_de=4&compte_a=4')->json('data');

    expect(collect($b['lignes'])->pluck('numero')->all())->toBe(['411', '43667'])
        ->and(ligneBalance($b['lignes'], '411')['solde_d'])->toBe('0.000');
});

it('produit une balance auxiliaire par tiers', function () {
    $b = $this->getJson('/api/v1/etats/balance?type=auxiliaire')->json('data');

    expect(collect($b['lignes'])->pluck('numero')->all())->toBe(['C1', 'C2'])
        ->and(ligneBalance($b['lignes'], 'C2')['solde_d'])->toBe('238.000');
});

it('édite le grand livre avec report et solde progressif', function () {
    $gl = collect($this->getJson('/api/v1/etats/grand-livre?du=2026-02-01&compte_de=532&compte_a=532')->json('data'));
    $banque = $gl->firstWhere('numero', '532');

    expect($banque['report'])->toBe('5000.000')
        ->and($banque['lignes'])->toHaveCount(1)
        ->and($banque['lignes'][0]['solde'])->toBe('6190.000')
        ->and($banque['solde'])->toBe('6190.000');
});

it("interroge un compte et renvoie l'écriture de chaque mouvement", function () {
    $r = $this->getJson('/api/v1/etats/interrogation?compte_id='.compteId($this->dossier, '411'))->assertOk()->json('data');

    expect($r['lignes'])->toHaveCount(3)
        ->and($r['lignes'][2]['solde'])->toBe('238.000')
        ->and($r['lignes'][0]['ecriture_id'])->toBeInt();
});

it('centralise les journaux par mois', function () {
    $j = $this->getJson('/api/v1/etats/journaux')->json('data');
    $vte = collect($j['lignes'])->where('journal', 'VTE')->values();

    expect($vte)->toHaveCount(2)
        ->and($vte[0])->toMatchArray(['mois' => '2026-01', 'debit' => '1190.000', 'pieces' => 1])
        ->and($j['totaux']['debit'])->toBe($j['totaux']['credit']);
});

it('exporte les états en Excel et en PDF', function (string $url, string $format, string $type) {
    $reponse = $this->get("/api/v1/etats/{$url}&format={$format}");

    $reponse->assertOk();
    expect($reponse->headers->get('content-type'))->toContain($type)
        ->and($reponse->headers->get('content-disposition'))->toContain('attachment');
})->with([
    ['balance?colonnes=8', 'xlsx', 'spreadsheetml'],
    ['balance?colonnes=4', 'pdf', 'pdf'],
    ['grand-livre?type=general', 'pdf', 'pdf'],
    ['journaux?x=1', 'xlsx', 'spreadsheetml'],
]);

it('recherche un montant au débit comme au crédit', function () {
    $r = $this->getJson('/api/v1/ecritures/recherche?montant=1190')->assertOk()->json();

    expect($r['meta']['total'])->toBe(3)
        ->and(collect($r['data'])->pluck('compte')->sort()->values()->all())->toBe(['411', '411', '532']);
});
