<?php

namespace Database\Seeders;

use App\Domains\Accounting\Actions\EnregistrerEcriture;
use App\Domains\Accounting\Actions\ValiderEcritures;
use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Models\Tiers;
use App\Domains\Assets\Models\FamilleImmobilisation;
use App\Domains\Assets\Models\Immobilisation;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\Exercice;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Immobilisations de démonstration : trois acquisitions 2026 par dossier (véhicule, informatique,
 * mobilier en dégressif), comptabilisées (débit 2x / crédit 404). Les dotations ne sont PAS
 * comptabilisées : à faire depuis l'écran « Comptabilisation amortissements ».
 */
class DemoImmobilisationsSeeder extends Seeder
{
    public function run(EnregistrerEcriture $enregistrer, ValiderEcritures $valider): void
    {
        foreach (Entreprise::withoutGlobalScopes()->orderBy('id')->get() as $entreprise) {
            $exercice = Exercice::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('code', '2026')->first();
            if (! $exercice) {
                continue;
            }
            $compte = fn (string $n): int => (int) DB::table('plan_comptable')->where('entreprise_id', $entreprise->id)->where('numero', $n)->value('id');
            $famille = fn (string $code) => FamilleImmobilisation::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('code', $code)->firstOrFail();
            $fournisseur = Tiers::withoutGlobalScopes()->create([
                'cabinet_id' => $entreprise->cabinet_id, 'entreprise_id' => $entreprise->id, 'type' => 'fournisseur',
                'code' => 'FI01', 'nom' => 'Équipements Méditerranée', 'compte_id' => $compte('404'),
            ]);
            $od = (int) DB::table('journaux')->where('entreprise_id', $entreprise->id)->where('code', 'OD')->value('id');

            foreach ([
                ['VEH-001', 'Véhicule utilitaire', 'TRANSPORT', '2026-03-01', '45000.000', 'lineaire', 5],
                ['INF-001', 'Parc informatique (postes et serveur)', 'INFO', '2026-02-10', '6000.000', 'lineaire', 3],
                ['MOB-001', 'Mobilier de bureau', 'MOBILIER', '2026-06-15', '12000.000', 'degressif', 10],
            ] as [$code, $libelle, $codeFamille, $date, $vo, $methode, $duree]) {
                $f = $famille($codeFamille);
                Immobilisation::withoutGlobalScopes()->create([
                    'cabinet_id' => $entreprise->cabinet_id, 'entreprise_id' => $entreprise->id, 'famille_id' => $f->id,
                    'code' => $code, 'libelle' => $libelle, 'date_acquisition' => $date, 'date_mise_en_service' => $date,
                    'valeur_origine' => $vo, 'methode' => $methode, 'duree_annees' => $duree, 'fournisseur' => $fournisseur->nom,
                ]);
                $e = $enregistrer->executer($exercice, [
                    'journal_id' => $od, 'date' => $date, 'libelle' => "Acquisition {$libelle}", 'reference' => $code,
                    'lignes' => [
                        ['compte_id' => $f->compte_immobilisation_id, 'debit' => $vo, 'credit' => '0'],
                        ['compte_id' => $compte('404'), 'tiers_id' => $fournisseur->id, 'debit' => '0', 'credit' => $vo],
                    ],
                ], null, SourceEcriture::Immobilisation);
                $valider->executer($entreprise->id, [$e->id], (int) $entreprise->responsable_id);
            }
        }
    }
}
