<?php

use App\Domains\Accounting\Models\Import;
use App\Domains\Assets\Models\FamilleImmobilisation;
use App\Domains\Assets\Models\Immobilisation;
use App\Domains\Control\Models\JournalErreur;
use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\Exercice;
use App\Domains\Documents\Models\Document;
use Illuminate\Support\Carbon;

/**
 * Phase 11a — contrôle général de l'exercice, suivi des erreurs, filtre des écritures par origine.
 */
beforeEach(function () {
    Carbon::setTestNow('2026-11-20 10:00:00');
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    $this->admin = utilisateur(RoleCabinet::AdminCabinet, $this->cabinet);
    $this->actingAs($this->admin)->withHeaders(enTetesContexte($this->dossier));
    $this->fournisseur = tiersDe($this->dossier, 'fournisseur', 'F1', '401');
    $this->client = tiersDe($this->dossier, 'client', 'C1', '411');
    // Pièce récente et saine
    saisir($this->dossier, 'OD', '2026-11-15', [['607', '100', '0'], ['401', '0', '100', $this->fournisseur]]);
});

afterEach(fn () => Carbon::setTestNow());

function controle(): array
{
    $r = test()->postJson('/api/v1/controle')->assertOk()->json('data.derniere');

    return collect($r['resultats'])->keyBy('code')->all() + ['_execution' => $r];
}

it('déclare conforme un exercice sans anomalie', function () {
    // Montants à décimales dont la somme en virgule flottante n'est pas exacte (0,1 + 0,2)
    saisir($this->dossier, 'OD', '2026-11-16', [['607', '1000.1', '0'], ['43662', '190.2', '0'], ['401', '0', '1190.3', $this->fournisseur]]);

    $r = controle();
    $statuts = collect($r)->except('_execution')->pluck('statut')->unique()->values()->all();

    expect($statuts)->toBe(['ok'])
        ->and($r['_execution'])->toMatchArray(['nb_erreurs' => 0, 'nb_alertes' => 0, 'auteur' => $this->admin->name])
        ->and($r['equilibre']['message'])->toContain('1290.300');
});

it('LIVRABLE — repère les anomalies de l’exercice, avec le détail et le lien de correction', function () {
    saisir($this->dossier, 'CAI', '2026-03-01', [['607', '50', '0'], ['541', '0', '50']]);                       // caisse créditrice, brouillard ancien
    saisir($this->dossier, 'OD', '2026-04-01', [['471', '30', '0'], ['401', '0', '30', $this->fournisseur]]);     // compte d'attente ; 401 non lettré > 90 j
    saisir($this->dossier, 'BQ1', '2026-05-01', [['532', '20', '0'], ['411', '0', '20', $this->client]]);         // client créditeur
    $e1 = saisir($this->dossier, 'OD', '2026-06-01', [['607', '1', '0'], ['401', '0', '1', $this->fournisseur]]);
    $e2 = saisir($this->dossier, 'OD', '2026-06-02', [['607', '1', '0'], ['401', '0', '1', $this->fournisseur]]);
    saisir($this->dossier, 'OD', '2026-06-03', [['607', '1', '0'], ['401', '0', '1', $this->fournisseur]]);
    $e2->delete();                                                                                               // trou de numérotation
    Document::withoutGlobalScopes()->create([
        'cabinet_id' => $this->cabinet->id, 'entreprise_id' => $this->dossier->id, 'numero' => '2026-09-0001', 'annee' => 2026, 'mois' => 9,
        'nom_fichier' => 'ancienne.pdf', 'chemin' => 'x.pdf', 'mime' => 'application/pdf', 'taille' => 10, 'empreinte' => 'abc', 'envoye_le' => '2026-09-01 09:00:00',
    ]);

    $r = controle();

    expect($r['caisse_creditrice'])->toMatchArray(['statut' => 'erreur', 'lien' => '/comptabilite/etats/interrogation'])
        ->and($r['caisse_creditrice']['details'][0]['montant'])->toBe('50.000 C')
        ->and($r['brouillard_ancien']['statut'])->toBe('alerte')
        ->and($r['brouillard_ancien']['message'])->toStartWith('5 écriture(s)')   // les 6 pièces anciennes, moins celle supprimée
        ->and($r['comptes_attente']['details'][0]['libelle'])->toStartWith('471 — ')
        ->and($r['comptes_attente']['details'][0]['montant'])->toBe('30.000 D')
        ->and($r['tiers_soldes_anormaux']['details'][0]['libelle'])->toBe('Client créditeur : Tiers C1')
        ->and($r['lettrage_en_retard']['statut'])->toBe('alerte')
        ->and($r['trous_numerotation']['statut'])->toBe('alerte')
        ->and($r['documents_en_attente']['details'][0]['libelle'])->toBe('2026-09-0001 — ancienne.pdf')
        ->and($r['equilibre']['statut'])->toBe('ok')
        ->and($r['ecritures_desequilibrees']['statut'])->toBe('ok')
        ->and($r['_execution'])->toMatchArray(['nb_erreurs' => 1]);
    expect($e1->exists)->toBeTrue();

    // Historique et export
    $this->getJson('/api/v1/controle')->assertJsonCount(1, 'data.historique')->assertJsonCount(13, 'data.controles');
    $this->get('/api/v1/controle/export?format=xlsx')->assertOk()->assertDownload();
});

it('signale les immobilisations sans dotation et la paie non intégrée', function () {
    $famille = FamilleImmobilisation::withoutGlobalScopes()->where('entreprise_id', $this->dossier->id)->first();
    Immobilisation::withoutGlobalScopes()->create([
        'cabinet_id' => $this->cabinet->id, 'entreprise_id' => $this->dossier->id, 'famille_id' => $famille->id, 'code' => 'IMM1', 'libelle' => 'Ordinateur',
        'date_acquisition' => '2025-06-01', 'date_mise_en_service' => '2025-06-01', 'valeur_origine' => '3000', 'methode' => 'lineaire', 'duree_annees' => 3,
    ]);
    // Bien entièrement amorti avant l'exercice : ignoré
    Immobilisation::withoutGlobalScopes()->create([
        'cabinet_id' => $this->cabinet->id, 'entreprise_id' => $this->dossier->id, 'famille_id' => $famille->id, 'code' => 'IMM0', 'libelle' => 'Ancien',
        'date_acquisition' => '2018-01-01', 'date_mise_en_service' => '2018-01-01', 'valeur_origine' => '1000', 'methode' => 'lineaire', 'duree_annees' => 3,
    ]);

    $r = controle();
    expect($r['dotations_manquantes']['statut'])->toBe('alerte')
        ->and(collect($r['dotations_manquantes']['details'])->pluck('libelle')->all())->toBe(['IMM1 — Ordinateur'])
        ->and($r['paie_non_integree']['statut'])->toBe('ok');
});

it('ne contrôle que l’exercice du contexte', function () {
    $this->getJson('/api/v1/controle')->assertOk()->assertJsonPath('data.derniere', null);
    controle();
    $autre = dossierComplet($this->cabinet, 'D002');
    $this->withHeaders(enTetesContexte($autre))->getJson('/api/v1/controle')->assertJsonPath('data.derniere', null);
});

it('suit les erreurs des traitements automatiques, par dossier accessible', function () {
    $autre = dossierComplet($this->cabinet, 'D002');
    $exercice = Exercice::withoutGlobalScopes()->where('entreprise_id', $this->dossier->id)->first();

    // Un import en erreur est tracé automatiquement
    $import = Import::withoutGlobalScopes()->create([
        'cabinet_id' => $this->cabinet->id, 'entreprise_id' => $this->dossier->id, 'exercice_id' => $exercice->id, 'type' => 'csv',
        'fichier_nom' => 'ecritures.csv', 'fichier_chemin' => 'x.csv', 'mapping' => [], 'statut' => 'analyse',
    ]);
    $import->update(['statut' => 'erreurs', 'nb_erreurs' => 3]);
    JournalErreur::signaler($this->cabinet->id, $autre->id, 'ocr', 'Lecture impossible', 'alerte');

    $r = $this->getJson('/api/v1/erreurs')->assertOk()->json();
    expect($r['meta']['total'])->toBe(2)->and($r['meta']['non_traitees'])->toBe(2)
        ->and(collect($r['data'])->firstWhere('origine', 'import_ecritures'))->toMatchArray([
            'type_message' => 'erreur', 'origine_libelle' => 'Import des écritures', 'lien' => '/comptabilite/import',
            'message' => 'Import « ecritures.csv » contient des lignes en erreur : rien n’a été importé (3 erreur(s)).',
        ]);

    // Un collaborateur ne voit que les dossiers qui lui sont affectés
    $collab = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);
    $collab->entreprisesAffectees()->attach($this->dossier);
    $this->actingAs($collab)->getJson('/api/v1/erreurs')->assertJsonPath('meta.total', 1);

    // Traitement puis effacement de l'historique traité
    $ids = collect($r['data'])->pluck('id')->all();
    $this->actingAs($this->admin)->postJson('/api/v1/erreurs/traiter', ['ids' => $ids, 'statut' => 'traite'])->assertJsonPath('data.modifiees', 2);
    $this->getJson('/api/v1/erreurs?statut=nouveau')->assertJsonPath('meta.total', 0);
    $this->deleteJson('/api/v1/erreurs')->assertJsonPath('data.supprimees', 2);
});

it('filtre les écritures à valider par origine', function () {
    $this->getJson('/api/v1/ecritures?statut=brouillard&source=manuelle')->assertOk()->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/ecritures?statut=brouillard&source=ocr')->assertOk()->assertJsonPath('meta.total', 0);
});
