<?php

use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\FormeJuridique;

beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->actingAs(utilisateur(RoleCabinet::AdminCabinet, $this->cabinet));
});

it('pagine, recherche et trie un référentiel', function () {
    $this->getJson('/api/v1/formes-juridiques?search=responsabilit&sort=code&dir=desc')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.code', 'SUARL')
        ->assertJsonPath('meta.total', 2);
});

it('refuse un tri sur une colonne non autorisée', function () {
    $this->getJson('/api/v1/formes-juridiques?sort=cabinet_id')->assertJsonValidationErrors('sort');
});

it('autorise le même code dans deux cabinets différents', function () {
    $this->postJson('/api/v1/activites', ['code' => 'TIC', 'libelle' => 'Numérique'])->assertCreated();

    $this->actingAs(utilisateur(RoleCabinet::AdminCabinet, cabinetInitialise()))
        ->postJson('/api/v1/activites', ['code' => 'TIC', 'libelle' => 'Numérique'])
        ->assertCreated();
});

it('interdit de supprimer une forme juridique utilisée', function () {
    $sarl = FormeJuridique::where('code', 'SARL')->first();
    dossierComplet($this->cabinet)->update(['forme_juridique_id' => $sarl->id]);

    $this->deleteJson("/api/v1/formes-juridiques/{$sarl->id}")->assertJsonValidationErrors('suppression');
});

it('met la devise en majuscules', function () {
    $this->postJson('/api/v1/devises', ['code' => 'gbp', 'libelle' => 'Livre sterling', 'decimales' => 2])
        ->assertCreated()
        ->assertJsonPath('data.code', 'GBP');
});
