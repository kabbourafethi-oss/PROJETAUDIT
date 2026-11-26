<?php

use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\Entreprise;

/*
 * Livrable phase 2 : « Création d'un dossier à partir des modèles ».
 */

beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->admin = utilisateur(RoleCabinet::AdminCabinet, $this->cabinet);
});

function donneesDossier(array $surcharge = []): array
{
    return array_replace_recursive([
        'code' => 'D100',
        'raison_sociale' => 'ATLAS TRADING SARL',
        'matricule_fiscal' => '1234567/A/M/000',
        'regime_fiscal' => 'reel',
        'assujetti_tva' => true,
        'exercice' => ['code' => '2026', 'date_debut' => '2026-01-01', 'date_fin' => '2026-12-31'],
        'appliquer_modeles' => true,
    ], $surcharge);
}

it('crée un dossier complet à partir des modèles du cabinet', function () {
    $reponse = $this->actingAs($this->admin)
        ->postJson('/api/v1/entreprises', donneesDossier())
        ->assertCreated()
        ->assertJsonPath('data.code', 'D100')
        ->assertJsonPath('data.exercices.0.code', '2026');

    $entreprise = Entreprise::findOrFail($reponse->json('data.id'));
    $exercice = $entreprise->exercices()->first();

    expect(Compte::duDossier($entreprise->id)->count())->toBeGreaterThan(90)
        ->and(Journal::duDossier($entreprise->id)->pluck('code')->sort()->values()->all())
        ->toBe(['ACH', 'AN', 'BQ1', 'CAI', 'OD', 'PAI', 'VTE'])
        ->and($exercice->periodes()->count())->toBe(12)
        ->and($entreprise->devise?->code)->toBe('TND');

    // La contrepartie du journal de banque pointe vers le 532 DU dossier.
    $bq = Journal::duDossier($entreprise->id)->where('code', 'BQ1')->first();
    expect($bq->contrepartie->numero)->toBe('532')
        ->and($bq->contrepartie->entreprise_id)->toBe($entreprise->id);
});

it('crée un dossier vierge sans les modèles', function () {
    $id = $this->actingAs($this->admin)
        ->postJson('/api/v1/entreprises', donneesDossier(['appliquer_modeles' => false]))
        ->assertCreated()
        ->json('data.id');

    expect(Compte::duDossier($id)->count())->toBe(0);
});

it('applique les modèles a posteriori sans doublon', function () {
    $id = $this->actingAs($this->admin)
        ->postJson('/api/v1/entreprises', donneesDossier(['appliquer_modeles' => false]))
        ->json('data.id');

    $premier = $this->postJson("/api/v1/entreprises/{$id}/appliquer-modeles")->assertOk()->json('data');
    $second = $this->postJson("/api/v1/entreprises/{$id}/appliquer-modeles")->assertOk()->json('data');

    expect($premier['comptes'])->toBeGreaterThan(90)
        ->and($premier['operations_tresorerie'])->toBe(13)
        ->and($second)->toBe(['comptes' => 0, 'familles' => 0, 'journaux' => 0, 'familles_immobilisation' => 0, 'operations_tresorerie' => 0]);
});

it('valide le format du matricule fiscal', function (string $mf, bool $valide) {
    $reponse = $this->actingAs($this->admin)->postJson('/api/v1/entreprises', donneesDossier(['matricule_fiscal' => $mf]));

    $valide ? $reponse->assertCreated() : $reponse->assertJsonValidationErrors('matricule_fiscal');
})->with([
    ['1234567/A/M/000', true],
    ['1234567X/A/M/000', true],
    ['123456/A/M/000', false],
    ['1234567-A-M-000', false],
]);

it('refuse un code dossier déjà utilisé dans le cabinet', function () {
    dossierComplet($this->cabinet, 'D100');

    $this->actingAs($this->admin)
        ->postJson('/api/v1/entreprises', donneesDossier())
        ->assertJsonValidationErrors('code');
});

it('interdit la création de dossier à un collaborateur', function () {
    $this->actingAs(utilisateur(RoleCabinet::Collaborateur, $this->cabinet))
        ->postJson('/api/v1/entreprises', donneesDossier())
        ->assertForbidden();
});

it('affecte les collaborateurs au dossier', function () {
    $collab = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);

    $id = $this->actingAs($this->admin)
        ->postJson('/api/v1/entreprises', donneesDossier(['collaborateurs' => [$collab->id]]))
        ->assertCreated()
        ->json('data.id');

    $this->actingAs($collab)->getJson('/api/v1/entreprises')->assertJsonPath('data.0.id', $id);
});

it("refuse d'affecter un utilisateur d'un autre cabinet", function () {
    $etranger = utilisateur(RoleCabinet::Collaborateur);

    $this->actingAs($this->admin)
        ->postJson('/api/v1/entreprises', donneesDossier(['collaborateurs' => [$etranger->id]]))
        ->assertJsonValidationErrors('collaborateurs.0');
});
