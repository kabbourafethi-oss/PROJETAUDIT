<?php

use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Documents\Models\TypeDocument;
use App\Domains\Documents\Services\Ocr\LectureOcr;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * Phase 10b — portail client : cloisonnement du rôle client, dépôt et suivi des pièces,
 * notifications du cabinet (envoi) et du client (rejet), indicateurs du tableau de bord.
 */
beforeEach(function () {
    Storage::fake('local');
    app()->instance(LectureOcr::class, new LectureOcr([]));   // pas de lecture OCR dans ces tests
    $this->cabinet = cabinetInitialise();
    $this->dossierA = dossierComplet($this->cabinet, 'D001');
    $this->dossierB = dossierComplet($this->cabinet, 'D002');

    $this->client = utilisateur(RoleCabinet::Client, $this->cabinet);
    $this->client->entreprisesAffectees()->attach($this->dossierA);
    $this->admin = utilisateur(RoleCabinet::AdminCabinet, $this->cabinet);
    $this->collabA = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);
    $this->collabA->entreprisesAffectees()->attach($this->dossierA);
    $this->collabB = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);
    $this->collabB->entreprisesAffectees()->attach($this->dossierB);

    $this->typeId = TypeDocument::withoutGlobalScopes()->where('cabinet_id', $this->cabinet->id)->where('code', 'FACTURE_ACHAT')->value('id');
});

function deposer(int $entrepriseId, array $fichiers): TestResponse
{
    return test()->actingAs(test()->client)->post('/api/v1/portail/documents', [
        'entreprise_id' => $entrepriseId, 'annee' => 2026, 'mois' => 3, 'type_document_id' => test()->typeId, 'fichiers' => $fichiers,
    ], ['Accept' => 'application/json']);
}

function fichierPdf(string $nom): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nom, "%PDF-1.4\n% {$nom}\n%%EOF");
}

it('cloisonne le compte client : portail, notifications et authentification seulement', function () {
    $this->actingAs($this->client);

    $this->getJson('/api/v1/auth/me')->assertOk();
    $this->getJson('/api/v1/notifications')->assertOk();
    $this->getJson('/api/v1/portail/dossiers')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'D001');

    $enTetes = enTetesContexte($this->dossierA);
    foreach (['/api/v1/entreprises', '/api/v1/ecritures', '/api/v1/documents?annee=2026', '/api/v1/paie/salaries', '/api/v1/dm/declarations?annee=2026', '/api/v1/dashboard/kpis', '/api/v1/utilisateurs'] as $url) {
        $this->withHeaders($enTetes)->getJson($url)->assertForbidden();
    }
    $this->withHeaders($enTetes)->postJson('/api/v1/ecritures', [])->assertForbidden();
});

it('LIVRABLE — le client dépose ses pièces et le cabinet du dossier est notifié', function () {
    $r = deposer($this->dossierA->id, [fichierPdf('f1.pdf'), fichierPdf('f2.pdf')])->assertCreated()->json('data');
    expect(collect($r['documents'])->pluck('numero')->all())->toBe(['2026-03-0001', '2026-03-0002'])
        ->and($r['documents'][0])->toMatchArray(['statut' => 'envoye', 'type' => 'Facture achat', 'retirable' => true]);

    // Notifiés : l'administrateur et le collaborateur du dossier ; ni le collaborateur d'un autre dossier, ni le client
    expect($this->admin->notifications()->count())->toBe(1)
        ->and($this->collabA->notifications()->count())->toBe(1)
        ->and($this->collabB->notifications()->count())->toBe(0)
        ->and($this->client->notifications()->count())->toBe(0);

    $n = $this->actingAs($this->collabA)->getJson('/api/v1/notifications')->assertOk()->json('data');
    expect($n['non_lues'])->toBe(1)
        ->and($n['notifications'][0])->toMatchArray(['categorie' => 'documents_envoyes', 'lue' => false, 'entreprise_id' => $this->dossierA->id])
        ->and($n['notifications'][0]['message'])->toContain('2026-03-0001');
    $this->postJson("/api/v1/notifications/{$n['notifications'][0]['id']}/lire")->assertJsonPath('data.non_lues', 0);

    // Le cabinet voit les pièces dans la validation des documents, avec l'expéditeur
    $this->actingAs($this->collabA)->withHeaders(enTetesContexte($this->dossierA))
        ->getJson('/api/v1/documents?annee=2026&mois=3')->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.envoye_par', $this->client->name);

    // Le portail compte les pièces par statut
    $this->actingAs($this->client)->getJson('/api/v1/portail/dossiers')->assertJsonPath('data.0.pieces.envoye', 2);
});

it('refuse un dossier non affecté et ne montre au client que ses propres pièces', function () {
    deposer($this->dossierB->id, [fichierPdf('x.pdf')])->assertJsonValidationErrors('entreprise_id');

    deposer($this->dossierA->id, [fichierPdf('client.pdf')])->assertCreated();
    // Une pièce déposée par le cabinet n'apparaît pas dans le portail
    $this->actingAs($this->collabA)->withHeaders(enTetesContexte($this->dossierA))->post('/api/v1/documents', [
        'annee' => 2026, 'mois' => 3, 'type_document_id' => $this->typeId, 'fichiers' => [fichierPdf('cabinet.pdf')],
    ], ['Accept' => 'application/json'])->assertCreated();

    $docs = $this->actingAs($this->client)->getJson("/api/v1/portail/documents?entreprise_id={$this->dossierA->id}")->assertOk()->json('data');
    expect(collect($docs)->pluck('nom_fichier')->all())->toBe(['client.pdf']);
    $this->getJson("/api/v1/portail/documents?entreprise_id={$this->dossierB->id}")->assertJsonValidationErrors('entreprise_id');
    $this->get("/api/v1/portail/documents/{$docs[0]['id']}/fichier")->assertOk();
});

it('laisse retirer une pièce tant que le cabinet ne l’a pas prise en charge', function () {
    [$a, $b] = deposer($this->dossierA->id, [fichierPdf('a.pdf'), fichierPdf('b.pdf')])->json('data.documents');

    $this->actingAs($this->client)->deleteJson("/api/v1/portail/documents/{$a['id']}")->assertNoContent();

    // Le cabinet ouvre le traitement de b : il passe « en traitement », le client ne peut plus le retirer
    $this->actingAs($this->collabA)->withHeaders(enTetesContexte($this->dossierA))->getJson("/api/v1/documents/{$b['id']}/proposition")->assertOk();
    $this->actingAs($this->client)->deleteJson("/api/v1/portail/documents/{$b['id']}")->assertJsonValidationErrors('document');
    $this->getJson("/api/v1/portail/documents?entreprise_id={$this->dossierA->id}")->assertJsonPath('data.0.statut', 'en_traitement')->assertJsonPath('data.0.retirable', false);
});

it('prévient le client du rejet de sa pièce, avec le motif', function () {
    $doc = deposer($this->dossierA->id, [fichierPdf('flou.pdf')])->json('data.documents.0');

    $this->actingAs($this->collabA)->withHeaders(enTetesContexte($this->dossierA))
        ->putJson("/api/v1/documents/{$doc['id']}", ['statut' => 'rejete', 'motif_rejet' => 'Pièce illisible, merci de la renvoyer'])->assertOk();

    $n = $this->actingAs($this->client)->getJson('/api/v1/notifications')->json('data');
    expect($n['non_lues'])->toBe(1)
        ->and($n['notifications'][0])->toMatchArray(['categorie' => 'document_rejete', 'titre' => 'Pièce 2026-03-0001 rejetée'])
        ->and($n['notifications'][0]['message'])->toContain('Pièce illisible');
    $this->getJson("/api/v1/portail/documents?entreprise_id={$this->dossierA->id}")
        ->assertJsonPath('data.0.statut', 'rejete')->assertJsonPath('data.0.motif_rejet', 'Pièce illisible, merci de la renvoyer');
    $this->postJson('/api/v1/notifications/tout-lire')->assertJsonPath('data.non_lues', 0);
});

it('alimente le tableau de bord : pièces à traiter et documents envoyés par client', function () {
    deposer($this->dossierA->id, [fichierPdf('a.pdf'), fichierPdf('b.pdf')]);

    $this->actingAs($this->admin);
    $this->getJson('/api/v1/dashboard/kpis')->assertOk()
        ->assertJsonPath('data.pieces_a_traiter', ['disponible' => true, 'total' => 2, 'dossiers' => 1]);
    $this->getJson('/api/v1/dashboard/documents-clients?periode=exercice')->assertOk()
        ->assertJsonPath('data.0.entreprise', $this->dossierA->raison_sociale)->assertJsonPath('data.0.envoyes', 2)->assertJsonPath('data.0.a_traiter', 2);

    // Le collaborateur de l'autre dossier ne voit pas ces pièces
    $this->actingAs($this->collabB)->getJson('/api/v1/dashboard/documents-clients')->assertJsonCount(0, 'data');
});
