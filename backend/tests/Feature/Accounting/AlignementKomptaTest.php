<?php

use App\Domains\Accounting\Actions\EnregistrerEcriture;
use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Accounting\Models\OperationTresorerie;
use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\Exercice;

/**
 * Phase 7 bis — alignement sur Kompta : trésorerie par ligne, options des journaux,
 * reclassement de compte, solde de compte, modèle depuis une pièce.
 */
beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    $this->user = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);
    $this->user->entreprisesAffectees()->attach($this->dossier);
    $this->actingAs($this->user)->withHeaders(enTetesContexte($this->dossier));
    $this->client = tiersDe($this->dossier, 'client', 'C1', '411');
});

function operationId($dossier, string $code): int
{
    return (int) OperationTresorerie::withoutGlobalScopes()->where('entreprise_id', $dossier->id)->where('code', $code)->value('id');
}

function majJournal($dossier, string $code, array $champs): void
{
    Journal::withoutGlobalScopes()->where('entreprise_id', $dossier->id)->where('code', $code)->update($champs);
}

function ligneFlux(array $etat, string $code): ?string
{
    return collect($etat['lignes'])->firstWhere('code', $code)['n'] ?? null;
}

// ─── Opérations de trésorerie ──────────────────────────────────────────────

it('copie les opérations de trésorerie par défaut dans le dossier', function () {
    $this->getJson('/api/v1/operations-tresorerie?per_page=100')
        ->assertOk()
        ->assertJsonCount(13, 'data')
        ->assertJsonPath('data.0.code', 'ENC_CLI')
        ->assertJsonPath('data.0.rubrique', 'G1');
});

it("refuse une opération d'un autre dossier sur une ligne", function () {
    $autre = dossierComplet($this->cabinet, 'D999');
    $donnees = ecritureDonnees($this->dossier, 'BQ1', '2026-03-10', [['532', '100', '0'], ['411', '0', '100', $this->client]]);
    $donnees['lignes'][0]['operation_tresorerie_id'] = operationId($autre, 'ENC_CLI');

    $this->postJson('/api/v1/ecritures', $donnees)->assertJsonValidationErrors('lignes.0.operation_tresorerie_id');
});

it('interdit de supprimer une opération utilisée par une écriture', function () {
    $donnees = ecritureDonnees($this->dossier, 'BQ1', '2026-03-10', [['532', '100', '0'], ['411', '0', '100', $this->client]]);
    $donnees['lignes'][0]['operation_tresorerie_id'] = operationId($this->dossier, 'ENC_CLI');
    $this->postJson('/api/v1/ecritures', $donnees)->assertCreated()
        ->assertJsonPath('data.lignes.0.operation_tresorerie_id', operationId($this->dossier, 'ENC_CLI'));

    $this->deleteJson('/api/v1/operations-tresorerie/'.operationId($this->dossier, 'ENC_CLI'))->assertStatus(422);
    $this->deleteJson('/api/v1/operations-tresorerie/'.operationId($this->dossier, 'FIN_DIV'))->assertNoContent();
});

it("classe les flux d'une écriture affectée dans la rubrique de l'opération, flux toujours conciliés", function () {
    // Encaissement client non affecté : classé par contrepartie (41 → G1)
    saisir($this->dossier, 'BQ1', '2026-03-10', [['532', '1000', '0'], ['411', '0', '1000', $this->client]]);

    // Apport en compte courant (455) affecté à « Emprunts encaissés » : par compte il irait en G5
    $donnees = ecritureDonnees($this->dossier, 'BQ1', '2026-03-12', [['532', '5000', '0'], ['455', '0', '5000']]);
    $donnees['lignes'][0]['operation_tresorerie_id'] = operationId($this->dossier, 'FIN_EMP');
    $this->postJson('/api/v1/ecritures', $donnees)->assertCreated();

    // Virement interne affecté des deux côtés : aucun flux
    $virement = ecritureDonnees($this->dossier, 'OD', '2026-03-15', [['541', '300', '0'], ['532', '0', '300']]);
    $virement['lignes'][0]['operation_tresorerie_id'] = operationId($this->dossier, 'VIR_INT');
    $virement['lignes'][1]['operation_tresorerie_id'] = operationId($this->dossier, 'VIR_INT');
    $this->postJson('/api/v1/ecritures', $virement)->assertCreated();

    $etat = $this->getJson('/api/v1/etats-financiers/flux?modele=reference')->assertOk()->json('data');

    expect(ligneFlux($etat, 'G1'))->toBe('1000.000')
        ->and(ligneFlux($etat, 'G5'))->toBe('0.000')
        ->and(ligneFlux($etat, 'G7'))->toBe('5000.000')
        ->and($etat['controle']['ecart'])->toBe('0.000');
});

// ─── Options des journaux ──────────────────────────────────────────────────

it('refuse un n° de document en double si le journal le contrôle', function () {
    $donnees = ecritureDonnees($this->dossier, 'ACH', '2026-03-10', [['607', '10', '0'], ['401', '0', '10', tiersDe($this->dossier, 'fournisseur', 'F1', '401')]]);
    $donnees['reference'] = 'FA-2026-01';

    // Sans contrôle : accepté deux fois
    $this->postJson('/api/v1/ecritures', $donnees)->assertCreated();
    majJournal($this->dossier, 'ACH', ['controle_doublon' => true]);
    $this->postJson('/api/v1/ecritures', $donnees)->assertJsonValidationErrors('reference');

    $donnees['reference'] = 'FA-2026-02';
    $this->postJson('/api/v1/ecritures', $donnees)->assertCreated();
});

it('exige le n° de document en saisie', function () {
    $donnees = ecritureDonnees($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]);
    unset($donnees['reference']);

    $this->postJson('/api/v1/ecritures', $donnees)->assertJsonValidationErrors('reference');
});

it('attribue un n° de document aux écritures générées, qui restent modifiables en saisie', function () {
    $exercice = Exercice::withoutGlobalScopes()->where('entreprise_id', $this->dossier->id)->first();
    $donnees = ecritureDonnees($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]);
    unset($donnees['reference']);

    $e = app(EnregistrerEcriture::class)->executer($exercice, $donnees, null, SourceEcriture::Immobilisation);
    // Format Kompta « mois-mvt » : 1re pièce de mars du journal → « 3-1 »
    expect($e->reference)->toBe('3-'.$e->numero_piece);

    // Réouverte puis enregistrée telle quelle depuis la saisie : acceptée
    $this->putJson("/api/v1/ecritures/{$e->id}", ['reference' => $e->reference] + $donnees)->assertOk();

    $m = app(EnregistrerEcriture::class)->executer($exercice, array_merge(ecritureDonnees($this->dossier, 'OD', '2026-04-02', [['640', '10', '0'], ['425', '0', '10']]), ['reference' => null]), null, SourceEcriture::Immobilisation);
    expect($m->reference)->toBe('4-1');

    // Numérotation annuelle : le mois de la pièce précède le n° dans l'exercice
    majJournal($this->dossier, 'ACH', ['numerotation' => 'annuelle']);
    $a = app(EnregistrerEcriture::class)->executer($exercice, array_merge(ecritureDonnees($this->dossier, 'ACH', '2026-05-02', [['607', '10', '0'], ['425', '0', '10']]), ['reference' => null]), null, SourceEcriture::Immobilisation);
    expect($a->reference)->toBe('5-1');
});

it('numérote par mois les journaux en numérotation mensuelle', function () {
    majJournal($this->dossier, 'OD', ['numerotation' => 'mensuelle']);
    $od = fn (string $date) => $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', $date, [['640', '10', '0'], ['425', '0', '10']]));

    $od('2026-03-10')->assertJsonPath('data.numero_piece', 1)->assertJsonPath('data.mois_numerotation', 3);
    $od('2026-03-20')->assertJsonPath('data.numero_piece', 2);
    $id = $od('2026-04-02')->assertJsonPath('data.numero_piece', 1)->assertJsonPath('data.mois_numerotation', 4)->json('data.id');

    // Changement de mois d'une pièce : renumérotée dans son nouveau mois
    $this->putJson("/api/v1/ecritures/{$id}", ecritureDonnees($this->dossier, 'OD', '2026-03-25', [['640', '10', '0'], ['425', '0', '10']]))
        ->assertJsonPath('data.numero_piece', 3)->assertJsonPath('data.mois_numerotation', 3);
});

it('fige la numérotation d\'un journal qui contient des écritures', function () {
    $admin = utilisateur(RoleCabinet::AdminCabinet, $this->cabinet);
    $journal = Journal::withoutGlobalScopes()->where('entreprise_id', $this->dossier->id)->where('code', 'OD')->first();
    saisir($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]);

    $this->actingAs($admin)->putJson("/api/v1/journaux/{$journal->id}", [
        'code' => 'OD', 'libelle' => $journal->libelle, 'type' => $journal->type->value, 'numerotation' => 'annuelle',
    ])->assertJsonValidationErrors('numerotation');
});

it("refuse de valider les écritures d'un journal provisoire", function () {
    majJournal($this->dossier, 'OD', ['provisoire' => true]);
    $e = saisir($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]);

    $this->postJson('/api/v1/ecritures/valider', ['ids' => [$e->id]])->assertJsonValidationErrors('ids');
    expect($e->refresh()->statut->value)->toBe('brouillard');
});

it('interdit la saisie manuelle dans un journal intégré, pas les contrepassations', function () {
    $e = saisir($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]);
    $this->postJson('/api/v1/ecritures/valider', ['ids' => [$e->id]])->assertOk();
    majJournal($this->dossier, 'OD', ['integre' => true]);

    $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2026-03-11', [['640', '10', '0'], ['425', '0', '10']]))
        ->assertJsonValidationErrors('journal_id');
    $this->postJson("/api/v1/ecritures/{$e->id}/contrepasser", ['date' => '2026-03-31'])->assertCreated();
});

// ─── Remplacement de compte par reclassement ───────────────────────────────

it('reclasse le solde validé d\'un compte par une écriture, sans toucher aux pièces d\'origine', function () {
    $a = saisir($this->dossier, 'OD', '2026-03-10', [['640', '700', '0'], ['425', '0', '700']]);
    $b = saisir($this->dossier, 'OD', '2026-03-20', [['640', '300', '0'], ['425', '0', '300']]);
    saisir($this->dossier, 'OD', '2026-03-25', [['640', '50', '0'], ['425', '0', '50']]); // brouillard : ignoré
    $this->postJson('/api/v1/ecritures/valider', ['ids' => [$a->id, $b->id]])->assertOk();

    $params = ['ancien_compte_id' => compteId($this->dossier, '640'), 'nouveau_compte_id' => compteId($this->dossier, '634'), 'du' => '2026-03-01', 'au' => '2026-03-31'];
    $this->postJson('/api/v1/remplacement-compte/apercu', $params)->assertJsonPath('data.solde_a_reclasser', '1000.000');

    $id = $this->postJson('/api/v1/remplacement-compte/reclasser', $params + ['journal_reclassement_id' => journalId($this->dossier, 'OD'), 'date_piece' => '2026-03-31'])
        ->assertCreated()->json('data.ecriture_id');

    $ecriture = Ecriture::with('lignes')->find($id);
    expect($ecriture->statut->value)->toBe('brouillard')
        ->and($ecriture->lignes->firstWhere('compte_id', compteId($this->dossier, '640'))->credit)->toBe('1000.000')
        ->and($ecriture->lignes->firstWhere('compte_id', compteId($this->dossier, '634'))->debit)->toBe('1000.000')
        ->and($a->refresh()->lignes()->where('compte_id', compteId($this->dossier, '640'))->exists())->toBeTrue();
});

it('refuse un reclassement sans solde validé', function () {
    $this->postJson('/api/v1/remplacement-compte/reclasser', [
        'ancien_compte_id' => compteId($this->dossier, '640'), 'nouveau_compte_id' => compteId($this->dossier, '634'),
        'du' => '2026-01-01', 'au' => '2026-12-31', 'journal_reclassement_id' => journalId($this->dossier, 'OD'), 'date_piece' => '2026-12-31',
    ])->assertJsonValidationErrors('ancien_compte_id');
});

// ─── Saisie : solde du compte, modèle depuis une pièce ─────────────────────

it('renvoie le solde du compte sur l\'exercice, au global et par tiers', function () {
    saisir($this->dossier, 'VTE', '2026-03-10', [['411', '1190', '0', $this->client], ['707', '0', '1000'], ['43667', '0', '190']]);
    saisir($this->dossier, 'BQ1', '2026-03-20', [['532', '190', '0'], ['411', '0', '190', $this->client]]);

    $this->getJson('/api/v1/comptes/'.compteId($this->dossier, '411').'/solde')
        ->assertOk()
        ->assertJsonPath('data.debit', '1190.000')
        ->assertJsonPath('data.credit', '190.000')
        ->assertJsonPath('data.solde', '1000.000');
    $this->getJson('/api/v1/comptes/'.compteId($this->dossier, '411').'/solde?tiers_id=999999')->assertJsonPath('data.solde', '0.000');
});

it('enregistre une pièce comme modèle et la rappelle avec un autre montant, équilibrée au millime', function () {
    $fournisseur = tiersDe($this->dossier, 'fournisseur', 'F1', '401');
    $piece = [
        ['compte_id' => compteId($this->dossier, '607'), 'debit' => '1000.000', 'credit' => '0'],
        ['compte_id' => compteId($this->dossier, '43662'), 'debit' => '190.000', 'credit' => '0'],
        ['compte_id' => compteId($this->dossier, '401'), 'debit' => '0', 'credit' => '1190.000'],
    ];
    $id = $this->postJson('/api/v1/modeles-ecriture/depuis-piece', ['code' => 'ACH_STD', 'libelle' => 'Achat standard', 'journal_id' => journalId($this->dossier, 'ACH'), 'lignes' => $piece])
        ->assertCreated()
        ->assertJsonPath('data.lignes.0.formule', 'prorata')
        ->json('data.id');

    $lignes = collect($this->postJson("/api/v1/modeles-ecriture/{$id}/generer", ['ttc' => '777.777', 'date' => '2026-05-10', 'tiers_id' => $fournisseur])->json('data.lignes'));
    $debit = $lignes->reduce(fn ($acc, $l) => bcadd($acc, $l['debit'], 3), '0');
    $credit = $lignes->reduce(fn ($acc, $l) => bcadd($acc, $l['credit'], 3), '0');

    expect($credit)->toBe('777.777')->and($debit)->toBe('777.777')
        ->and($lignes->last()['tiers_id'])->toBe($fournisseur);

    $this->postJson('/api/v1/modeles-ecriture/depuis-piece', ['code' => 'X', 'libelle' => 'Déséquilibrée', 'lignes' => [$piece[0], $piece[2]]])
        ->assertJsonValidationErrors('lignes');
});
