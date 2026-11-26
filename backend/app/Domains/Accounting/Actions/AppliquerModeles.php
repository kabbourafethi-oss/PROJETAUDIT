<?php

namespace App\Domains\Accounting\Actions;

use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\FamilleJournal;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Accounting\Models\ModeleCompte;
use App\Domains\Accounting\Models\ModeleFamilleJournal;
use App\Domains\Accounting\Models\ModeleJournal;
use App\Domains\Accounting\Models\OperationTresorerie;
use App\Domains\Assets\Models\FamilleImmobilisation;
use App\Domains\Assets\Models\ModeleFamilleImmobilisation;
use App\Domains\Core\Data\ReferentielsParDefaut;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Payroll\Actions\InitialiserPaie;
use App\Domains\Tax\Actions\InitialiserDm;
use Illuminate\Support\Facades\DB;

/**
 * Copie les modèles du cabinet (plan comptable, familles, journaux) dans un dossier.
 * Les éléments déjà présents (même numéro / code) sont conservés tels quels.
 *
 * Les opérations de trésorerie par défaut sont ajoutées de la même façon.
 */
final class AppliquerModeles
{
    /** @return array{comptes: int, familles: int, journaux: int, familles_immobilisation: int, operations_tresorerie: int} */
    public function executer(Entreprise $entreprise): array
    {
        return DB::transaction(function () use ($entreprise) {
            $base = ['cabinet_id' => $entreprise->cabinet_id, 'entreprise_id' => $entreprise->id];
            $compteurs = ['comptes' => 0, 'familles' => 0, 'journaux' => 0, 'familles_immobilisation' => 0, 'operations_tresorerie' => 0];

            $comptes = [];
            foreach (ModeleCompte::withoutGlobalScopes()->where('cabinet_id', $entreprise->cabinet_id)->orderBy('numero')->get() as $m) {
                $compte = Compte::withoutGlobalScopes()->firstOrCreate($base + ['numero' => $m->numero], [
                    'libelle' => $m->libelle,
                    'classe' => $m->classe,
                    'type' => $m->type,
                    'lettrable' => $m->lettrable,
                    'collectif' => $m->collectif,
                    'sens' => $m->sens,
                    'actif' => true,
                ]);
                $compteurs['comptes'] += (int) $compte->wasRecentlyCreated;
                $comptes[$m->numero] = $compte->id;
            }

            $familles = [];
            foreach (ModeleFamilleJournal::withoutGlobalScopes()->where('cabinet_id', $entreprise->cabinet_id)->get() as $m) {
                $famille = FamilleJournal::withoutGlobalScopes()->firstOrCreate($base + ['code' => $m->code], ['libelle' => $m->libelle]);
                $compteurs['familles'] += (int) $famille->wasRecentlyCreated;
                $familles[$m->code] = $famille->id;
            }

            foreach (ModeleJournal::withoutGlobalScopes()->where('cabinet_id', $entreprise->cabinet_id)->get() as $m) {
                $journal = Journal::withoutGlobalScopes()->firstOrCreate($base + ['code' => $m->code], [
                    'libelle' => $m->libelle,
                    'type' => $m->type,
                    'famille_id' => $m->famille_code ? ($familles[$m->famille_code] ?? null) : null,
                    'contrepartie_id' => $m->contrepartie_numero ? ($comptes[$m->contrepartie_numero] ?? null) : null,
                    'actif' => true,
                ]);
                $compteurs['journaux'] += (int) $journal->wasRecentlyCreated;
            }

            // Familles d'immobilisation : seulement si leurs trois comptes existent dans le plan
            foreach (ModeleFamilleImmobilisation::withoutGlobalScopes()->where('cabinet_id', $entreprise->cabinet_id)->get() as $m) {
                $ids = [$comptes[$m->compte_immobilisation] ?? null, $comptes[$m->compte_amortissement] ?? null, $comptes[$m->compte_dotation] ?? null];
                if (in_array(null, $ids, true)) {
                    continue;
                }
                $famille = FamilleImmobilisation::withoutGlobalScopes()->firstOrCreate($base + ['code' => $m->code], [
                    'libelle' => $m->libelle,
                    'compte_immobilisation_id' => $ids[0],
                    'compte_amortissement_id' => $ids[1],
                    'compte_dotation_id' => $ids[2],
                    'duree_annees' => $m->duree_annees,
                    'methode' => $m->methode,
                ]);
                $compteurs['familles_immobilisation'] += (int) $famille->wasRecentlyCreated;
            }

            // Opérations de trésorerie (écran « Flux de trésorerie » du dossier)
            foreach (ReferentielsParDefaut::operationsTresorerie() as $ordre => $o) {
                $operation = OperationTresorerie::withoutGlobalScopes()->firstOrCreate($base + ['code' => $o['code']], [
                    'libelle' => $o['libelle'], 'rubrique' => $o['rubrique'], 'visible' => true, 'ordre' => ($ordre + 1) * 10,
                ]);
                $compteurs['operations_tresorerie'] += (int) $operation->wasRecentlyCreated;
            }

            // Paramétrage de paie par défaut (opérandes, rubriques, modèles de bulletin)
            app(InitialiserPaie::class)->executer($entreprise);
            // Configuration de la déclaration mensuelle par défaut
            app(InitialiserDm::class)->executer($entreprise);

            return $compteurs;
        });
    }
}
