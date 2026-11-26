<?php

use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\Tiers;
use App\Domains\Control\Models\JournalErreur;
use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Integration\Models\PieceExterne;
use App\Support\Montant;
use Illuminate\Http\UploadedFile;

/**
 * Phase 11b — génération d'écritures à partir de pièces externes (modèles d'intégration Kompta),
 * réception par fichier et par API à clé, détection, tiers externes ; constitution d'entreprise.
 */
beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    $this->admin = utilisateur(RoleCabinet::AdminCabinet, $this->cabinet);
    $this->actingAs($this->admin)->withHeaders(enTetesContexte($this->dossier));
    $this->fournisseur = Tiers::withoutGlobalScopes()->findOrFail(tiersDe($this->dossier, 'fournisseur', 'F1', '401'));
    $this->fournisseur->update(['matricule_fiscal' => '1234567ABM000']);
});

/** Pièce au format de l'API. */
function piece(string $categorie, string $numero, string $date, string $tiersId, array $montants, array $extra = []): array
{
    return array_merge([
        'categorie' => $categorie, 'numero' => $numero, 'date' => $date,
        'tiers' => ['identifiant' => $tiersId, 'raison_sociale' => "Société {$tiersId}"], 'montants' => $montants,
    ], $extra);
}

function lignesEcriture(int $id): array
{
    return Ecriture::withoutGlobalScopes()->with('lignes.compte', 'lignes.tiers')->findOrFail($id)->lignes
        ->map(fn ($l) => [$l->compte->numero, Montant($l->debit), Montant($l->credit), $l->tiers?->code])->all();
}

function Montant(mixed $v): string
{
    return Montant::texte(Montant::de((string) $v));
}

function cleApi(): string
{
    return test()->postJson('/api/v1/integration/cles', ['nom' => 'Logiciel de facturation'])->assertCreated()->json('data.jeton');
}

it('installe les modèles d’intégration Kompta du dossier', function () {
    $modeles = collect($this->getJson('/api/v1/integration/modeles')->assertOk()->json('data'));

    $achat = $modeles->firstWhere('code', 'ACHAT_MARCHANDISE');
    expect($modeles)->toHaveCount(31)
        ->and($achat['par_defaut'])->toBeTrue()
        ->and($achat['journal']['code'])->toBe('ACH')
        ->and($achat['lignes'])->toHaveCount(17)
        ->and(collect($achat['lignes'])->firstWhere('type_montant', 'ht_19')['compte']['numero'])->toBe('607')
        ->and(collect($achat['lignes'])->firstWhere('type_montant', 'ttc')['compte_id'])->toBeNull()
        ->and($modeles->where('par_defaut', true)->pluck('code')->sort()->values()->all())
        ->toBe(['ACHAT_MARCHANDISE', 'AVOIR_ACHAT', 'AVOIR_VENTE', 'DECAISSEMENT_BANQUE', 'ENCAISSEMENT_BANQUE', 'RS_ACHAT', 'RS_VENTE', 'VENTE_MARCHANDISES']);
    // Idempotent
    $this->getJson('/api/v1/integration/modeles')->assertJsonCount(31, 'data');
});

it('LIVRABLE — reçoit des pièces par l’API et génère leurs écritures', function () {
    $jeton = cleApi();
    $r = $this->withHeaders(['Authorization' => "Bearer {$jeton}"])->postJson('/api/v1/integration/api/pieces', ['pieces' => [
        piece('facture_fournisseur', 'FA-001', '2026-03-15', 'FRN-ALPHA', ['ht_19' => '1000', 'tva_19' => '190', 'timbre' => '1', 'ttc' => '1191'],
            ['tiers' => ['identifiant' => 'FRN-ALPHA', 'raison_sociale' => 'Alpha', 'matricule_fiscal' => '1234567/A/B/M/000']]),
        piece('facture_client', 'FV-001', '2026-03-16', 'CLI9', ['ht_19' => '500', 'tva_19' => '95', 'ttc' => '595']),
        piece('paiement_fournisseur', 'REG-001', '2026-03-20', 'FRN-ALPHA', ['ttc' => '1191']),
        piece('facture_fournisseur', 'FA-001', '2026-03-15', 'FRN-ALPHA', ['ttc' => '1191']),          // doublon
        piece('facture_client', 'FV-002', '31/02/2026', 'CLI9', ['ttc' => '10']),                          // date invalide
    ]])->assertCreated()->json('data');

    expect($r['creees'])->toBe(3)
        ->and($r['doublons'])->toBe([['ligne' => 4, 'numero' => 'FA-001']])
        ->and($r['erreurs'][0])->toMatchArray(['ligne' => 5, 'numero' => 'FV-002'])
        ->and($r['erreurs'][0]['message'])->toContain('Date invalide');

    // Le fournisseur est rapproché par son matricule fiscal ; le client sera créé
    $tiers = collect($this->getJson('/api/v1/integration/tiers')->json('data'))->keyBy('identifiant');
    expect($tiers['FRN-ALPHA']['tiers']['id'])->toBe($this->fournisseur->id)->and($tiers['CLI9']['tiers'])->toBeNull();

    $g = $this->postJson('/api/v1/integration/pieces/generer')->assertOk()->json('data');
    expect($g)->toBe(['integrees' => 3, 'erreurs' => []]);

    $pieces = PieceExterne::withoutGlobalScopes()->orderBy('id')->get();
    expect($pieces->pluck('statut')->unique()->all())->toBe(['integree'])
        ->and(lignesEcriture($pieces[0]->ecriture_id))->toBe([
            ['607', '1000.000', '0.000', null], ['43662', '190.000', '0.000', null], ['662', '1.000', '0.000', null], ['401', '0.000', '1191.000', 'F1'],
        ])
        ->and(lignesEcriture($pieces[1]->ecriture_id))->toBe([
            ['707', '0.000', '500.000', null], ['43667', '0.000', '95.000', null], ['411', '595.000', '0.000', 'CLI9'],
        ])
        ->and(lignesEcriture($pieces[2]->ecriture_id))->toBe([['401', '1191.000', '0.000', 'F1'], ['532', '0.000', '1191.000', null]]);

    $e = Ecriture::withoutGlobalScopes()->with('journal')->findOrFail($pieces[0]->ecriture_id);
    expect($e->source->value)->toBe('integration')->and($e->statut->value)->toBe('brouillard')->and($e->journal->code)->toBe('ACH')
        ->and($e->reference)->toBe('FA-001')->and($e->libelle)->toBe('Achat Marchandises FA-001 Société FRN-ALPHA');
    expect(Ecriture::withoutGlobalScopes()->with('journal')->findOrFail($pieces[2]->ecriture_id)->journal->code)->toBe('BQ1');

    // Totaux de la vérification
    $this->getJson('/api/v1/integration/pieces?categorie=facture_fournisseur')->assertJsonPath('meta.totaux.integree.ttc', '1191.000');
});

it('absorbe un écart d’arrondi et refuse des montants incohérents', function () {
    $this->withHeaders(['Authorization' => 'Bearer '.cleApi()])->postJson('/api/v1/integration/api/pieces', ['pieces' => [
        piece('facture_fournisseur', 'FA-ARR', '2026-04-01', 'FRN-ALPHA', ['ht_19' => '100.001', 'tva_19' => '19', 'ttc' => '119']),
        piece('facture_fournisseur', 'FA-KO', '2026-04-02', 'FRN-ALPHA', ['ht_19' => '100', 'tva_19' => '19', 'ttc' => '150']),
    ]])->assertCreated();

    $g = $this->postJson('/api/v1/integration/pieces/generer')->json('data');
    expect($g['integrees'])->toBe(1)->and($g['erreurs'][0]['numero'])->toBe('FA-KO')->and($g['erreurs'][0]['message'])->toContain('Montants incohérents');

    $arrondi = PieceExterne::withoutGlobalScopes()->where('numero', 'FA-ARR')->firstOrFail();
    expect(collect(lignesEcriture($arrondi->ecriture_id))->firstWhere(0, '731'))->toBe(['731', '0.000', '0.001', null]);
    expect(JournalErreur::withoutGlobalScopes()->where('origine', 'integration')->value('message'))->toStartWith('Pièce FA-KO : Montants incohérents');

    // Une pièce en erreur peut être ignorée
    $ko = PieceExterne::withoutGlobalScopes()->where('numero', 'FA-KO')->value('id');
    $this->postJson('/api/v1/integration/pieces/ignorer', ['ids' => [$ko], 'ignorer' => true])->assertJsonPath('data.modifiees', 1);
});

it('importe un fichier CSV et détecte les pièces déjà comptabilisées', function () {
    saisir($this->dossier, 'ACH', '2026-05-02', [['607', '10', '0'], ['401', '0', '10', $this->fournisseur->id]]);   // référence « DOC-2026-05-02 »
    $csv = "categorie;numero;date;tiers_identifiant;tiers_raison_sociale;ht_19;tva_19;ttc\n"
        ."facture_fournisseur;DOC-2026-05-02;02/05/2026;FRN-B;Bêta;100;19;119\n"
        ."facture_fournisseur;FB-2;03/05/2026;FRN-B;Bêta;100;19;120\n";
    $r = $this->post('/api/v1/integration/pieces/importer', ['fichier' => UploadedFile::fake()->createWithContent('pieces.csv', $csv)], ['Accept' => 'application/json'])
        ->assertOk()->json('data');
    expect($r['creees'])->toBe(2)->and($r['erreurs'])->toBe([]);

    $this->postJson('/api/v1/integration/pieces/detecter')->assertJsonPath('data.anomalies', 2);
    $pieces = collect($this->getJson('/api/v1/integration/pieces')->json('data'))->keyBy('numero');
    expect($pieces['DOC-2026-05-02']['detection'])->toContain('Déjà comptabilisée')
        ->and($pieces['FB-2']['detection'])->toContain('Total TTC différent');

    $this->get('/api/v1/integration/pieces/gabarit')->assertOk()->assertDownload('gabarit-pieces-externes.csv');
});

it('protège l’API par une clé du dossier, révocable', function () {
    $this->postJson('/api/v1/integration/api/pieces', ['pieces' => [piece('facture_client', 'X', '2026-01-01', 'C', ['ttc' => '1'])]])
        ->assertUnauthorized();
    $jeton = cleApi();
    $cle = $this->getJson('/api/v1/integration/cles')->json('data.0');
    expect($cle)->not->toHaveKey('empreinte')->and($cle['prefixe'])->toBe(substr($jeton, 0, 10));

    $this->deleteJson("/api/v1/integration/cles/{$cle['id']}")->assertNoContent();
    $this->withHeaders(['Authorization' => "Bearer {$jeton}"])->postJson('/api/v1/integration/api/pieces', ['pieces' => [piece('facture_client', 'X', '2026-01-01', 'C', ['ttc' => '1'])]])
        ->assertUnauthorized();

    // Seuls les gestionnaires du cabinet créent des clés
    $collab = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);
    $collab->entreprisesAffectees()->attach($this->dossier);
    $this->actingAs($collab)->postJson('/api/v1/integration/cles', ['nom' => 'x'])->assertForbidden();
});

it('constitue une entreprise : dossier et écriture de constitution', function () {
    $r = $this->postJson('/api/v1/constitution', [
        'code' => 'NEW1', 'raison_sociale' => 'Nouvelle SARL', 'regime_fiscal' => 'reel', 'assujetti_tva' => true,
        'date_creation' => '2026-02-01', 'capital' => '10000', 'capital_libere' => '2500', 'frais_constitution' => '300',
        'exercice' => ['code' => '2026', 'date_debut' => '2026-01-01', 'date_fin' => '2026-12-31'],
    ])->assertCreated()->json('data');

    $dossier = Entreprise::withoutGlobalScopes()->findOrFail($r['id']);
    $e = Ecriture::withoutGlobalScopes()->where('entreprise_id', $dossier->id)->firstOrFail();
    expect($e->reference)->toBe('CONSTITUTION')->and($e->date->toDateString())->toBe('2026-02-01')
        ->and(lignesEcriture($e->id))->toBe([
            ['101', '0.000', '10000.000', null], ['532', '2500.000', '0.000', null], ['455', '7500.000', '0.000', null],
            ['622', '300.000', '0.000', null], ['532', '0.000', '300.000', null],
        ]);

    $this->postJson('/api/v1/constitution', [
        'code' => 'NEW2', 'raison_sociale' => 'X', 'regime_fiscal' => 'reel', 'date_creation' => '2026-02-01', 'capital' => '1000', 'capital_libere' => '2000',
        'exercice' => ['code' => '2026', 'date_debut' => '2026-01-01', 'date_fin' => '2026-12-31'],
    ])->assertJsonValidationErrors('capital_libere');
    expect(Entreprise::withoutGlobalScopes()->where('code', 'NEW2')->exists())->toBeFalse();

    $collab = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);
    $this->actingAs($collab)->postJson('/api/v1/constitution', [])->assertForbidden();
});
