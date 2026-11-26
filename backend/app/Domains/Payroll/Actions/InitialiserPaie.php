<?php

namespace App\Domains\Payroll\Actions;

use App\Domains\Core\Models\Entreprise;
use App\Domains\Payroll\Data\ParametragePaieParDefaut as D;
use App\Domains\Payroll\Models\IntegrationPaieLigne;
use App\Domains\Payroll\Models\ListePaie;
use App\Domains\Payroll\Models\MemoPaie;
use App\Domains\Payroll\Models\ModeleBulletin;
use App\Domains\Payroll\Models\OperandePaie;
use App\Domains\Payroll\Models\ParametresPaie;
use App\Domains\Payroll\Models\RubriquePaie;
use App\Domains\Payroll\Models\TauxSocial;
use Illuminate\Support\Facades\DB;

/**
 * Installe le paramétrage de paie par défaut dans un dossier (idempotent : les éléments
 * existants, même modifiés, sont conservés tels quels).
 *
 * @return array{operandes: int, rubriques: int}
 */
final class InitialiserPaie
{
    /**
     * @param  bool  $reappliquer  remet aux valeurs par défaut les opérandes et rubriques livrés
     *                             (mêmes codes) ; les éléments créés par le cabinet sont conservés
     * @return array{operandes: int, rubriques: int}
     */
    public function executer(Entreprise $entreprise, bool $reappliquer = false): array
    {
        return DB::transaction(function () use ($entreprise, $reappliquer) {
            $base = ['cabinet_id' => $entreprise->cabinet_id, 'entreprise_id' => $entreprise->id];
            $compteurs = ['operandes' => 0, 'rubriques' => 0];

            ParametresPaie::withoutGlobalScopes()->firstOrCreate($base);

            // Taux sociaux du cabinet : versions livrées remises à jour (ex. CNSS 2009 clôturée, 2025 ajoutée)
            if ($reappliquer) {
                foreach (D::tauxSociaux() as $t) {
                    TauxSocial::withoutGlobalScopes()->updateOrCreate(
                        ['cabinet_id' => $entreprise->cabinet_id, 'code' => $t['code'], 'effet_debut' => $t['effet_debut']],
                        $t + ['effet_fin' => null],
                    );
                }
            }

            foreach (D::memos() as $m) {
                MemoPaie::withoutGlobalScopes()->firstOrCreate($base + ['code' => $m['code']], ['libelle' => $m['libelle']]);
            }
            foreach (D::listes() as $type => $valeurs) {
                foreach ($valeurs as $libelle) {
                    ListePaie::withoutGlobalScopes()->firstOrCreate($base + ['type' => $type, 'libelle' => $libelle]);
                }
            }

            foreach (D::operandes() as $o) {
                // Une version = un code + une date de début d'effet (nulle : toujours valable)
                $debut = $o[5] ?? null;
                $valeurs = ['libelle' => $o[1], 'type' => $o[2], 'memo' => $o[3], 'definition' => $o[4], 'effet_debut' => $debut, 'effet_fin' => $o[6] ?? null];
                $version = OperandePaie::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('code', $o[0])
                    ->when($debut, fn ($q) => $q->whereDate('effet_debut', $debut), fn ($q) => $q->whereNull('effet_debut'))
                    ->first();
                if ($version === null) {
                    OperandePaie::withoutGlobalScopes()->create($base + ['code' => $o[0]] + $valeurs);
                    $compteurs['operandes']++;
                } elseif ($reappliquer) {
                    $version->update($valeurs);
                    $compteurs['operandes']++;
                }
            }

            $parModele = ['M' => [], 'H' => []];
            $nouvelles = ['M' => [], 'H' => []];
            foreach (D::rubriques() as $r) {
                [$brut, $cotSal, $cotPat, $imposable, $net] = $r[10];
                $valeurs = [
                    'libelle' => $r[1], 'ordre' => $r[2], 'type' => $r[3], 'memo' => $r[4], 'sens' => $r[5], 'formule' => $r[6],
                    'nombre' => $r[7], 'base' => $r[8], 'taux' => $r[9],
                    'c_brut' => $brut, 'c_cot_sal' => $cotSal, 'c_cot_pat' => $cotPat, 'c_imposable' => $imposable, 'c_net' => $net,
                ];
                $rubrique = RubriquePaie::withoutGlobalScopes()->firstOrCreate($base + ['code' => $r[0]], $valeurs);
                if (! $rubrique->wasRecentlyCreated && $reappliquer) {
                    $rubrique->update($valeurs);
                }
                $compteurs['rubriques'] += (int) ($rubrique->wasRecentlyCreated || $reappliquer);
                foreach (str_split($r[11]) as $m) {
                    $parModele[$m][] = $rubrique->id;
                    if ($rubrique->wasRecentlyCreated) {
                        $nouvelles[$m][] = $rubrique->id;
                    }
                }
            }

            foreach (['M' => ['STANDARD', 'Bulletin mensuel standard'], 'H' => ['HORAIRE', 'Bulletin horaire']] as $cle => [$code, $libelle]) {
                $modele = ModeleBulletin::withoutGlobalScopes()->firstOrCreate($base + ['code' => $code], ['libelle' => $libelle]);
                // Nouveau modèle : toutes ses rubriques ; modèle existant : on lui ajoute les rubriques nouvellement livrées
                $modele->rubriques()->syncWithoutDetaching($modele->wasRecentlyCreated ? $parModele[$cle] : $nouvelles[$cle]);
            }

            foreach (D::integration() as [$source, $debit, $credit, $libelle]) {
                IntegrationPaieLigne::withoutGlobalScopes()->firstOrCreate($base + ['source' => $source], [
                    'compte_debit' => $debit, 'compte_credit' => $credit, 'libelle' => $libelle,
                ]);
            }

            return $compteurs;
        });
    }
}
