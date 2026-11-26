<?php

use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Core\Enums\RoleCabinet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake();
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    tiersDe($this->dossier, 'client', 'C1', '411');
    $this->actingAs(utilisateur(RoleCabinet::AdminCabinet, $this->cabinet))->withHeaders(enTetesContexte($this->dossier));
});

const MAPPING = ['journal' => 'Jnl', 'date' => 'Date', 'piece' => 'Piece', 'compte' => 'Compte', 'tiers' => 'Tiers', 'libelle' => 'Libelle', 'debit' => 'Debit', 'credit' => 'Credit'];

function fichierCsv(string $contenu): UploadedFile
{
    return UploadedFile::fake()->createWithContent('ecritures.csv', "Jnl;Date;Piece;Compte;Tiers;Libelle;Debit;Credit\n".$contenu);
}

it('lit les en-têtes puis importe un fichier valide au brouillard', function () {
    $csv = "VTE;15/03/2026;F1;411;C1;Facture F1;1 190,000;\n"
        ."VTE;15/03/2026;F1;707;;Facture F1;;1000\n"
        ."VTE;15/03/2026;F1;43667;;Facture F1;;190\n"
        ."OD;2026-03-31;S1;640;;Salaires;500;\n"
        ."OD;2026-03-31;S1;425;;Salaires;;500\n";

    $import = $this->post('/api/v1/imports/ecritures', ['fichier' => fichierCsv($csv)], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.entetes.3', 'Compte')
        ->json('data');

    $this->postJson("/api/v1/imports/{$import['id']}/analyser", ['mapping' => MAPPING])
        ->assertOk()
        ->assertJsonPath('data.statut', 'pret')
        ->assertJsonPath('data.nb_lignes', 5)
        ->assertJsonPath('data.rapport.nb_pieces', 2);

    $this->postJson("/api/v1/imports/{$import['id']}/confirmer")->assertStatus(202);

    $this->getJson("/api/v1/imports/{$import['id']}")->assertJsonPath('data.statut', 'termine')->assertJsonPath('data.nb_ecritures', 2);
    expect(Ecriture::where('source', 'import')->where('statut', 'brouillard')->count())->toBe(2);
});

it('rapporte les erreurs ligne par ligne et bloque la confirmation', function () {
    $csv = "VTE;15/03/2026;F1;411;C1;Facture;100;\n"
        ."VTE;15/03/2026;F1;7999;;Facture;;100\n"     // compte inconnu (ligne 3)
        ."XXX;15/03/2026;F2;640;;Salaires;10;\n"        // journal inconnu (ligne 4)
        ."OD;32/13/2026;F3;640;;Date;10;\n"             // date invalide (ligne 5)
        ."OD;2026-04-01;F4;640;;Déséquilibre;10;\n"
        ."OD;2026-04-01;F4;425;;Déséquilibre;;9\n";    // pièce F4 déséquilibrée (ligne 6)

    $id = $this->post('/api/v1/imports/ecritures', ['fichier' => fichierCsv($csv)], ['Accept' => 'application/json'])->json('data.id');
    $rapport = $this->postJson("/api/v1/imports/{$id}/analyser", ['mapping' => MAPPING])
        ->assertJsonPath('data.statut', 'erreurs')
        ->json('data.rapport.erreurs');

    $lignesEnErreur = collect($rapport)->pluck('ligne')->unique()->values()->all();
    expect($lignesEnErreur)->toBe([3, 4, 5, 6]);

    $this->postJson("/api/v1/imports/{$id}/confirmer")->assertJsonValidationErrors('import');
    expect(Ecriture::count())->toBe(0);
});

it('exige les colonnes obligatoires dans le mapping', function () {
    $id = $this->post('/api/v1/imports/ecritures', ['fichier' => fichierCsv("OD;2026-03-31;S1;640;;X;1;\n")], ['Accept' => 'application/json'])->json('data.id');

    $this->postJson("/api/v1/imports/{$id}/analyser", ['mapping' => ['journal' => 'Jnl', 'date' => 'Date']])
        ->assertJsonValidationErrors('mapping');
});
