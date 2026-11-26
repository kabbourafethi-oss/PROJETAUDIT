<?php

use App\Domains\Core\Models\Cabinet;
use App\Domains\Core\Models\User;
use Illuminate\Support\Facades\RateLimiter;

it('connecte un utilisateur actif et renvoie son profil', function () {
    $user = utilisateur();

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonPath('data.cabinet.id', $user->cabinet_id)
        ->assertJsonPath('data.roles.0', 'admin_cabinet');

    expect($user->fresh()->dernier_login_at)->not->toBeNull();
});

it('refuse un mauvais mot de passe', function () {
    $user = utilisateur();

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'faux'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('email');
});

it('refuse un compte suspendu', function () {
    $user = User::factory()->for(Cabinet::factory())->suspendu()->create();

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
        ->assertStatus(422);

    $this->assertGuest('web');
});

it('bloque après 5 tentatives échouées', function () {
    RateLimiter::clear('login:x@y.test|127.0.0.1');
    $user = utilisateur();

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'faux']);
    }

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
        ->assertStatus(429);
});

it('exige une authentification pour /me', function () {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('déconnecte l’utilisateur', function () {
    $this->actingAs(utilisateur())
        ->postJson('/api/v1/auth/logout')
        ->assertOk();

    $this->assertGuest('web');
});
