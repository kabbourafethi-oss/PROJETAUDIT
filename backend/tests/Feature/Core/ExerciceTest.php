<?php

use App\Domains\Core\Actions\CreerExercice;
use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\Exercice;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    $this->actingAs(utilisateur(RoleCabinet::AdminCabinet, $this->cabinet));
});

it("crée l'exercice suivant et le chaîne au précédent", function () {
    $id = $this->postJson("/api/v1/entreprises/{$this->dossier->id}/exercices", [
        'code' => '2027', 'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31',
    ])->assertCreated()->json('data.id');

    $exercice = Exercice::findOrFail($id);
    expect($exercice->precedent?->code)->toBe('2026')
        ->and($exercice->periodes()->count())->toBe(12);
});

it('refuse un exercice qui chevauche un exercice existant', function () {
    $this->postJson("/api/v1/entreprises/{$this->dossier->id}/exercices", [
        'code' => '2026B', 'date_debut' => '2026-07-01', 'date_fin' => '2027-06-30',
    ])->assertJsonValidationErrors('date_debut');
});

it('refuse un exercice de plus de 24 mois', function () {
    $this->postJson("/api/v1/entreprises/{$this->dossier->id}/exercices", [
        'code' => 'LONG', 'date_debut' => '2027-01-01', 'date_fin' => '2029-01-31',
    ])->assertJsonValidationErrors('date_fin');
});

it('découpe un exercice décalé en périodes partielles', function () {
    $exercice = app(CreerExercice::class)->executer($this->dossier, '2027', Carbon::parse('2027-03-15'), Carbon::parse('2027-12-31'));
    $periodes = $exercice->periodes;

    expect($periodes)->toHaveCount(10)
        ->and($periodes->first()->date_debut->toDateString())->toBe('2027-03-15')
        ->and($periodes->first()->date_fin->toDateString())->toBe('2027-03-31')
        ->and($periodes->last()->date_fin->toDateString())->toBe('2027-12-31');
});

it("liste les périodes d'un exercice", function () {
    $exercice = $this->dossier->exercices()->first();

    $this->getJson("/api/v1/exercices/{$exercice->id}/periodes")
        ->assertOk()
        ->assertJsonCount(12, 'data')
        ->assertJsonPath('data.1.date_debut', '2026-02-01')
        ->assertJsonPath('data.1.date_fin', '2026-02-28');
});

it('supprime le dernier exercice mais pas celui qui a un suivant', function () {
    $suivant = app(CreerExercice::class)->executer($this->dossier, '2027', Carbon::parse('2027-01-01'), Carbon::parse('2027-12-31'));
    $premier = $this->dossier->exercices()->where('code', '2026')->first();

    $this->deleteJson("/api/v1/exercices/{$premier->id}")->assertJsonValidationErrors('exercice');
    $this->deleteJson("/api/v1/exercices/{$suivant->id}")->assertNoContent();
});
