<?php

use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Taches\Actions\RappelerEcheances;
use App\Domains\Taches\Models\Tache;
use Illuminate\Support\Carbon;

/**
 * Phase 12a — tâches (« Mes tâches »), notifications selon les préférences, rappels d'échéance,
 * tâches créées depuis le contrôle général.
 */
beforeEach(function () {
    Carbon::setTestNow('2026-11-18 09:00:00');   // un mercredi
    $this->cabinet = cabinetInitialise();
    $this->dossierA = dossierComplet($this->cabinet, 'D001');
    $this->dossierB = dossierComplet($this->cabinet, 'D002');
    $this->admin = utilisateur(RoleCabinet::AdminCabinet, $this->cabinet);
    $this->collabA = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);
    $this->collabA->entreprisesAffectees()->attach($this->dossierA);
    $this->collabB = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);
    $this->collabB->entreprisesAffectees()->attach($this->dossierB);
    $this->actingAs($this->admin);
});

afterEach(fn () => Carbon::setTestNow());

function nouvelleTache(array $donnees): array
{
    return test()->postJson('/api/v1/taches', $donnees + ['titre' => 'Tâche'])->assertCreated()->json('data');
}

it('LIVRABLE — crée, assigne, commente et termine une tâche avec notifications', function () {
    $t = nouvelleTache(['titre' => 'Préparer la DM de novembre', 'entreprise_id' => $this->dossierA->id, 'assignee_id' => $this->collabA->id, 'echeance' => '2026-11-28', 'priorite' => 'haute']);
    expect($t)->toMatchArray(['statut' => 'ouverte', 'priorite' => 'haute', 'echeance' => '2026-11-28', 'en_retard' => false])
        ->and($t['assignee']['id'])->toBe($this->collabA->id)->and($t['dossier']['code'])->toBe('D001');

    $n = $this->collabA->notifications()->first();
    expect($n->data)->toMatchArray(['categorie' => 'tache_assignee', 'titre' => 'Tâche assignée : Préparer la DM de novembre', 'lien' => "/taches?tache={$t['id']}"]);

    // Le collaborateur commente : l'assigné (lui-même) n'est pas notifié ; l'admin commente : il l'est
    $this->actingAs($this->collabA)->postJson("/api/v1/taches/{$t['id']}/commentaires", ['texte' => 'Il manque le relevé'])->assertOk();
    $this->actingAs($this->admin)->postJson("/api/v1/taches/{$t['id']}/commentaires", ['texte' => 'Relevé déposé'])->assertOk()->assertJsonCount(2, 'data.commentaires');
    expect($this->collabA->notifications()->count())->toBe(2);

    $this->actingAs($this->collabA)->putJson("/api/v1/taches/{$t['id']}", ['statut' => 'terminee'])->assertOk()->assertJsonPath('data.statut', 'terminee');
    expect(Tache::find($t['id'])->terminee_le)->not->toBeNull();
    $this->getJson('/api/v1/taches?vue=mes')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/taches?vue=mes&statut=terminees')->assertJsonCount(1, 'data');
});

it('refuse d’assigner une tâche à quelqu’un qui n’a pas accès au dossier, et cloisonne la visibilité', function () {
    $this->postJson('/api/v1/taches', ['titre' => 'X', 'entreprise_id' => $this->dossierA->id, 'assignee_id' => $this->collabB->id])->assertJsonValidationErrors('assignee_id');
    nouvelleTache(['titre' => 'Dossier A', 'entreprise_id' => $this->dossierA->id, 'assignee_id' => $this->collabA->id]);
    nouvelleTache(['titre' => 'Cabinet', 'assignee_id' => $this->admin->id]);

    $this->actingAs($this->collabB)->getJson('/api/v1/taches?vue=toutes')->assertJsonCount(1, 'data')->assertJsonPath('data.0.titre', 'Cabinet');
    $this->actingAs($this->collabB)->postJson('/api/v1/taches', ['titre' => 'Y', 'entreprise_id' => $this->dossierA->id])->assertJsonValidationErrors('entreprise_id');
});

it('résume « Mes tâches » comme Kompta : ouvertes, en retard, aujourd’hui, cette semaine', function () {
    nouvelleTache(['titre' => 'Retard', 'echeance' => '2026-11-10']);
    nouvelleTache(['titre' => 'Aujourd’hui', 'echeance' => '2026-11-18']);
    nouvelleTache(['titre' => 'Vendredi', 'echeance' => '2026-11-20']);
    nouvelleTache(['titre' => 'Sans échéance']);
    nouvelleTache(['titre' => 'Mois prochain', 'echeance' => '2026-12-15']);

    $r = $this->getJson('/api/v1/taches/resume')->assertOk()->json('data');
    expect($r)->toMatchArray(['ouvertes' => 5, 'en_retard' => 1, 'aujourdhui' => 1, 'cette_semaine' => 2])
        ->and(collect($r['prochaines'])->pluck('titre')->all())->toBe(['Retard', 'Aujourd’hui', 'Vendredi', 'Mois prochain', 'Sans échéance'])
        ->and($r['prochaines'][0]['en_retard'])->toBeTrue();
});

it('rappelle une fois par jour les tâches arrivées à échéance', function () {
    nouvelleTache(['titre' => 'Dû', 'echeance' => '2026-11-18', 'assignee_id' => $this->collabA->id]);
    nouvelleTache(['titre' => 'Plus tard', 'echeance' => '2026-11-30', 'assignee_id' => $this->collabA->id]);
    $avant = $this->collabA->notifications()->count();

    expect(app(RappelerEcheances::class)->executer())->toBe(1)
        ->and(app(RappelerEcheances::class)->executer())->toBe(0);
    expect($this->collabA->notifications()->count())->toBe($avant + 1)
        ->and($this->collabA->notifications()->where('data', 'like', '%tache_echeance%')->first()->data['titre'])->toBe('Tâche à échéance aujourd’hui : Dû');

    Carbon::setTestNow('2026-11-19 09:00:00');
    expect(app(RappelerEcheances::class)->executer())->toBe(1);   // en retard : nouveau rappel le lendemain
    $this->artisan('taches:rappels')->assertSuccessful();
});

it('respecte les préférences de notification de l’utilisateur', function () {
    $p = $this->actingAs($this->collabA)->getJson('/api/v1/notifications/preferences')->assertOk()->json('data');
    expect(collect($p['evenements'])->firstWhere('code', 'tache_assignee'))->toMatchArray(['app' => true, 'email' => true]);

    $this->putJson('/api/v1/notifications/preferences', ['preferences' => ['tache_assignee' => ['app' => false, 'email' => false]]])->assertOk();
    $this->actingAs($this->admin);
    nouvelleTache(['titre' => 'Sans notification', 'entreprise_id' => $this->dossierA->id, 'assignee_id' => $this->collabA->id]);
    expect($this->collabA->notifications()->count())->toBe(0);

    // Un compte client ne règle que les notifications qui le concernent, et n'accède pas aux tâches
    $client = utilisateur(RoleCabinet::Client, $this->cabinet);
    $this->actingAs($client)->getJson('/api/v1/notifications/preferences')->assertOk()->assertJsonCount(1, 'data.evenements')
        ->assertJsonPath('data.evenements.0.code', 'document_rejete');
    $this->getJson('/api/v1/taches')->assertForbidden();
});

it('crée les tâches des anomalies du contrôle général, sans doublon', function () {
    $this->withHeaders(enTetesContexte($this->dossierA));
    saisir($this->dossierA, 'CAI', '2026-03-01', [['607', '50', '0'], ['541', '0', '50']]);   // caisse créditrice + brouillard ancien
    $this->postJson('/api/v1/controle')->assertOk();
    $exercice = enTetesContexte($this->dossierA)['X-Exercice-Id'];

    $r = $this->postJson('/api/v1/taches/depuis-controle', ['entreprise_id' => $this->dossierA->id, 'exercice_id' => $exercice])->assertOk()->json('data');
    expect($r['creees'])->toBe(2)->and($r['existantes'])->toBe(0);
    $caisse = Tache::where('cle_origine', "controle:{$exercice}:caisse_creditrice")->firstOrFail();
    expect($caisse->priorite)->toBe('haute')->and($caisse->titre)->toBe('Contrôle 2026 — Caisse créditrice')
        ->and($caisse->lien)->toBe('/comptabilite/etats/interrogation')->and($caisse->echeance->toDateString())->toBe('2026-11-25');

    expect($this->postJson('/api/v1/taches/depuis-controle', ['entreprise_id' => $this->dossierA->id, 'exercice_id' => $exercice])->json('data'))
        ->toBe(['creees' => 0, 'existantes' => 2]);
});
