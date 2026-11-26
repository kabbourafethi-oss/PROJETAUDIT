<?php

use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\Cabinet;
use App\Domains\Core\Models\Exercice;

beforeEach(function () {
    $this->cabinet = Cabinet::factory()->create();
    $this->dossier = dossier($this->cabinet);
    $this->exercice = $this->dossier->exercices()->first();
});

it('valide un contexte correct', function () {
    $this->actingAs(utilisateur(cabinet: $this->cabinet))
        ->withHeaders(['X-Entreprise-Id' => $this->dossier->id, 'X-Exercice-Id' => $this->exercice->id])
        ->getJson('/api/v1/contexte')
        ->assertOk()
        ->assertJsonPath('entreprise.id', $this->dossier->id)
        ->assertJsonPath('exercice.code', '2026');
});

it('répond 428 sans contexte sur un écran qui l’exige', function () {
    $this->actingAs(utilisateur(cabinet: $this->cabinet))
        ->getJson('/api/v1/contexte')
        ->assertStatus(428)
        ->assertJsonPath('code', 'CONTEXTE_REQUIS');
});

it('répond 428 si l’exercice manque', function () {
    $this->actingAs(utilisateur(cabinet: $this->cabinet))
        ->withHeaders(['X-Entreprise-Id' => $this->dossier->id])
        ->getJson('/api/v1/contexte')
        ->assertStatus(428);
});

it('refuse un exercice appartenant à une autre entreprise', function () {
    $autre = dossier($this->cabinet);
    $exerciceAutre = Exercice::where('entreprise_id', $autre->id)->withoutGlobalScopes()->first();

    $this->actingAs(utilisateur(cabinet: $this->cabinet))
        ->withHeaders(['X-Entreprise-Id' => $this->dossier->id, 'X-Exercice-Id' => $exerciceAutre->id])
        ->getJson('/api/v1/contexte')
        ->assertStatus(422)
        ->assertJsonPath('code', 'EXERCICE_INVALIDE');
});

it('refuse un identifiant non numérique', function () {
    $this->actingAs(utilisateur(cabinet: $this->cabinet))
        ->withHeaders(['X-Entreprise-Id' => 'abc', 'X-Exercice-Id' => '1'])
        ->getJson('/api/v1/contexte')
        ->assertForbidden();
});

describe('collaborateur', function () {
    it('ne voit que ses dossiers affectés', function () {
        $autre = dossier($this->cabinet);
        $collab = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);
        $collab->entreprisesAffectees()->attach($this->dossier);

        $this->actingAs($collab)
            ->getJson('/api/v1/entreprises')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->dossier->id);

        $this->actingAs($collab)
            ->getJson("/api/v1/entreprises/{$autre->id}/exercices")
            ->assertForbidden();
    });

    it('ne peut pas ouvrir un dossier non affecté', function () {
        $collab = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);

        $this->actingAs($collab)
            ->withHeaders(['X-Entreprise-Id' => $this->dossier->id, 'X-Exercice-Id' => $this->exercice->id])
            ->getJson('/api/v1/contexte')
            ->assertForbidden();
    });
});

it('filtre les entreprises par recherche', function () {
    $this->dossier->update(['raison_sociale' => 'ATLAS TRADING SARL']);
    dossier($this->cabinet)->update(['raison_sociale' => 'BETA SERVICES SA']);

    $this->actingAs(utilisateur(cabinet: $this->cabinet))
        ->getJson('/api/v1/entreprises?search=atlas')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.raison_sociale', 'ATLAS TRADING SARL');
});
