<?php

use App\Domains\Accounting\Models\TauxTaxe;
use App\Domains\Core\Enums\RoleCabinet;

beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->admin = utilisateur(RoleCabinet::AdminCabinet, $this->cabinet);
});

it('liste les taux en vigueur à une date', function () {
    $this->actingAs($this->admin)
        ->getJson('/api/v1/taux-taxes?en_vigueur_le=2026-06-01&filtre[type]=tva&per_page=100')
        ->assertOk()
        ->assertJsonCount(4, 'data');
});

it('refuse deux versions qui se chevauchent pour un même code', function () {
    $this->actingAs($this->admin)
        ->postJson('/api/v1/taux-taxes', [
            'code' => 'TVA19', 'libelle' => 'TVA 19 %', 'type' => 'tva', 'taux' => '18', 'effet_debut' => '2027-01-01',
        ])
        ->assertJsonValidationErrors('effet_debut');
});

it('accepte une nouvelle version après clôture de la précédente', function () {
    $this->actingAs($this->admin);
    $actuel = TauxTaxe::where('code', 'TVA19')->first();

    $this->putJson("/api/v1/taux-taxes/{$actuel->id}", [
        'code' => 'TVA19', 'libelle' => 'TVA 19 %', 'type' => 'tva', 'taux' => '19',
        'effet_debut' => '2018-01-01', 'effet_fin' => '2026-12-31',
    ])->assertOk();

    $this->postJson('/api/v1/taux-taxes', [
        'code' => 'TVA19', 'libelle' => 'TVA 20 %', 'type' => 'tva', 'taux' => '20', 'effet_debut' => '2027-01-01',
    ])->assertCreated();

    expect(TauxTaxe::where('code', 'TVA19')->enVigueurLe('2026-12-31')->value('taux'))->toBe('19.0000')
        ->and(TauxTaxe::where('code', 'TVA19')->enVigueurLe('2027-01-01')->value('taux'))->toBe('20.0000');
});

it('exige un montant fixe pour le timbre fiscal', function () {
    $this->actingAs($this->admin)
        ->postJson('/api/v1/taux-taxes', ['code' => 'TIMBRE2', 'libelle' => 'Timbre', 'type' => 'timbre_fiscal', 'effet_debut' => '2026-01-01'])
        ->assertJsonValidationErrors('montant_fixe');
});

it('réserve la modification des taux à l’admin et à l’expert', function () {
    $this->actingAs(utilisateur(RoleCabinet::Collaborateur, $this->cabinet))
        ->postJson('/api/v1/taux-taxes', ['code' => 'X', 'libelle' => 'X', 'type' => 'tva', 'taux' => '5', 'effet_debut' => '2026-01-01'])
        ->assertForbidden();
});

it('isole les taux par cabinet', function () {
    $autre = cabinetInitialise();
    $tauxAutre = TauxTaxe::withoutGlobalScopes()->where('cabinet_id', $autre->id)->first();

    $this->actingAs($this->admin)->getJson("/api/v1/taux-taxes/{$tauxAutre->id}")->assertNotFound();
});
