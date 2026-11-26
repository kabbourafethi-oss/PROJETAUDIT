<?php

namespace App\Domains\Core\Actions;

use App\Domains\Accounting\Models\ModeleCompte;
use App\Domains\Accounting\Models\ModeleEtat;
use App\Domains\Accounting\Models\ModeleFamilleJournal;
use App\Domains\Accounting\Models\ModeleJournal;
use App\Domains\Accounting\Models\TauxTaxe;
use App\Domains\Assets\Models\ModeleFamilleImmobilisation;
use App\Domains\Bank\Models\FormatReleve;
use App\Domains\Core\Data\ModelesEtatsSce;
use App\Domains\Core\Data\ReferentielsParDefaut as D;
use App\Domains\Core\Models\Activite;
use App\Domains\Core\Models\Cabinet;
use App\Domains\Core\Models\Devise;
use App\Domains\Core\Models\FormeJuridique;
use App\Domains\Documents\Actions\InitialiserClasseur;
use App\Domains\Integration\Actions\InitialiserTypesModeles;
use App\Domains\Payroll\Data\ParametragePaieParDefaut;
use App\Domains\Payroll\Models\ConventionCollective;
use App\Domains\Payroll\Models\TauxSocial;
use Illuminate\Support\Facades\DB;

/**
 * Crée les référentiels et modèles par défaut d'un cabinet (idempotent).
 * Les requêtes ignorent le CabinetScope : cabinet_id est toujours explicite.
 */
final class InitialiserCabinet
{
    public function executer(Cabinet $cabinet): void
    {
        DB::transaction(function () use ($cabinet) {
            $c = ['cabinet_id' => $cabinet->id];

            foreach (D::formesJuridiques() as $f) {
                FormeJuridique::withoutGlobalScopes()->firstOrCreate($c + ['code' => $f['code']], $f);
            }
            foreach (D::activites() as $a) {
                Activite::withoutGlobalScopes()->firstOrCreate($c + ['code' => $a['code']], $a);
            }
            foreach (D::devises() as $d) {
                Devise::withoutGlobalScopes()->firstOrCreate($c + ['code' => $d['code']], $d);
            }

            foreach (D::planComptable() as [$numero, $libelle, $type, $lettrable, $collectif, $sens]) {
                ModeleCompte::withoutGlobalScopes()->firstOrCreate($c + ['numero' => $numero], [
                    'libelle' => $libelle,
                    'classe' => (int) $numero[0],
                    'type' => $type,
                    'lettrable' => $lettrable,
                    'collectif' => $collectif,
                    'sens' => $sens,
                ]);
            }
            foreach (D::famillesJournaux() as $f) {
                ModeleFamilleJournal::withoutGlobalScopes()->firstOrCreate($c + ['code' => $f['code']], $f);
            }
            foreach (D::journaux() as $j) {
                ModeleJournal::withoutGlobalScopes()->firstOrCreate($c + ['code' => $j['code']], $j);
            }

            foreach (D::famillesImmobilisation() as $f) {
                ModeleFamilleImmobilisation::withoutGlobalScopes()->firstOrCreate($c + ['code' => $f['code']], $f);
            }

            foreach (ModelesEtatsSce::modeles() as $m) {
                $modele = ModeleEtat::withoutGlobalScopes()->firstOrCreate($c + ['code' => $m['code']], collect($m)->except('rubriques')->all());
                if ($modele->wasRecentlyCreated) {
                    $modele->rubriques()->createMany($m['rubriques']);
                }
            }

            foreach (D::formatsReleves() as $f) {
                FormatReleve::withoutGlobalScopes()->firstOrCreate($c + ['code' => $f['code']], $f);
            }

            foreach (D::tauxTaxes() as $t) {
                TauxTaxe::withoutGlobalScopes()->firstOrCreate(
                    $c + ['code' => $t['code'], 'effet_debut' => $t['effet_debut']],
                    $t,
                );
            }

            foreach (ParametragePaieParDefaut::tauxSociaux() as $t) {
                TauxSocial::withoutGlobalScopes()->firstOrCreate($c + ['code' => $t['code'], 'effet_debut' => $t['effet_debut']], $t);
            }
            foreach (ParametragePaieParDefaut::conventions() as $cc) {
                ConventionCollective::withoutGlobalScopes()->firstOrCreate($c + ['code' => $cc['code']], $cc);
            }

            InitialiserClasseur::pourCabinet($cabinet->id);
            InitialiserTypesModeles::pourCabinet($cabinet->id);
        });
    }
}
