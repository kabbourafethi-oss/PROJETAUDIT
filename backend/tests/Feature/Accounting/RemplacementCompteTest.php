<?php

use App\Domains\Accounting\Actions\ValiderEcritures;
use App\Domains\Accounting\Models\LigneEcriture;
use App\Domains\Core\Enums\RoleCabinet;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    $this->user = utilisateur(RoleCabinet::AdminCabinet, $this->cabinet);
    $this->actingAs($this->user)->withHeaders(enTetesContexte($this->dossier));

    $this->brouillard = saisir($this->dossier, 'OD', '2026-03-10', [['606', '100', '0'], ['401', '0', '100', tiersDe($this->dossier, 'fournisseur', 'F1', '401')]]);
    $valide = saisir($this->dossier, 'OD', '2026-03-12', [['606', '50', '0'], ['541', '0', '50']]);
    app(ValiderEcritures::class)->executer($this->dossier->id, [$valide->id], $this->user->id);
    saisir($this->dossier, 'OD', '2026-05-01', [['606', '70', '0'], ['541', '0', '70']]);   // hors période

    $this->params = ['ancien_compte_id' => compteId($this->dossier, '606'), 'nouveau_compte_id' => compteId($this->dossier, '602'), 'du' => '2026-03-01', 'au' => '2026-03-31'];
});

it('prévisualise sans rien modifier', function () {
    $this->postJson('/api/v1/remplacement-compte/apercu', $this->params)
        ->assertOk()
        ->assertJsonPath('data.modifiables', 1)
        ->assertJsonPath('data.validees', 1)
        ->assertJsonCount(2, 'data.lignes');

    expect(LigneEcriture::where('compte_id', $this->params['ancien_compte_id'])->count())->toBe(3);
});

it('remplace uniquement les lignes au brouillard de la période et trace l’opération', function () {
    $this->postJson('/api/v1/remplacement-compte', $this->params)->assertOk()->assertJsonPath('data.lignes_modifiees', 1);

    expect(LigneEcriture::where('compte_id', $this->params['nouveau_compte_id'])->pluck('ecriture_id')->all())->toBe([$this->brouillard->id])
        ->and(LigneEcriture::where('compte_id', $this->params['ancien_compte_id'])->count())->toBe(2)
        ->and(Activity::where('log_name', 'remplacement_compte')->count())->toBe(1);
});

it('refuse un compte de destination collectif ou identique', function () {
    $this->postJson('/api/v1/remplacement-compte', ['nouveau_compte_id' => compteId($this->dossier, '411')] + $this->params)->assertJsonValidationErrors('nouveau_compte_id');
    $this->postJson('/api/v1/remplacement-compte', ['nouveau_compte_id' => $this->params['ancien_compte_id']] + $this->params)->assertJsonValidationErrors('nouveau_compte_id');
});
