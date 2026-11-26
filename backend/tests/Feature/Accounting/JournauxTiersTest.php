<?php

use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\FamilleJournal;
use App\Domains\Core\Enums\RoleCabinet;

beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    $this->actingAs(utilisateur(RoleCabinet::Collaborateur, $this->cabinet));
    auth()->user()->entreprisesAffectees()->attach($this->dossier);
    $this->withHeaders(enTetesContexte($this->dossier));
    $this->compte = fn (string $n) => Compte::duDossier($this->dossier->id)->where('numero', $n)->value('id');
});

it('exige une contrepartie pour un journal de banque', function () {
    $this->postJson('/api/v1/journaux', ['code' => 'BQ2', 'libelle' => 'Banque 2', 'type' => 'banque'])
        ->assertJsonValidationErrors('contrepartie_id');

    $this->postJson('/api/v1/journaux', ['code' => 'BQ2', 'libelle' => 'Banque 2', 'type' => 'banque', 'contrepartie_id' => ($this->compte)('532')])
        ->assertCreated()
        ->assertJsonPath('data.contrepartie.numero', '532');
});

it('refuse un code journal en minuscules', function () {
    $this->postJson('/api/v1/journaux', ['code' => 'od2', 'libelle' => 'OD 2', 'type' => 'od'])
        ->assertJsonValidationErrors('code');
});

it('interdit de supprimer une famille qui contient des journaux', function () {
    $famille = FamilleJournal::duDossier($this->dossier->id)->where('code', 'TRE')->first();

    $this->deleteJson("/api/v1/familles-journaux/{$famille->id}")->assertJsonValidationErrors('suppression');
});

it('rattache un client à un compte collectif client', function () {
    $this->postJson('/api/v1/tiers', [
        'type' => 'client', 'code' => 'C9', 'nom' => 'Client 9',
        'matricule_fiscal' => '7654321/B/A/000', 'compte_id' => ($this->compte)('411'),
    ])->assertCreated()->assertJsonPath('data.compte.numero', '411');
});

it('refuse un client rattaché à un compte fournisseur', function () {
    $this->postJson('/api/v1/tiers', ['type' => 'client', 'code' => 'C9', 'nom' => 'X', 'compte_id' => ($this->compte)('401')])
        ->assertJsonValidationErrors('compte_id');
});

it('refuse un compte non collectif pour un tiers', function () {
    $this->postJson('/api/v1/tiers', ['type' => 'autre', 'code' => 'T1', 'nom' => 'X', 'compte_id' => ($this->compte)('532')])
        ->assertJsonValidationErrors('compte_id');
});
