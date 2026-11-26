<?php

namespace Database\Seeders;

use App\Domains\Core\Models\Entreprise;
use App\Domains\Payroll\Actions\CalculerBulletin;
use App\Domains\Payroll\Actions\ValiderBulletins;
use App\Domains\Payroll\Models\Conge;
use App\Domains\Payroll\Models\ModeleBulletin;
use App\Domains\Payroll\Models\Pointage;
use App\Domains\Payroll\Models\Salarie;
use Illuminate\Database\Seeder;

/**
 * Paie de démonstration (salariés fictifs) sur les trois premiers dossiers : bulletins de janvier
 * à octobre 2026 calculés et validés, novembre laissé à calculer depuis « Fiche de paie ».
 */
class DemoPaieSeeder extends Seeder
{
    public function run(CalculerBulletin $calculer, ValiderBulletins $valider): void
    {
        $salaries = [
            ['S001', 'Trabelsi', 'Sami', 'Gérant', '3200.000', true, 3, 'mensuelle', '0'],
            ['S002', 'Ben Ali', 'Nour', 'Comptable', '1850.000', false, 0, 'mensuelle', '0'],
            ['S003', 'Gharbi', 'Youssef', 'Commercial', '1400.000', true, 1, 'mensuelle', '0'],
            ['S004', 'Mansour', 'Ines', 'Assistante', '1100.000', false, 0, 'mensuelle', '0'],
            ['S005', 'Haddad', 'Karim', 'Magasinier', '0.000', true, 2, 'horaire', '6.250'],
        ];

        foreach (Entreprise::withoutGlobalScopes()->orderBy('id')->limit(3)->get() as $entreprise) {
            $horaire = ModeleBulletin::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('code', 'HORAIRE')->value('id');
            $crees = [];
            foreach ($salaries as $i => [$matricule, $nom, $prenom, $fonction, $salaire, $chef, $enfants, $type, $tauxHoraire]) {
                $crees[] = Salarie::withoutGlobalScopes()->create([
                    'cabinet_id' => $entreprise->cabinet_id, 'entreprise_id' => $entreprise->id,
                    'matricule' => $matricule, 'nom' => $nom, 'prenom' => $prenom, 'fonction' => $fonction,
                    'date_embauche' => sprintf('20%02d-0%d-01', 20 + $i, 1 + $i), 'regime' => 'CNSS_RG', 'type_paie' => $type,
                    'salaire_base' => $salaire, 'taux_horaire' => $tauxHoraire, 'chef_famille' => $chef, 'enfants_charge' => $enfants,
                    'type_contrat' => 'CDI', 'modele_bulletin_id' => $type === 'horaire' ? $horaire : null,
                ]);
            }

            // Congés de l'année et éléments de novembre (mois laissé à calculer)
            $base = ['cabinet_id' => $entreprise->cabinet_id, 'entreprise_id' => $entreprise->id];
            Conge::withoutGlobalScopes()->create($base + ['salarie_id' => $crees[1]->id, 'nature' => 'conge_paye', 'date_debut' => '2026-08-03', 'date_fin' => '2026-08-14', 'jours' => 10, 'statut' => 'valide']);
            Conge::withoutGlobalScopes()->create($base + ['salarie_id' => $crees[0]->id, 'nature' => 'conge_paye', 'date_debut' => '2026-12-21', 'date_fin' => '2026-12-26', 'jours' => 6, 'statut' => 'demande', 'commentaire' => 'Fin d’année']);
            Conge::withoutGlobalScopes()->create($base + ['salarie_id' => $crees[3]->id, 'nature' => 'absence_non_payee', 'date_debut' => '2026-11-09', 'date_fin' => '2026-11-10', 'jours' => 2, 'statut' => 'valide']);
            Pointage::withoutGlobalScopes()->create($base + ['salarie_id' => $crees[4]->id, 'annee' => 2026, 'mois' => 11, 'heures_normales' => 168, 'hs_125' => 6, 'hs_175' => 0]);

            for ($mois = 1; $mois <= 10; $mois++) {
                $ids = [];
                foreach ($crees as $s) {
                    $elements = match ($s->matricule) {
                        'S003' => ['PRIME_RENDEMENT' => (string) (100 + 25 * ($mois % 4)), 'IND_TRANSPORT' => '60'],
                        'S005' => ['HEURES_TRAV' => (string) (160 + ($mois % 3) * 4), 'IND_TRANSPORT' => '45'],
                        default => ['PRIME_PRESENCE' => '50'],
                    };
                    $ids[] = $calculer->executer($s, 2026, $mois, $elements)->id;
                }
                $valider->executer($entreprise->id, $ids);
            }
        }
    }
}
