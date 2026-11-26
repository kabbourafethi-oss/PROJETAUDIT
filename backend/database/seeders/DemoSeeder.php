<?php

namespace Database\Seeders;

use App\Domains\Accounting\Enums\TypeTiers;
use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Tiers;
use App\Domains\Core\Actions\CreerDossier;
use App\Domains\Core\Actions\CreerExercice;
use App\Domains\Core\Actions\InitialiserCabinet;
use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Enums\StatutExercice;
use App\Domains\Core\Models\Activite;
use App\Domains\Core\Models\Cabinet;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\FormeJuridique;
use App\Domains\Core\Models\User;
use App\Domains\Dashboard\Models\Annonce;
use Database\Factories\MatriculeFiscal;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Données de démonstration : 1 cabinet (avec ses modèles), 3 utilisateurs,
 * 10 dossiers créés à partir des modèles, exercices 2025 (clôturé) et 2026, quelques tiers.
 *
 * Comptes de test (environnement local uniquement), mot de passe : « password »
 *  - admin@comptapro.test          → admin_cabinet (voit tous les dossiers)
 *  - collaborateur@comptapro.test  → collaborateur (4 dossiers affectés)
 *  - paie@comptapro.test           → assistant_paie (2 dossiers affectés)
 */
class DemoSeeder extends Seeder
{
    public function run(InitialiserCabinet $initialiser, CreerDossier $creerDossier, CreerExercice $creerExercice): void
    {
        $cabinet = Cabinet::factory()->create(['nom' => 'Cabinet Démo Expertise']);
        $initialiser->executer($cabinet);

        $admin = User::factory()->for($cabinet)->role(RoleCabinet::AdminCabinet->value)->create([
            'name' => 'Admin Démo', 'email' => 'admin@comptapro.test',
        ]);
        $collaborateur = User::factory()->for($cabinet)->role(RoleCabinet::Collaborateur->value)->create([
            'name' => 'Collaborateur Démo', 'email' => 'collaborateur@comptapro.test',
        ]);
        $paie = User::factory()->for($cabinet)->role(RoleCabinet::AssistantPaie->value)->create([
            'name' => 'Assistant Paie Démo', 'email' => 'paie@comptapro.test',
        ]);

        Annonce::withoutGlobalScopes()->create([
            'cabinet_id' => $cabinet->id,
            'titre' => 'Nouveau : rapprochement bancaire automatique',
            'contenu' => 'Importez vos relevés, les mouvements sont rapprochés automatiquement et les frais bancaires proposés par vos règles d’affectation.',
            'lien' => 'http://localhost:5173/releves/generation',
            'libelle_lien' => 'Découvrir',
            'affichage' => 'banniere',
            'debut' => now()->subDay()->toDateString(),
        ]);

        $formes = FormeJuridique::withoutGlobalScopes()->where('cabinet_id', $cabinet->id)->pluck('id');
        $activites = Activite::withoutGlobalScopes()->where('cabinet_id', $cabinet->id)->pluck('id');

        foreach (range(1, 10) as $i) {
            $attributs = Entreprise::factory()->make()->only([
                'raison_sociale', 'nom_commercial', 'matricule_fiscal', 'rne', 'regime_fiscal',
                'assujetti_tva', 'adresse', 'ville', 'date_creation', 'capital', 'couleur',
            ]);

            $entreprise = $creerDossier->executer($cabinet, $attributs + [
                'code' => sprintf('D%03d', $i),
                'responsable_id' => $admin->id,
                'forme_juridique_id' => $formes->random(),
                'activite_id' => $activites->random(),
            ], ['code' => '2025', 'date_debut' => '2025-01-01', 'date_fin' => '2025-12-31']);

            $entreprise->exercices()->update(['statut' => StatutExercice::Cloture]);
            $creerExercice->executer($entreprise, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));

            $this->creerTiers($entreprise);

            if ($i <= 4) {
                $collaborateur->entreprisesAffectees()->attach($entreprise->id);
            } elseif ($i <= 6) {
                $paie->entreprisesAffectees()->attach($entreprise->id);
            }
        }
    }

    private function creerTiers(Entreprise $entreprise): void
    {
        $compte = fn (string $numero) => Compte::withoutGlobalScopes()
            ->where('entreprise_id', $entreprise->id)->where('numero', $numero)->value('id');

        $base = ['cabinet_id' => $entreprise->cabinet_id, 'entreprise_id' => $entreprise->id, 'actif' => true];

        foreach (range(1, 3) as $n) {
            Tiers::withoutGlobalScopes()->create($base + [
                'type' => TypeTiers::Client, 'code' => sprintf('C%04d', $n),
                'nom' => fake('fr_FR')->company(), 'matricule_fiscal' => MatriculeFiscal::aleatoire(),
                'compte_id' => $compte('411'), 'delai_paiement_jours' => 30,
            ]);
            Tiers::withoutGlobalScopes()->create($base + [
                'type' => TypeTiers::Fournisseur, 'code' => sprintf('F%04d', $n),
                'nom' => fake('fr_FR')->company(), 'matricule_fiscal' => MatriculeFiscal::aleatoire(),
                'compte_id' => $compte('401'), 'delai_paiement_jours' => 60,
            ]);
        }
    }
}
