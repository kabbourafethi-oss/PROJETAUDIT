<?php

use App\Domains\Accounting\Models\Compte;
use App\Domains\Core\Enums\RoleCabinet;

beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet, 'D001');
    $this->autre = dossierComplet($this->cabinet, 'D002');
    $this->admin = utilisateur(RoleCabinet::AdminCabinet, $this->cabinet);
});

it('exige un dossier dans le contexte', function () {
    $this->actingAs($this->admin)->getJson('/api/v1/comptes')->assertStatus(428);
});

it('ne liste que les comptes du dossier en cours', function () {
    $reponse = $this->actingAs($this->admin)
        ->withHeaders(enTetesContexte($this->dossier))
        ->getJson('/api/v1/comptes?per_page=500')
        ->assertOk();

    expect(collect($reponse->json('data'))->pluck('entreprise_id')->unique()->all())->toBe([$this->dossier->id])
        ->and($reponse->json('meta.total'))->toBe(Compte::duDossier($this->dossier->id)->count());
});

it('recherche et filtre par classe', function () {
    $this->actingAs($this->admin)
        ->withHeaders(enTetesContexte($this->dossier))
        ->getJson('/api/v1/comptes?search=Banques&filtre[classe]=5')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.numero', '532');
});

it('crée un compte et déduit la classe du numéro', function () {
    $this->actingAs($this->admin)
        ->withHeaders(enTetesContexte($this->dossier))
        ->postJson('/api/v1/comptes', ['numero' => '5321', 'libelle' => 'Banque BIAT', 'type' => 'banque'])
        ->assertCreated()
        ->assertJsonPath('data.classe', 5)
        ->assertJsonPath('data.entreprise_id', $this->dossier->id);
});

it('refuse un numéro en double ou hors classes 1 à 7', function (string $numero) {
    $this->actingAs($this->admin)
        ->withHeaders(enTetesContexte($this->dossier))
        ->postJson('/api/v1/comptes', ['numero' => $numero, 'libelle' => 'X', 'type' => 'general'])
        ->assertJsonValidationErrors('numero');
})->with(['532', '801', '0', 'ABC']);

it("n'atteint pas un compte d'un autre dossier par son id", function () {
    $compteAutre = Compte::duDossier($this->autre->id)->first();

    $this->actingAs($this->admin)
        ->withHeaders(enTetesContexte($this->dossier))
        ->getJson("/api/v1/comptes/{$compteAutre->id}")
        ->assertNotFound();
});

it('interdit de supprimer un compte rattaché à des tiers', function () {
    $this->actingAs($this->admin)->withHeaders(enTetesContexte($this->dossier));
    $compte411 = Compte::duDossier($this->dossier->id)->where('numero', '411')->first();
    $this->postJson('/api/v1/tiers', ['type' => 'client', 'code' => 'C1', 'nom' => 'Client 1', 'compte_id' => $compte411->id])->assertCreated();

    $this->deleteJson("/api/v1/comptes/{$compte411->id}")->assertJsonValidationErrors('suppression');
});

it('permet la lecture mais pas l’écriture en lecture seule', function () {
    $lecteur = utilisateur(RoleCabinet::LectureSeule, $this->cabinet);
    $lecteur->entreprisesAffectees()->attach($this->dossier);

    $this->actingAs($lecteur)->withHeaders(enTetesContexte($this->dossier));

    $this->getJson('/api/v1/comptes')->assertOk();
    $this->postJson('/api/v1/comptes', ['numero' => '5329', 'libelle' => 'X', 'type' => 'banque'])->assertForbidden();
});
