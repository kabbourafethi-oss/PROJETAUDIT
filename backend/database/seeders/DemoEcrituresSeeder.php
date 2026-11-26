<?php

namespace Database\Seeders;

use App\Domains\Accounting\Actions\EnregistrerEcriture;
use App\Domains\Accounting\Actions\ValiderEcritures;
use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Accounting\Models\ModeleEcriture;
use App\Domains\Accounting\Models\Tiers;
use App\Domains\Accounting\Services\GenerateurModele;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\Exercice;
use Illuminate\Database\Seeder;

/**
 * Écritures de démonstration sur l'exercice 2026 de chaque dossier :
 * à-nouveaux, ventes et achats (via modèles d'écriture), règlements, salaires.
 * Janvier à septembre validés, la suite au brouillard. Montants pseudo-aléatoires reproductibles.
 */
class DemoEcrituresSeeder extends Seeder
{
    public function run(EnregistrerEcriture $enregistrer, GenerateurModele $generateur, ValiderEcritures $valider): void
    {
        foreach (Entreprise::withoutGlobalScopes()->orderBy('id')->get() as $entreprise) {
            $exercice = Exercice::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('code', '2026')->first();
            if ($exercice === null) {
                continue;
            }
            mt_srand($entreprise->id * 7919);

            $c = fn (string $n): int => (int) Compte::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('numero', $n)->value('id');
            $j = fn (string $code): int => (int) Journal::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('code', $code)->value('id');
            $clients = Tiers::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('type', 'client')->pluck('id')->all();
            $fournisseurs = Tiers::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('type', 'fournisseur')->pluck('id')->all();

            $modeles = $this->creerModeles($entreprise, $c, $j);
            $ecrire = fn (array $donnees, SourceEcriture $s = SourceEcriture::Manuelle) => $enregistrer->executer($exercice, $donnees, null, $s);

            // À-nouveaux
            $capital = (string) (mt_rand(20, 80) * 1000);
            $ecrire(['journal_id' => $j('AN'), 'date' => '2026-01-01', 'libelle' => 'À-nouveaux 2026', 'lignes' => [
                ['compte_id' => $c('532'), 'debit' => $capital.'.000'],
                ['compte_id' => $c('101'), 'credit' => $capital.'.000'],
            ]], SourceEcriture::ANouveaux);

            foreach (range(1, 11) as $mois) {
                $jour = fn (int $d) => sprintf('2026-%02d-%02d', $mois, min($d, 28));

                foreach (range(1, 3) as $k) {
                    $tiers = $clients[array_rand($clients)];
                    $ttc = mt_rand(500, 15000).'.'.str_pad((string) mt_rand(0, 999), 3, '0', STR_PAD_LEFT);
                    $ecrire(['journal_id' => $j('VTE'), 'date' => $jour(3 + $k * 7), 'libelle' => "Facture vente {$mois}-{$k}", 'reference' => sprintf('FV%02d%02d', $mois, $k),
                        'lignes' => $generateur->generer($modeles['VTE19'], $ttc, $jour(3 + $k * 7), $tiers, null)], SourceEcriture::Modele);
                    $ecrire(['journal_id' => $j('BQ1'), 'date' => $jour(10 + $k * 5), 'libelle' => "Règlement facture {$mois}-{$k}", 'lignes' => [
                        ['compte_id' => $c('532'), 'debit' => $ttc],
                        ['compte_id' => $c('411'), 'tiers_id' => $tiers, 'credit' => $ttc],
                    ]]);
                }

                foreach (range(1, 2) as $k) {
                    $tiers = $fournisseurs[array_rand($fournisseurs)];
                    $ttc = mt_rand(300, 8000).'.'.str_pad((string) mt_rand(0, 999), 3, '0', STR_PAD_LEFT);
                    $ecrire(['journal_id' => $j('ACH'), 'date' => $jour(5 + $k * 6), 'libelle' => "Facture achat {$mois}-{$k}", 'reference' => sprintf('FA%02d%02d', $mois, $k),
                        'lignes' => $generateur->generer($modeles['ACH19'], $ttc, $jour(5 + $k * 6), $tiers, null)], SourceEcriture::Modele);
                    if ($mois < 11) {
                        $ecrire(['journal_id' => $j('BQ1'), 'date' => $jour(25), 'libelle' => "Paiement fournisseur {$mois}-{$k}", 'lignes' => [
                            ['compte_id' => $c('401'), 'tiers_id' => $tiers, 'debit' => $ttc],
                            ['compte_id' => $c('532'), 'credit' => $ttc],
                        ]]);
                    }
                }

                $salaires = mt_rand(3000, 9000).'.000';
                $ecrire(['journal_id' => $j('OD'), 'date' => $jour(28), 'libelle' => "Salaires {$mois}/2026", 'lignes' => [
                    ['compte_id' => $c('640'), 'debit' => $salaires],
                    ['compte_id' => $c('425'), 'credit' => $salaires],
                ]]);
                $ecrire(['journal_id' => $j('BQ1'), 'date' => $jour(28), 'libelle' => "Virement salaires {$mois}/2026", 'lignes' => [
                    ['compte_id' => $c('425'), 'debit' => $salaires],
                    ['compte_id' => $c('532'), 'credit' => $salaires],
                ]]);
            }

            // Janvier à septembre validés
            $ids = Ecriture::withoutGlobalScopes()
                ->where('exercice_id', $exercice->id)->whereDate('date', '<=', '2026-09-30')->pluck('id')->all();
            $valider->executer($entreprise->id, $ids, (int) $entreprise->responsable_id);
        }
    }

    /**
     * @param  callable(string): int  $c
     * @param  callable(string): int  $j
     * @return array<string, ModeleEcriture>
     */
    private function creerModeles(Entreprise $entreprise, callable $c, callable $j): array
    {
        $definitions = [
            'VTE19' => ['Vente TVA 19 % + timbre', 'VTE', [
                ['411', 'debit', 'ttc', null], ['707', 'credit', 'ht', null], ['43667', 'credit', 'tva', 'TVA19'], ['437', 'credit', 'timbre', 'TIMBRE'],
            ]],
            'ACH19' => ['Achat TVA 19 %', 'ACH', [
                ['607', 'debit', 'ht', null], ['43662', 'debit', 'tva', 'TVA19'], ['401', 'credit', 'ttc', null],
            ]],
            'HON' => ['Honoraires TVA 19 % avec retenue à la source', 'ACH', [
                ['622', 'debit', 'ht', null], ['43662', 'debit', 'tva', 'TVA19'], ['401', 'credit', 'net', null], ['432', 'credit', 'rs', 'RS_HON'],
            ]],
        ];

        $modeles = [];
        foreach ($definitions as $code => [$libelle, $journal, $lignes]) {
            $m = ModeleEcriture::withoutGlobalScopes()->create([
                'cabinet_id' => $entreprise->cabinet_id, 'entreprise_id' => $entreprise->id,
                'code' => $code, 'libelle' => $libelle, 'journal_id' => $j($journal),
            ]);
            foreach ($lignes as $i => [$compte, $sens, $formule, $taux]) {
                $m->lignes()->create(['ordre' => $i + 1, 'compte_id' => $c($compte), 'sens' => $sens, 'formule' => $formule, 'taux_taxe_code' => $taux]);
            }
            $modeles[$code] = $m;
        }

        return $modeles;
    }
}
