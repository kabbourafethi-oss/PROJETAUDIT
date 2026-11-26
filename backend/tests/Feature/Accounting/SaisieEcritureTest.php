<?php

use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\Periode;

beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    $this->user = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);
    $this->user->entreprisesAffectees()->attach($this->dossier);
    $this->actingAs($this->user)->withHeaders(enTetesContexte($this->dossier));
    $this->client = tiersDe($this->dossier, 'client', 'C1', '411');
});

it('enregistre une écriture équilibrée au brouillard avec numérotation séquentielle', function () {
    $donnees = ecritureDonnees($this->dossier, 'VTE', '2026-03-10', [['411', '1190.000', '0', $this->client], ['707', '0', '1000'], ['43667', '0', '190']]);

    $this->postJson('/api/v1/ecritures', $donnees)
        ->assertCreated()
        ->assertJsonPath('data.numero_piece', 1)
        ->assertJsonPath('data.statut', 'brouillard')
        ->assertJsonPath('data.lignes.0.debit', '1190.000')
        ->assertJsonPath('data.lignes.1.libelle', 'Pièce test');

    $this->postJson('/api/v1/ecritures', $donnees)->assertJsonPath('data.numero_piece', 2);

    // Numérotation indépendante par journal
    $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]))
        ->assertJsonPath('data.numero_piece', 1);
});

it('refuse une écriture déséquilibrée (arithmétique exacte)', function () {
    // 0.1 + 0.2 ≠ 0.3 en flottant : doit être accepté en décimal exact
    $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2026-03-10', [['640', '0.100', '0'], ['640', '0.200', '0'], ['425', '0', '0.300']]))
        ->assertCreated();

    $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2026-03-10', [['640', '100.000', '0'], ['425', '0', '99.999']]))
        ->assertJsonValidationErrors('lignes')
        ->assertJsonFragment(['Écriture déséquilibrée : débit 100.000 ≠ crédit 99.999 (écart 0.001).']);
});

it('applique les contrôles bloquants ligne par ligne', function (array $lignes, string $champ) {
    $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2026-03-10', $lignes))
        ->assertJsonValidationErrors($champ);
})->with([
    'débit et crédit sur une ligne' => [[['640', '10', '10'], ['425', '0', '0']], 'lignes.0.credit'],
    'montant négatif' => [[['640', '-10', '0'], ['425', '0', '-10']], 'lignes.0.debit'],
    'compte collectif sans tiers' => [[['411', '10', '0'], ['707', '0', '10']], 'lignes.0.tiers_id'],
    'une seule ligne' => [[['640', '10', '0']], 'lignes'],
]);

it('refuse un tiers rattaché à un autre compte collectif', function () {
    $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'ACH', '2026-03-10', [['607', '10', '0'], ['401', '0', '10', $this->client]]))
        ->assertJsonValidationErrors('lignes.1.tiers_id');
});

it('refuse un compte inactif', function () {
    Compte::where('id', compteId($this->dossier, '640'))->update(['actif' => false]);

    $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]))
        ->assertJsonValidationErrors('lignes.0.compte_id');
});

it('refuse une date hors exercice ou dans une période verrouillée', function () {
    $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2027-01-05', [['640', '10', '0'], ['425', '0', '10']]))
        ->assertJsonValidationErrors('date');

    Periode::where('numero', 2)->update(['statut' => 'verrouillee']);
    $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2026-02-15', [['640', '10', '0'], ['425', '0', '10']]))
        ->assertJsonValidationErrors('date');
});

it("refuse un journal ou un compte d'un autre dossier", function () {
    $autre = dossierComplet($this->cabinet, 'D999');

    $donnees = ecritureDonnees($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]);
    $donnees['journal_id'] = journalId($autre, 'OD');
    $this->postJson('/api/v1/ecritures', $donnees)->assertJsonValidationErrors('journal_id');

    $donnees = ecritureDonnees($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]);
    $donnees['lignes'][0]['compte_id'] = compteId($autre, '640');
    $this->postJson('/api/v1/ecritures', $donnees)->assertJsonValidationErrors('lignes.0.compte_id');
});

it('modifie un brouillard et renumérote en cas de changement de journal', function () {
    $id = $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]))->json('data.id');
    $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'CAI', '2026-03-10', [['541', '5', '0'], ['706', '0', '5']]));

    $this->putJson("/api/v1/ecritures/{$id}", ecritureDonnees($this->dossier, 'CAI', '2026-03-11', [['541', '20', '0'], ['706', '0', '20']], 'Modifiée'))
        ->assertOk()
        ->assertJsonPath('data.numero_piece', 2)
        ->assertJsonPath('data.libelle', 'Modifiée')
        ->assertJsonCount(2, 'data.lignes');
});

it('rend une écriture validée immuable et la corrige par contrepassation', function () {
    $id = $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]))->json('data.id');

    $this->postJson('/api/v1/ecritures/valider', ['ids' => [$id]])->assertJsonPath('data.validees', 1);

    $this->putJson("/api/v1/ecritures/{$id}", ecritureDonnees($this->dossier, 'OD', '2026-03-10', [['640', '99', '0'], ['425', '0', '99']]))
        ->assertJsonValidationErrors('ecriture');
    $this->deleteJson("/api/v1/ecritures/{$id}")->assertJsonValidationErrors('ecriture');

    $this->postJson("/api/v1/ecritures/{$id}/contrepasser", ['date' => '2026-03-31'])
        ->assertCreated()
        ->assertJsonPath('data.source', 'contrepassation')
        ->assertJsonPath('data.contrepassation_de_id', $id)
        ->assertJsonPath('data.lignes.0.credit', '10.000')
        ->assertJsonPath('data.lignes.1.debit', '10.000');

    $this->postJson("/api/v1/ecritures/{$id}/contrepasser", ['date' => '2026-03-31'])->assertJsonValidationErrors('ecriture');
});

it("bloque la modification d'une écriture validée au niveau du modèle", function () {
    $e = saisir($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]);
    $e->update(['statut' => 'validee']);

    expect(fn () => $e->fresh()->update(['libelle' => 'fraude']))->toThrow(LogicException::class)
        ->and(fn () => $e->fresh()->lignes->first()->update(['debit' => '1']))->toThrow(LogicException::class);
});

it('liste et filtre les écritures du dossier', function () {
    saisir($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]);
    saisir($this->dossier, 'CAI', '2026-04-10', [['541', '5', '0'], ['706', '0', '5']]);

    $this->getJson('/api/v1/ecritures?journal_id='.journalId($this->dossier, 'CAI'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.total', '5.000');
});

it('interdit la saisie en lecture seule', function () {
    $lecteur = utilisateur(RoleCabinet::LectureSeule, $this->cabinet);
    $lecteur->entreprisesAffectees()->attach($this->dossier);

    $this->actingAs($lecteur)
        ->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]))
        ->assertForbidden();
});

it('interdit de supprimer un compte mouvementé ou un exercice avec écritures', function () {
    $e = saisir($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]);
    $this->actingAs(utilisateur(RoleCabinet::AdminCabinet, $this->cabinet));

    $this->deleteJson('/api/v1/comptes/'.compteId($this->dossier, '640'))->assertJsonValidationErrors('suppression');
    $this->deleteJson("/api/v1/exercices/{$e->exercice_id}")->assertJsonValidationErrors('exercice');
    expect(Ecriture::count())->toBe(1);
});

it('conserve la date opération (Kompta), distincte de la date comptable', function () {
    $donnees = ecritureDonnees($this->dossier, 'OD', '2026-03-31', [['640', '10', '0'], ['425', '0', '10']]);
    $donnees['date_operation'] = '2026-03-12';

    $id = $this->postJson('/api/v1/ecritures', $donnees)
        ->assertCreated()
        ->assertJsonPath('data.date', '2026-03-31')
        ->assertJsonPath('data.date_operation', '2026-03-12')
        ->json('data.id');

    // Facultative : absente, elle est conservée ; nulle, elle est effacée
    unset($donnees['date_operation']);
    $this->putJson("/api/v1/ecritures/{$id}", $donnees)->assertJsonPath('data.date_operation', '2026-03-12');
    $donnees['date_operation'] = null;
    $this->putJson("/api/v1/ecritures/{$id}", $donnees)->assertJsonPath('data.date_operation', null);

    $donnees['date_operation'] = 'pas-une-date';
    $this->putJson("/api/v1/ecritures/{$id}", $donnees)->assertJsonValidationErrors('date_operation');
});

it('donne le prochain « Mvt » du journal, par mois en numérotation mensuelle', function () {
    $od = journalId($this->dossier, 'OD');
    \App\Domains\Accounting\Models\Journal::where('id', $od)->update(['numerotation' => 'annuelle']);
    $this->getJson("/api/v1/ecritures/prochain-numero?journal_id={$od}&date=2026-03-10")
        ->assertOk()->assertJsonPath('data.numero_piece', 1)->assertJsonPath('data.mois_numerotation', 0);

    $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]))->assertCreated();
    $this->getJson("/api/v1/ecritures/prochain-numero?journal_id={$od}&date=2026-04-02")->assertJsonPath('data.numero_piece', 2);

    // Numérotation mensuelle : chaque mois repart de 1
    Journal::where('id', $od)->update(['numerotation' => 'mensuelle']);
    $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2026-03-12', [['640', '10', '0'], ['425', '0', '10']]))
        ->assertJsonPath('data.numero_piece', 1)->assertJsonPath('data.mois_numerotation', 3);
    $this->getJson("/api/v1/ecritures/prochain-numero?journal_id={$od}&date=2026-03-20")->assertJsonPath('data.numero_piece', 2);
    $this->getJson("/api/v1/ecritures/prochain-numero?journal_id={$od}&date=2026-04-20")
        ->assertJsonPath('data.numero_piece', 1)->assertJsonPath('data.mois_numerotation', 4);

    // Journal d'un autre dossier : introuvable
    $autre = dossierComplet($this->cabinet, 'D998');
    $this->getJson('/api/v1/ecritures/prochain-numero?journal_id='.journalId($autre, 'OD').'&date=2026-03-10')->assertNotFound();
});

it('renvoie les lignes avec la liste des pièces sur demande (dernières écritures)', function () {
    $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2026-03-10', [['640', '10', '0'], ['425', '0', '10']]))->assertCreated();

    $this->getJson('/api/v1/ecritures?avec_lignes=1')
        ->assertJsonPath('data.0.lignes.0.compte.numero', '640')
        ->assertJsonCount(2, 'data.0.lignes');
    $this->getJson('/api/v1/ecritures')->assertJsonMissingPath('data.0.lignes');
});
