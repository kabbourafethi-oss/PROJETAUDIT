<?php

use App\Domains\Accounting\Actions\EnregistrerEcriture;
use App\Domains\Accounting\Actions\ValiderEcritures;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\TauxTaxe;
use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\Exercice;
use App\Domains\Payroll\Actions\CalculerBulletin;
use App\Domains\Payroll\Actions\ValiderBulletins;
use App\Domains\Payroll\Models\Salarie;

/**
 * Phase 9a — déclaration mensuelle : retenues (comptes et paie), TVA et taxes, cycle de vie,
 * Suivi DM, rectificative et intégration comptable.
 */
beforeEach(function () {
    $this->cabinet = cabinetInitialise();
    $this->dossier = dossierComplet($this->cabinet);
    $this->user = utilisateur(RoleCabinet::Collaborateur, $this->cabinet);
    $this->user->entreprisesAffectees()->attach($this->dossier);
    $this->actingAs($this->user)->withHeaders(enTetesContexte($this->dossier));
    $this->exercice = Exercice::withoutGlobalScopes()->where('entreprise_id', $this->dossier->id)->first();
    $this->client = tiersDe($this->dossier, 'client', 'C1', '411');
    $this->fournisseur = tiersDe($this->dossier, 'fournisseur', 'F1', '401');
});

/** Écriture validée ; lignes [compte, débit, crédit, tiers?, code de taux de taxe?]. */
function ecritureValidee(string $journal, string $date, array $lignes): Ecriture
{
    $d = test()->dossier;
    $donnees = ecritureDonnees($d, $journal, $date, array_map(fn ($l) => array_slice($l, 0, 4), $lignes));
    foreach ($lignes as $i => $l) {
        if (isset($l[4])) {
            $donnees['lignes'][$i]['taux_taxe_id'] = TauxTaxe::withoutGlobalScopes()->where('cabinet_id', $d->cabinet_id)->where('code', $l[4])->value('id');
        }
    }
    $e = app(EnregistrerEcriture::class)->executer(test()->exercice, $donnees);
    app(ValiderEcritures::class)->executer($d->id, [$e->id], test()->user->id);

    return $e;
}

function dm(int $mois): array
{
    return test()->postJson('/api/v1/dm/declarations/calculer', ['annee' => 2026, 'mois' => $mois])->assertOk()->json('data');
}

function ligneDm(array $d, string $code): array
{
    return collect($d['lignes'])->firstWhere('code', $code);
}

function moisDeMars(): void
{
    $t = test();
    ecritureValidee('VTE', '2026-03-05', [['411', '1190', '0', $t->client], ['707', '0', '1000'], ['43667', '0', '190']]);
    ecritureValidee('ACH', '2026-03-08', [['607', '500', '0'], ['43662', '95', '0'], ['401', '0', '595', $t->fournisseur]]);
    // Honoraires : retenue de 5 % (rubrique par défaut du compte 432)
    ecritureValidee('ACH', '2026-03-10', [['622', '1000', '0'], ['432', '0', '50'], ['401', '0', '950', $t->fournisseur]]);
    // Achat de 2 000 DT avec retenue de 1,5 % repérée par le taux de taxe RS_MAR
    ecritureValidee('ACH', '2026-03-12', [['607', '2000', '0'], ['432', '0', '30', null, 'RS_MAR'], ['401', '0', '1970', $t->fournisseur]]);
    // Droit de timbre facturé
    ecritureValidee('VTE', '2026-03-15', [['411', '1', '0', $t->client], ['437', '0', '1']]);

    // Paie : 2 000 + prime 100, chef de famille, 2 enfants (cas chiffré de la phase 8)
    $s = Salarie::withoutGlobalScopes()->create([
        'cabinet_id' => $t->cabinet->id, 'entreprise_id' => $t->dossier->id, 'matricule' => 'S1', 'nom' => 'Salah', 'prenom' => 'Amine',
        'date_embauche' => '2024-01-01', 'salaire_base' => '2000', 'chef_famille' => true, 'enfants_charge' => 2,
    ]);
    $b = app(CalculerBulletin::class)->executer($s, 2026, 3, ['PRIME_PRESENCE' => '100']);
    app(ValiderBulletins::class)->executer($t->dossier->id, [$b->id]);
}

it('LIVRABLE — calcule la DM de mars conforme au cas chiffré', function () {
    moisDeMars();
    $d = dm(3);

    expect(ligneDm($d, 'F1_1')['montant'])->toBe('277.349')
        ->and(ligneDm($d, 'F1_1')['assiette'])->toBe('2100.000')
        ->and(ligneDm($d, 'F1_3')['montant'])->toBe('8.442')
        ->and(ligneDm($d, 'F1_6')['montant'])->toBe('50.000')
        ->and(ligneDm($d, 'F1_6')['assiette'])->toBe('1000.000')     // 50 × 100 / 5
        ->and(ligneDm($d, 'F1_17_4')['montant'])->toBe('30.000')
        ->and(ligneDm($d, 'F1_17_4')['assiette'])->toBe('2000.000')  // 30 × 100 / 1,5
        ->and(ligneDm($d, 'TVA_COL')['montant'])->toBe('190.000')
        ->and(ligneDm($d, 'TVA_DED_ABS')['montant'])->toBe('95.000')
        ->and(ligneDm($d, 'TFP')['montant'])->toBe('21.000')
        ->and(ligneDm($d, 'FOPROLOS')['montant'])->toBe('21.000')
        ->and(ligneDm($d, 'TIMBRE')['montant'])->toBe('1.000')
        ->and($d['total_retenues'])->toBe('365.791')                  // 277,349 + 8,442 + 50 + 30
        ->and($d['tva_due'])->toBe('95.000')
        ->and($d['total_taxes'])->toBe('43.000')
        ->and($d['total_a_payer'])->toBe('503.791')
        ->and($d['lignes_non_affectees'])->toBe(0);
});

it('impose de clôturer ou d’ignorer les mois précédents, puis fige la DM', function () {
    moisDeMars();
    $d = dm(3);

    $this->postJson("/api/v1/dm/declarations/{$d['id']}/cloturer")->assertJsonValidationErrors('mois');
    foreach ([1, 2] as $m) {
        $this->postJson('/api/v1/dm/declarations/ignorer', ['annee' => 2026, 'mois' => $m])->assertOk()->assertJsonPath('data.statut', 'ignoree');
    }
    $this->postJson("/api/v1/dm/declarations/{$d['id']}/cloturer")->assertOk()->assertJsonPath('data.statut', 'cloturee');

    // Figée : ni recalcul ni saisie
    $this->postJson('/api/v1/dm/declarations/calculer', ['annee' => 2026, 'mois' => 3])->assertJsonValidationErrors('mois');
    $ligne = collect($d['lignes'])->firstWhere('code', 'F1_4_2');
    $this->putJson("/api/v1/dm/declarations/{$d['id']}/lignes/{$ligne['id']}", ['montant' => '10'])->assertJsonValidationErrors('ligne');

    // Rouvrir puis reclôturer
    $this->postJson("/api/v1/dm/declarations/{$d['id']}/rouvrir")->assertOk()->assertJsonPath('data.statut', 'brouillon');
});

it('reporte le crédit de TVA sur le mois suivant', function () {
    foreach ([1, 2, 3] as $m) {
        $this->postJson('/api/v1/dm/declarations/ignorer', ['annee' => 2026, 'mois' => $m]);
    }
    ecritureValidee('ACH', '2026-04-10', [['607', '1579', '0'], ['43662', '300', '0'], ['401', '0', '1879', $this->fournisseur]]);
    $avril = dm(4);
    expect($avril['tva_due'])->toBe('0.000')->and($avril['credit_tva_reporte'])->toBe('300.000');
    $this->postJson("/api/v1/dm/declarations/{$avril['id']}/cloturer")->assertOk();

    ecritureValidee('VTE', '2026-05-10', [['411', '1190', '0', $this->client], ['707', '0', '1000'], ['43667', '0', '190']]);
    $mai = dm(5);
    expect($mai['credit_tva_anterieur'])->toBe('300.000')->and($mai['tva_due'])->toBe('0.000')->and($mai['credit_tva_reporte'])->toBe('110.000');
});

it('réaffecte ou exclut des lignes dans le Suivi DM, et prend en compte la saisie des rubriques fixes', function () {
    moisDeMars();
    $suivi = $this->getJson('/api/v1/dm/suivi?annee=2026&mois=3')->assertOk()->json('data');
    $honoraires = collect($suivi['lignes'])->first(fn ($l) => $l['compte'] === '432' && $l['credit'] === '50.000');
    expect($honoraires['rubrique_code'])->toBe('F1_6');
    $f1171 = collect($suivi['rubriques'])->firstWhere('code', 'F1_17_1');

    $this->postJson('/api/v1/dm/suivi/affecter', ['ligne_ecriture_id' => $honoraires['id'], 'rubrique_dm_id' => $f1171['id']])->assertOk();
    $d = dm(3);
    expect(ligneDm($d, 'F1_6')['montant'])->toBe('0.000')
        ->and(ligneDm($d, 'F1_17_1')['montant'])->toBe('50.000')
        ->and(ligneDm($d, 'F1_17_1')['assiette'])->toBe('5000.000');  // 50 × 100 / 1

    // Exclure la ligne de la DM
    $this->postJson('/api/v1/dm/suivi/affecter', ['ligne_ecriture_id' => $honoraires['id'], 'rubrique_dm_id' => null])->assertOk();
    expect(dm(3)['total_retenues'])->toBe('315.791');

    // Rubrique fixe : montant et assiette saisis
    $ligne = ligneDm($d, 'F1_4_2');
    $this->putJson("/api/v1/dm/declarations/{$d['id']}/lignes/{$ligne['id']}", ['assiette' => '400', 'montant' => '40'])
        ->assertOk()->assertJsonPath('data.total_retenues', '355.791');
    // conservée au recalcul
    expect(ligneDm(dm(3), 'F1_4_2')['montant'])->toBe('40.000');
});

it('établit une déclaration rectificative', function () {
    moisDeMars();
    foreach ([1, 2] as $m) {
        $this->postJson('/api/v1/dm/declarations/ignorer', ['annee' => 2026, 'mois' => $m]);
    }
    $d = dm(3);
    $this->postJson("/api/v1/dm/declarations/{$d['id']}/cloturer")->assertOk();

    // Une facture d'honoraires oubliée
    ecritureValidee('ACH', '2026-03-28', [['622', '400', '0'], ['432', '0', '20'], ['401', '0', '380', $this->fournisseur]]);
    $r = $this->postJson("/api/v1/dm/declarations/{$d['id']}/rectifier")->assertOk()->json('data');
    expect($r['type'])->toBe('rectificative')->and($r['version'])->toBe(1)->and($r['total_a_payer'])->toBe('523.791')
        ->and($r['versions'])->toHaveCount(2);
});

it('LIVRABLE — intègre la DM clôturée en une écriture équilibrée de liquidation', function () {
    moisDeMars();
    foreach ([1, 2] as $m) {
        $this->postJson('/api/v1/dm/declarations/ignorer', ['annee' => 2026, 'mois' => $m]);
    }
    $d = dm(3);
    $this->postJson("/api/v1/dm/declarations/{$d['id']}/integrer")->assertJsonValidationErrors('mois');  // pas encore clôturée
    $this->postJson("/api/v1/dm/declarations/{$d['id']}/cloturer")->assertOk();

    $id = $this->postJson("/api/v1/dm/declarations/{$d['id']}/integrer")->assertCreated()->json('data.ecriture_id');
    $e = Ecriture::with('lignes.compte')->find($id);
    $parCompte = $e->lignes->mapWithKeys(fn ($l) => [$l->compte->numero => bcsub((string) $l->debit, (string) $l->credit, 3)]);

    expect($e->date->toDateString())->toBe('2026-04-28')
        ->and($e->reference)->toBe('DM-2026-03')
        ->and($parCompte['432'])->toBe('365.791')     // retenues soldées (lignes + paie)
        ->and($parCompte['43667'])->toBe('190.000')
        ->and($parCompte['43662'])->toBe('-95.000')
        ->and($parCompte['437'])->toBe('43.000')      // timbre + TFP + FOPROLOS
        ->and($parCompte['532'])->toBe('-503.791')    // paiement
        ->and(bcadd((string) $e->lignes->sum('debit'), '0', 3))->toBe(bcadd((string) $e->lignes->sum('credit'), '0', 3));

    // L'écriture d'intégration (datée d'avril) n'est pas reprise par la DM d'avril
    app(ValiderEcritures::class)->executer($this->dossier->id, [$id], $this->user->id);
    expect(dm(4)['total_a_payer'])->toBe('0.000');
});

it('produit la DM en PDF et le récapitulatif annuel', function () {
    moisDeMars();
    foreach ([1, 2] as $m) {
        $this->postJson('/api/v1/dm/declarations/ignorer', ['annee' => 2026, 'mois' => $m]);
    }
    $d = dm(3);
    $this->postJson("/api/v1/dm/declarations/{$d['id']}/cloturer")->assertOk();

    $this->get("/api/v1/dm/declarations/{$d['id']}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    $recap = $this->getJson('/api/v1/dm/recapitulatif?annee=2026')->assertOk()->json('data');
    expect(collect($recap['lignes'])->firstWhere('code', 'F1_1')['m3'])->toBe('277.349')
        ->and($recap['total_paye'])->toBe('503.791');
    $this->get('/api/v1/dm/recapitulatif?annee=2026&format=xlsx')->assertOk();
    $this->getJson('/api/v1/dm/declarations?annee=2026')->assertJsonPath('data.2.declaration.statut', 'cloturee')
        ->assertJsonPath('data.0.declaration.statut', 'ignoree');
});

/*
 * Phase 9b — déclaration employeur : annexe I depuis les bulletins, annexes des retenues par
 * bénéficiaire, lignes manuelles, contrôle avec les DM clôturées, clôture et exports.
 */
function ligneDe(array $d, string $code, ?string $beneficiaire = null): ?array
{
    return collect($d['lignes'])->first(fn ($l) => $l['code'] === $code && ($beneficiaire === null || $l['beneficiaire'] === $beneficiaire));
}

it('LIVRABLE — génère la déclaration employeur depuis la paie et les retenues de l’année', function () {
    moisDeMars();
    $d = $this->postJson('/api/v1/de/declaration/generer', ['annee' => 2026])->assertOk()->json('data');

    // Annexe I : un salarié, cas chiffré de la phase 8
    expect(ligneDe($d, 'A121'))->toMatchArray(['annexe' => 1, 'ordre' => 1, 'nature_personne' => 'salarie', 'enfants' => 2, 'beneficiaire' => 'Salah Amine', 'retenue' => '277.349', 'css' => '8.442', 'net_servi' => '1610.929'])
        // Annexe II : honoraires 1 000 au taux de 5 %, bénéficiaire = tiers de l'écriture
        ->and(ligneDe($d, 'A214-1'))->toMatchArray(['annexe' => 2, 'beneficiaire' => 'Tiers F1', 'assiette' => '1000.000', 'retenue' => '50.000', 'net_servi' => '950.000'])
        // Annexe V : marché 2 000 au taux de 1,5 %
        ->and(ligneDe($d, 'A514'))->toMatchArray(['annexe' => 5, 'assiette' => '2000.000', 'retenue' => '30.000', 'net_servi' => '1970.000'])
        ->and(collect($d['recapitulatif'])->firstWhere('code', 'A214-1'))->toMatchArray(['libelle' => 'Honoraires servis aux personnes morales soumises à l’IS, aux groupements et sociétés de personnes et assimilés et aux personnes physiques soumises au régime réel', 'beneficiaires' => 1, 'retenue' => '50.000']);

    // Pas encore de DM clôturée : écarts signalés
    expect(collect($d['controles'])->every('ok'))->toBeFalse();

    // DM de mars clôturée (janvier et février ignorés) : la déclaration concorde
    $mars = dm(3);
    foreach ([1, 2] as $m) {
        $this->postJson('/api/v1/dm/declarations/ignorer', ['annee' => 2026, 'mois' => $m]);
    }
    $this->postJson("/api/v1/dm/declarations/{$mars['id']}/cloturer")->assertOk();
    $d = $this->getJson('/api/v1/de/declaration?annee=2026')->assertOk()->json('data');
    expect(collect($d['controles'])->every('ok'))->toBeTrue()
        ->and(collect($d['controles'])->pluck('code')->all())->toBe(['A121', 'A123', 'A214-1', 'A514']);
});

it('conserve les lignes manuelles, fige la déclaration clôturée et l’exporte', function () {
    moisDeMars();
    $id = $this->postJson('/api/v1/de/declaration/generer', ['annee' => 2026])->json('data.declaration.id');

    $d = $this->postJson("/api/v1/de/declaration/{$id}/lignes", [
        'code' => 'A313', 'nature_personne' => 'personne_physique', 'type_identifiant' => 'cin', 'beneficiaire' => 'Associé A', 'identifiant' => '01234567', 'taux' => 10, 'assiette' => 1000, 'retenue' => 100,
    ])->assertOk()->json('data');
    expect(ligneDe($d, 'A313'))->toMatchArray(['annexe' => 3, 'manuelle' => true, 'net_servi' => '900.000']);

    // Régénération : la ligne manuelle reste, les lignes calculées ne sont pas dupliquées
    $d = $this->postJson('/api/v1/de/declaration/generer', ['annee' => 2026])->json('data');
    expect(collect($d['lignes'])->where('code', 'A313'))->toHaveCount(1)->and(collect($d['lignes'])->where('code', 'A121'))->toHaveCount(1);

    $this->postJson("/api/v1/de/declaration/{$id}/cloturer")->assertOk()->assertJsonPath('data.declaration.statut', 'cloturee');
    $this->postJson('/api/v1/de/declaration/generer', ['annee' => 2026])->assertJsonValidationErrors('declaration');
    $this->postJson("/api/v1/de/declaration/{$id}/lignes", ['code' => 'A313', 'nature_personne' => 'personne_physique', 'beneficiaire' => 'B', 'assiette' => 1, 'retenue' => 0])->assertJsonValidationErrors('declaration');
    $this->postJson("/api/v1/de/declaration/{$id}/deposer", ['deposee_le' => '2027-04-25', 'reference_depot' => 'DE-2026'])->assertOk()
        ->assertJsonPath('data.declaration.reference_depot', 'DE-2026');

    $this->get("/api/v1/de/declaration/{$id}/export?format=xlsx")->assertOk()->assertDownload();
    $this->get("/api/v1/de/declaration/{$id}/export?format=pdf&annexe=1")->assertOk();
});
