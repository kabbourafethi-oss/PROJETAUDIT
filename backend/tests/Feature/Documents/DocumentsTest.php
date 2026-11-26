<?php

use App\Domains\Accounting\Actions\ValiderEcritures;
use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Tiers;
use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Documents\Models\Document;
use App\Domains\Documents\Models\TypeDocument;
use App\Domains\Documents\Services\AnalyseurPiece;
use App\Domains\Documents\Services\Ocr\LectureOcr;
use App\Domains\Documents\Services\Ocr\MoteurOcr;
use App\Domains\Documents\Services\Ocr\PdfTexte;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Phase 10a — documents comptables : classeur, envoi, lecture OCR locale, proposition d'écriture,
 * lien avec les écritures et statuts, rejet, doublons, archive.
 */
const FACTURE_TEXTE = <<<'TXT'
    SOCIETE ALPHA DISTRIBUTION SARL
    MF : 1234567A/B/M/000
    Rue de Marseille, Tunis
    FACTURE N° FA-2026-0042
    Date : 12/03/2026
    Client : Notre dossier
    Désignation                Qté     PU HT      Total HT
    Papier A4                  10      100,000    1 000,000
    Total HT                                     1 000,000
    TVA 19 %                                       190,000
    Timbre fiscal                                    1,000
    Total TTC                                    1 191,000
    TXT;

/** Moteur OCR de test : renvoie un texte fixe pour les PDF. */
function moteurFactice(string $texte): void
{
    app()->instance(LectureOcr::class, new LectureOcr([new class($texte) implements MoteurOcr
    {
        public function __construct(private string $texte) {}

        public function nom(): string
        {
            return 'factice';
        }

        public function accepte(string $mime): bool
        {
            return $mime === 'application/pdf';
        }

        public function lire(string $cheminAbsolu): ?string
        {
            return $this->texte;
        }
    }]));
}

function pdf(string $nom, string $contenu = 'contenu'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nom, "%PDF-1.4\n% {$contenu}\n%%EOF");
}

function envoyer(array $fichiers, string $type = 'FACTURE_ACHAT', int $mois = 3): array
{
    $typeId = TypeDocument::withoutGlobalScopes()->where('cabinet_id', test()->cabinet->id)->where('code', $type)->value('id');

    return test()->post('/api/v1/documents', ['annee' => 2026, 'mois' => $mois, 'type_document_id' => $typeId, 'fichiers' => $fichiers], ['Accept' => 'application/json'])
        ->assertCreated()->json('data');
}

beforeEach(function () {
    Storage::fake('local');
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    $this->user = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);
    $this->user->entreprisesAffectees()->attach($this->dossier);
    $this->actingAs($this->user)->withHeaders(enTetesContexte($this->dossier));
    $this->fournisseur = Tiers::withoutGlobalScopes()->findOrFail(tiersDe($this->dossier, 'fournisseur', 'F1', '401'));
    $this->fournisseur->update(['matricule_fiscal' => '1234567ABM000']);
    moteurFactice(FACTURE_TEXTE);
});

it('installe le classeur Kompta : 6 familles et 18 types', function () {
    $c = $this->getJson('/api/v1/classeur')->assertOk()->json('data');

    expect(collect($c['familles'])->pluck('libelle')->all())->toBe(['Achat', 'Vente', 'Banque', 'Caisse', 'Opération diverse', 'Autres'])
        ->and(collect($c['familles'][0]['types'])->pluck('code')->sort()->values()->all())->toBe(['AVOIR_ACHAT', 'DOSSIER_IMPORT', 'FACTURE_ACHAT'])
        ->and(collect($c['familles'])->sum(fn ($f) => count($f['types'])))->toBe(18)
        ->and($c['statuts']['a_comptabiliser'])->toBe('À comptabiliser');
});

it('lit les champs d’une facture (date, numéro, matricule fiscal, montants)', function () {
    $d = (new AnalyseurPiece)->analyser(FACTURE_TEXTE);

    expect($d)->toMatchArray([
        'date' => '2026-03-12', 'numero' => 'FA-2026-0042', 'matricules' => ['1234567A/B/M/000'],
        'ht' => '1000.000', 'tva' => '190.000', 'timbre' => '1.000', 'ttc' => '1191.000', 'coherent' => true,
    ])
        ->and(AnalyseurPiece::nombre('1.234,567')?->__toString())->toBe('1234.567')
        ->and(AnalyseurPiece::nombre('1234.567')?->__toString())->toBe('1234.567')
        ->and(AnalyseurPiece::nombre('12 345')?->__toString())->toBe('12345.000');
});

it('LIVRABLE — envoie une facture, la lit et propose l’écriture d’achat', function () {
    $r = envoyer([pdf('facture-alpha.pdf')]);
    $doc = $r['documents'][0];

    expect($doc)->toMatchArray(['numero' => '2026-03-0001', 'statut' => 'envoye', 'statut_ocr' => 'termine', 'statut_ecriture' => 'non_genere', 'date_piece' => '2026-03-12'])
        ->and($doc['donnees_ocr']['tiers_id'])->toBe($this->fournisseur->id)
        ->and($doc['type']['famille'])->toBe('Achat');

    $p = $this->getJson("/api/v1/documents/{$doc['id']}/proposition")->assertOk()->json('data');
    $lignes = collect($p['lignes'])->map(fn ($l) => [compteNumero($l['compte_id']), $l['debit'], $l['credit'], $l['tiers_id']])->all();

    expect($p['journal_id'])->toBe(journalId($this->dossier, 'ACH'))
        ->and($p['date'])->toBe('2026-03-12')
        ->and($p['reference'])->toBe('FA-2026-0042')
        ->and($p['avertissements'])->toBe([])
        ->and($lignes)->toBe([
            ['607', '1001.000', '0.000', null],      // HT + timbre (charge)
            ['43662', '190.000', '0.000', null],
            ['401', '0.000', '1191.000', $this->fournisseur->id],
        ]);
    // Ouvrir le traitement passe le document « en traitement »
    expect(Document::find($doc['id'])->statut->value)->toBe('en_traitement');
});

it('rattache l’écriture au document et suit son statut d’écriture', function () {
    $doc = envoyer([pdf('facture.pdf')])['documents'][0];
    $p = $this->getJson("/api/v1/documents/{$doc['id']}/proposition")->json('data');

    $ecriture = $this->postJson('/api/v1/ecritures', [
        'journal_id' => $p['journal_id'], 'date' => $p['date'], 'libelle' => $p['libelle'], 'reference' => $p['reference'],
        'document_id' => $doc['id'], 'lignes' => $p['lignes'],
    ])->assertCreated()->json('data');

    $this->getJson("/api/v1/documents/{$doc['id']}")->assertJsonPath('data.statut', 'comptabilise')->assertJsonPath('data.statut_ecriture', 'a_valider');

    app(ValiderEcritures::class)->executer($this->dossier->id, [$ecriture['id']], $this->user->id);
    $this->getJson("/api/v1/documents/{$doc['id']}")->assertJsonPath('data.statut_ecriture', 'genere');
    $this->getJson('/api/v1/documents?annee=2026&mois=3&statut_ecriture=genere')->assertJsonPath('meta.total', 1);

    // Un document qui justifie une écriture ne peut être ni supprimé ni rejeté
    $this->deleteJson("/api/v1/documents/{$doc['id']}")->assertJsonValidationErrors('document');
    $this->putJson("/api/v1/documents/{$doc['id']}", ['statut' => 'rejete', 'motif_rejet' => 'Illisible'])->assertJsonValidationErrors('statut');
});

it('revient à « à comptabiliser » quand l’écriture au brouillard est supprimée', function () {
    $doc = envoyer([pdf('facture.pdf')])['documents'][0];
    $p = $this->getJson("/api/v1/documents/{$doc['id']}/proposition")->json('data');
    $e = $this->postJson('/api/v1/ecritures', ['journal_id' => $p['journal_id'], 'date' => $p['date'], 'libelle' => 'x', 'reference' => 'R1', 'document_id' => $doc['id'], 'lignes' => $p['lignes']])->json('data');

    $this->deleteJson("/api/v1/ecritures/{$e['id']}")->assertSuccessful();
    $this->getJson("/api/v1/documents/{$doc['id']}")->assertJsonPath('data.statut', 'a_comptabiliser')->assertJsonPath('data.statut_ecriture', 'non_genere');
});

it('signale les doublons, numérote par mois et filtre la liste', function () {
    $r = envoyer([pdf('a.pdf', 'A'), pdf('b.pdf', 'B'), pdf('a-bis.pdf', 'A')]);
    expect(collect($r['documents'])->pluck('numero')->all())->toBe(['2026-03-0001', '2026-03-0002'])
        ->and($r['doublons'])->toBe([['fichier' => 'a-bis.pdf', 'numero' => '2026-03-0001']]);

    envoyer([pdf('c.pdf', 'C')], 'FACTURE_VENTE', 4);
    $this->getJson('/api/v1/documents?annee=2026&mois=3')->assertJsonPath('meta.total', 2);
    $this->getJson('/api/v1/documents?periode=exercice')->assertJsonPath('meta.total', 3);
    $this->getJson('/api/v1/documents?periode=exercice&contenu=ALPHA')->assertJsonPath('meta.total', 3);
    $vente = $this->getJson('/api/v1/classeur')->json('data.familles.1.id');
    $this->getJson("/api/v1/documents?periode=exercice&famille_id={$vente}")->assertJsonPath('data.0.numero', '2026-04-0001');
});

it('rejette un document avec motif, puis refuse de l’utiliser comme justificatif', function () {
    $doc = envoyer([pdf('flou.pdf')])['documents'][0];
    $this->putJson("/api/v1/documents/{$doc['id']}", ['statut' => 'rejete'])->assertJsonValidationErrors('motif_rejet');
    $this->putJson("/api/v1/documents/{$doc['id']}", ['statut' => 'rejete', 'motif_rejet' => 'Pièce illisible'])->assertOk()->assertJsonPath('data.statut', 'rejete');

    $this->postJson('/api/v1/ecritures', ecritureDonnees($this->dossier, 'OD', '2026-03-12', [['607', '10', '0'], ['401', '0', '10', $this->fournisseur->id]]) + ['document_id' => $doc['id']])
        ->assertJsonValidationErrors('document_id');
});

it('sert le fichier, l’archive du mois, et isole les dossiers', function () {
    $doc = envoyer([pdf('facture.pdf')])['documents'][0];
    $this->get("/api/v1/documents/{$doc['id']}/fichier")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get('/api/v1/documents/archive?annee=2026&mois=3')->assertOk()->assertDownload('documents-2026-03.zip');

    $autre = dossierComplet($this->cabinet, 'D002');
    $this->user->entreprisesAffectees()->attach($autre);
    $this->withHeaders(enTetesContexte($autre))->getJson("/api/v1/documents/{$doc['id']}")->assertNotFound();
});

it('signale qu’une image ne peut pas être lue sans Tesseract', function () {
    app()->instance(LectureOcr::class, new LectureOcr([]));
    $typeId = TypeDocument::withoutGlobalScopes()->where('cabinet_id', $this->cabinet->id)->where('code', 'CAISSE')->value('id');
    $r = $this->post('/api/v1/documents', ['annee' => 2026, 'mois' => 3, 'type_document_id' => $typeId, 'fichiers' => [UploadedFile::fake()->createWithContent('ticket.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='))]], ['Accept' => 'application/json'])
        ->assertCreated()->json('data.documents.0');

    expect($r['statut_ocr'])->toBe('non_analyse')->and($r['message_ocr'])->toContain('Tesseract');
});

it('lit un vrai PDF avec pdftotext quand il est installé', function () {
    $binaire = config('documents.ocr.pdftotext');
    $moteur = new PdfTexte($binaire);
    $html = '<p>SOCIETE ALPHA DISTRIBUTION SARL<br>MF : 1234567A/B/M/000</p><p>FACTURE N° FA-2026-0042<br>Date : 12/03/2026</p>'
        .'<table><tr><td>Total HT</td><td>1 000,000</td></tr><tr><td>TVA 19 %</td><td>190,000</td></tr>'
        .'<tr><td>Timbre fiscal</td><td>1,000</td></tr><tr><td>Total TTC</td><td>1 191,000</td></tr></table>';
    $pdf = Pdf::loadHTML($html)->output();
    $chemin = tempnam(sys_get_temp_dir(), 'fac').'.pdf';
    file_put_contents($chemin, $pdf);
    $texte = $moteur->lire($chemin);
    @unlink($chemin);
    if ($texte === null) {
        $this->markTestSkipped('pdftotext indisponible sur cette machine.');
    }

    expect((new AnalyseurPiece)->analyser($texte))->toMatchArray(['numero' => 'FA-2026-0042', 'ttc' => '1191.000', 'coherent' => true]);
});

function compteNumero(?int $id): ?string
{
    return $id === null ? null : Compte::withoutGlobalScopes()->find($id)?->numero;
}
