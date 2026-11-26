<?php

use App\Domains\Accounting\Actions\EnregistrerEcriture;
use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Accounting\Models\Tiers;
use App\Domains\Core\Actions\CreerDossier;
use App\Domains\Core\Actions\InitialiserCabinet;
use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\Cabinet;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\Exercice;
use App\Domains\Core\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => $this->seed(RolesSeeder::class))
    ->in('Feature');

/** Crée un utilisateur avec un rôle dans un cabinet (nouveau si non fourni). */
function utilisateur(RoleCabinet $role = RoleCabinet::AdminCabinet, ?Cabinet $cabinet = null): User
{
    return User::factory()
        ->for($cabinet ?? Cabinet::factory()->create())
        ->role($role->value)
        ->create();
}

/** Cabinet avec ses référentiels et modèles par défaut. */
function cabinetInitialise(): Cabinet
{
    $cabinet = Cabinet::factory()->create();
    app(InitialiserCabinet::class)->executer($cabinet);

    return $cabinet;
}

/** Dossier complet créé à partir des modèles (exercice 2026 + plan + journaux). */
function dossierComplet(Cabinet $cabinet, string $code = 'D001'): Entreprise
{
    return app(CreerDossier::class)->executer(
        $cabinet,
        ['code' => $code, 'raison_sociale' => "Société {$code}", 'regime_fiscal' => 'reel'],
        ['code' => '2026', 'date_debut' => '2026-01-01', 'date_fin' => '2026-12-31'],
    );
}

/** En-têtes de contexte pour un dossier (exercice le plus récent). */
function enTetesContexte(Entreprise $entreprise): array
{
    $exercice = Exercice::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->latest('date_debut')->first();

    return ['X-Entreprise-Id' => $entreprise->id, 'X-Exercice-Id' => $exercice?->id];
}

/** Id d'un compte du dossier par numéro. */
function compteId(Entreprise $e, string $numero): int
{
    return (int) Compte::withoutGlobalScopes()->where('entreprise_id', $e->id)->where('numero', $numero)->value('id');
}

/** Id d'un journal du dossier par code. */
function journalId(Entreprise $e, string $code): int
{
    return (int) Journal::withoutGlobalScopes()->where('entreprise_id', $e->id)->where('code', $code)->value('id');
}

/**
 * Données d'écriture prêtes à poster : lignes [numéro, débit, crédit, tiers_id?].
 *
 * @param  list<array{0: string, 1: string, 2: string, 3?: int|null}>  $lignes
 */
function ecritureDonnees(Entreprise $e, string $journal, string $date, array $lignes, string $libelle = 'Pièce test'): array
{
    return [
        'journal_id' => journalId($e, $journal),
        'date' => $date,
        'libelle' => $libelle,
        'reference' => 'DOC-'.$date,
        'lignes' => array_map(fn ($l) => [
            'compte_id' => compteId($e, $l[0]), 'debit' => $l[1], 'credit' => $l[2], 'tiers_id' => $l[3] ?? null,
        ], $lignes),
    ];
}

/** Enregistre directement une écriture (brouillard) via l'action métier. */
function saisir(Entreprise $e, string $journal, string $date, array $lignes): Ecriture
{
    $exercice = Exercice::withoutGlobalScopes()->where('entreprise_id', $e->id)->latest('date_debut')->first();

    return app(EnregistrerEcriture::class)->executer($exercice, ecritureDonnees($e, $journal, $date, $lignes));
}

/** Crée un tiers dans le dossier sur le compte collectif donné. */
function tiersDe(Entreprise $e, string $type, string $code, string $compte): int
{
    return Tiers::withoutGlobalScopes()->create([
        'cabinet_id' => $e->cabinet_id, 'entreprise_id' => $e->id, 'type' => $type,
        'code' => $code, 'nom' => "Tiers {$code}", 'compte_id' => compteId($e, $compte),
    ])->id;
}

/** Crée une entreprise avec un exercice 2026 dans le cabinet donné. */
function dossier(Cabinet $cabinet): Entreprise
{
    $entreprise = Entreprise::factory()->for($cabinet)->create();
    Exercice::factory()->annee(2026)->create([
        'entreprise_id' => $entreprise->id,
        'cabinet_id' => $cabinet->id,
    ]);

    return $entreprise;
}
