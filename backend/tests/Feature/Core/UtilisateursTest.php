<?php

use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\Cabinet;
use App\Domains\Core\Models\User;

/** Profile → Gestion profile : utilisateurs du cabinet. */
beforeEach(function () {
    $this->cabinet = Cabinet::factory()->create();
    $this->admin = utilisateur(RoleCabinet::AdminCabinet, $this->cabinet);
    $this->dossier = dossier($this->cabinet);
});

function nouvelUtilisateur(array $champs = []): array
{
    return $champs + [
        'name' => 'Collaborateur Test', 'email' => 'collab.test@exemple.tn', 'password' => 'motdepasse1',
        'role' => 'collaborateur', 'statut' => 'actif',
    ];
}

it('crée un collaborateur avec ses dossiers affectés', function () {
    $this->actingAs($this->admin)
        ->postJson('/api/v1/utilisateurs', nouvelUtilisateur(['entreprises' => [$this->dossier->id]]))
        ->assertCreated()
        ->assertJsonPath('data.role', 'collaborateur')
        ->assertJsonPath('data.entreprises.0.id', $this->dossier->id);

    $user = User::where('email', 'collab.test@exemple.tn')->first();
    expect($user->cabinet_id)->toBe($this->cabinet->id)
        ->and($user->hasRole('collaborateur'))->toBeTrue();
});

it('ne liste que les utilisateurs du cabinet, avec les rôles disponibles', function () {
    utilisateur(RoleCabinet::Collaborateur); // autre cabinet

    $this->actingAs($this->admin)->getJson('/api/v1/utilisateurs')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonCount(count(RoleCabinet::cases()), 'meta.roles');
});

it('réserve la gestion aux administrateurs et experts-comptables', function () {
    $collab = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);

    $this->actingAs($collab)->getJson('/api/v1/utilisateurs')->assertForbidden();
    $this->actingAs($collab)->postJson('/api/v1/utilisateurs', nouvelUtilisateur())->assertForbidden();
});

it("réserve le rôle d'administrateur aux administrateurs", function () {
    $expert = utilisateur(RoleCabinet::ExpertComptable, $this->cabinet);

    $this->actingAs($expert)->postJson('/api/v1/utilisateurs', nouvelUtilisateur(['role' => 'admin_cabinet']))->assertJsonValidationErrors('role');
    $this->actingAs($expert)->postJson('/api/v1/utilisateurs', nouvelUtilisateur())->assertCreated();
});

it('empêche de se suspendre, de changer son rôle ou de se supprimer', function () {
    $base = ['name' => $this->admin->name, 'email' => $this->admin->email, 'role' => 'admin_cabinet'];

    $this->actingAs($this->admin)->putJson("/api/v1/utilisateurs/{$this->admin->id}", $base + ['statut' => 'suspendu'])->assertJsonValidationErrors('statut');
    $this->actingAs($this->admin)->putJson("/api/v1/utilisateurs/{$this->admin->id}", ['role' => 'collaborateur'] + $base)->assertJsonValidationErrors('role');
    $this->actingAs($this->admin)->deleteJson("/api/v1/utilisateurs/{$this->admin->id}")->assertJsonValidationErrors('utilisateur');
});

it('suspend un utilisateur, qui ne peut plus se connecter', function () {
    $collab = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);
    $collab->update(['password' => 'motdepasse1']);

    $this->actingAs($this->admin)->putJson("/api/v1/utilisateurs/{$collab->id}", [
        'name' => $collab->name, 'email' => $collab->email, 'role' => 'collaborateur', 'statut' => 'suspendu',
    ])->assertOk()->assertJsonPath('data.statut', 'suspendu');

    auth()->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['email' => $collab->email, 'password' => 'motdepasse1'])->assertStatus(422);
});

it("refuse d'affecter un dossier d'un autre cabinet", function () {
    $autre = dossier(Cabinet::factory()->create());

    $this->actingAs($this->admin)->postJson('/api/v1/utilisateurs', nouvelUtilisateur(['entreprises' => [$autre->id]]))
        ->assertJsonValidationErrors('entreprises.0');
});
