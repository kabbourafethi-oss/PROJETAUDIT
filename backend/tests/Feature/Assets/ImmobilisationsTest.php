<?php

use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Assets\Models\Dotation;
use App\Domains\Assets\Models\FamilleImmobilisation;
use App\Domains\Assets\Models\Immobilisation;
use App\Domains\Core\Actions\CreerExercice;
use App\Domains\Core\Enums\RoleCabinet;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    app(CreerExercice::class)->executer($this->dossier, '2027', Carbon::parse('2027-01-01'), Carbon::parse('2027-12-31'));
    $this->actingAs(utilisateur(RoleCabinet::AdminCabinet, $this->cabinet))->withHeaders(enTetesContexte($this->dossier));
    // enTetesContexte prend le dernier exercice : on revient sur 2026
    $this->withHeaders(['X-Exercice-Id' => $this->dossier->exercices()->where('code', '2026')->value('id')]);
    $this->famille = fn (string $code) => FamilleImmobilisation::where('code', $code)->value('id');
});

function immo(array $p = []): array
{
    return test()->postJson('/api/v1/immobilisations', array_merge([
        'famille_id' => (test()->famille)('TRANSPORT'), 'code' => 'VEH-1', 'libelle' => 'Véhicule',
        'date_acquisition' => '2026-07-01', 'date_mise_en_service' => '2026-07-01', 'valeur_origine' => '12000',
    ], $p))->assertCreated()->json('data');
}

function plan(int $id): array
{
    return collect(test()->getJson("/api/v1/immobilisations/{$id}")->assertOk()->json('data.plan'))->mapWithKeys(fn ($l) => [$l['exercice'] => $l['dotation']])->all();
}

it('copie les familles d’immobilisation du cabinet dans le dossier', function () {
    expect(FamilleImmobilisation::where('entreprise_id', $this->dossier->id)->pluck('code')->sort()->values()->all())
        ->toBe(['CONSTR', 'INFO', 'LOGICIEL', 'MAT_IND', 'MOBILIER', 'TRANSPORT']);
});

it('calcule un plan linéaire au prorata temporis (jours)', function () {
    $i = immo();   // 12 000, 5 ans, mise en service 01/07/2026

    expect(plan($i['id']))->toBe([
        '2026' => '1209.863',   // 12 000 × 20 % × 184 / 365
        '2027' => '2400.000', '2028' => '2400.000', '2029' => '2400.000', '2030' => '2400.000',
        '2031' => '1190.137',   // solde exact de la valeur d'origine
    ]);
});

it('calcule un plan dégressif avec bascule en linéaire', function () {
    $i = immo(['methode' => 'degressif', 'date_acquisition' => '2026-04-15', 'date_mise_en_service' => '2026-04-15', 'valeur_origine' => '10000']);
    // 5 ans → coefficient 2 → 40 % ; 1re année : 9 mois (avril inclus)

    expect(plan($i['id']))->toBe(['2026' => '3000.000', '2027' => '2800.000', '2028' => '1680.000', '2029' => '1260.000', '2030' => '1260.000']);
});

it('refuse le dégressif sans coefficient pour la durée', function () {
    $this->postJson('/api/v1/immobilisations', [
        'famille_id' => ($this->famille)('INFO'), 'code' => 'X', 'libelle' => 'X', 'date_acquisition' => '2026-01-01',
        'date_mise_en_service' => '2026-01-01', 'valeur_origine' => '100', 'methode' => 'degressif', 'duree_annees' => 2,
    ])->assertJsonValidationErrors('methode');
});

it('comptabilise les dotations sans doublon, au mois puis à l’année', function () {
    $i = immo();

    // Fin septembre : dotation 2026 (1 209,863) × 92 jours / 184 jours d'utilisation
    $sept = $this->postJson('/api/v1/dotations', ['jusqu_au' => '2026-09-30'])->assertOk()->json('data');
    expect($sept['immobilisations'])->toBe(1)->and($sept['montant'])->toBe('604.932');   // 1 209,863 × 92/184 jours

    $this->postJson('/api/v1/dotations', ['jusqu_au' => '2026-09-30'])->assertJsonPath('data.immobilisations', 0);   // idempotent

    $annee = $this->postJson('/api/v1/dotations', ['jusqu_au' => '2026-12-31'])->json('data');
    expect($annee['montant'])->toBe('604.931');
    expect(Dotation::where('immobilisation_id', $i['id'])->sum('montant'))->toEqual(1209.863);

    // Écriture : débit 681, crédit 2824, au brouillard
    $e = Ecriture::with('lignes.compte')->find($annee['ecriture_id']);
    expect($e->statut->value)->toBe('brouillard')
        ->and($e->lignes->map(fn ($l) => [$l->compte->numero, $l->debit, $l->credit])->all())->toBe([['681', '604.931', '0.000'], ['2824', '0.000', '604.931']]);

    // Supprimer le brouillard annule la dotation correspondante
    $this->deleteJson("/api/v1/ecritures/{$e->id}")->assertNoContent();
    expect(Dotation::where('ecriture_id', $e->id)->count())->toBe(0);
});

it('cède une immobilisation : dotation complémentaire et moins-value', function () {
    $i = immo();
    $this->postJson('/api/v1/dotations', ['jusqu_au' => '2026-12-31']);
    $this->withHeaders(['X-Exercice-Id' => $this->dossier->exercices()->where('code', '2027')->value('id')]);

    $r = $this->postJson("/api/v1/immobilisations/{$i['id']}/ceder", [
        'date_cession' => '2027-06-30', 'prix_cession' => '8000', 'compte_contrepartie_id' => compteId($this->dossier, '532'),
    ])->assertOk()->json('data');

    // Cumul : 1 209,863 + 2 400 × 181/365 (1 190,137) = 2 400 ; VNC 9 600 ; moins-value 1 600
    expect($r)->toMatchArray(['cumul' => '2400.000', 'vnc' => '9600.000', 'resultat' => '-1600.000']);

    $sortie = Ecriture::with('lignes.compte')->find($r['ecriture_id']);
    expect($sortie->lignes->map(fn ($l) => [$l->compte->numero, $l->debit, $l->credit])->all())->toBe([
        ['2824', '2400.000', '0.000'], ['532', '8000.000', '0.000'], ['224', '0.000', '12000.000'], ['634', '1600.000', '0.000'],
    ]);
    expect(plan($i['id']))->toBe(['2026' => '1209.863', '2027' => '1190.137']);   // plus rien après la cession

    // Annulation possible tant que l'écriture de cession est au brouillard
    $this->deleteJson("/api/v1/immobilisations/{$i['id']}/cession")->assertNoContent();
    expect(Immobilisation::find($i['id'])->date_cession)->toBeNull();
});

it('produit le tableau des immobilisations et l’exporte', function () {
    immo();
    immo(['code' => 'INF-1', 'famille_id' => ($this->famille)('INFO'), 'valeur_origine' => '3650', 'date_acquisition' => '2026-01-01', 'date_mise_en_service' => '2026-01-01']);

    $t = $this->getJson('/api/v1/immobilisations-tableau')->assertOk()->json('data');
    expect($t['totaux'])->toMatchArray(['valeur_origine' => '15650.000', 'dotation' => '2426.530', 'anterieurs' => '0.000'])
        ->and($t['familles'])->toHaveCount(2);   // 1 209,863 + 3 650/3 (1 216,667)

    $this->get('/api/v1/immobilisations-tableau?format=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('fige la base de calcul une fois des dotations comptabilisées', function () {
    $i = immo();
    $this->postJson('/api/v1/dotations', ['jusqu_au' => '2026-12-31']);

    $this->putJson("/api/v1/immobilisations/{$i['id']}", ['libelle' => 'Véhicule renommé', 'valeur_origine' => '99999'])->assertOk();
    expect(Immobilisation::find($i['id']))->libelle->toBe('Véhicule renommé')->valeur_origine->toBe('12000.000');

    $this->deleteJson("/api/v1/immobilisations/{$i['id']}")->assertJsonValidationErrors('immobilisation');
});
