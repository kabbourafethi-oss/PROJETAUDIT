<?php

use App\Domains\Core\Models\Cabinet;
use App\Domains\Core\Models\Entreprise;

/*
 * Tests de non-fuite entre cabinets : un utilisateur ne doit JAMAIS voir
 * ni atteindre les données d'un autre cabinet.
 */

beforeEach(function () {
    $this->cabinetA = Cabinet::factory()->create();
    $this->cabinetB = Cabinet::factory()->create();
    $this->dossierA = dossier($this->cabinetA);
    $this->dossierB = dossier($this->cabinetB);
    $this->userA = utilisateur(cabinet: $this->cabinetA);
});

it('ne liste que les entreprises du cabinet de l’utilisateur', function () {
    $this->actingAs($this->userA)
        ->getJson('/api/v1/entreprises')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->dossierA->id);
});

it('renvoie 404 sur les exercices d’une entreprise d’un autre cabinet', function () {
    $this->actingAs($this->userA)
        ->getJson("/api/v1/entreprises/{$this->dossierB->id}/exercices")
        ->assertNotFound();
});

it('refuse un contexte pointant vers un autre cabinet', function () {
    $exerciceB = $this->dossierB->exercices()->withoutGlobalScopes()->first();

    $this->actingAs($this->userA)
        ->withHeaders(['X-Entreprise-Id' => $this->dossierB->id, 'X-Exercice-Id' => $exerciceB->id])
        ->getJson('/api/v1/contexte')
        ->assertForbidden()
        ->assertJsonPath('code', 'DOSSIER_INACCESSIBLE');
});

it('applique le scope cabinet aux requêtes Eloquent', function () {
    $this->actingAs($this->userA);

    expect(Entreprise::pluck('id')->all())->toBe([$this->dossierA->id])
        ->and(Entreprise::find($this->dossierB->id))->toBeNull();
});

it('renseigne automatiquement cabinet_id à la création', function () {
    $this->actingAs($this->userA);

    $e = Entreprise::create(['code' => 'NEW', 'raison_sociale' => 'Nouvelle SARL']);

    expect($e->cabinet_id)->toBe($this->cabinetA->id);
});
