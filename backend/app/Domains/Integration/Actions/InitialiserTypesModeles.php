<?php

namespace App\Domains\Integration\Actions;

use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Integration\Data\IntegrationParDefaut;
use App\Domains\Integration\Models\ModeleIntegration;
use App\Domains\Integration\Models\TypeModeleIntegration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Installe les types de modèle d'intégration d'un cabinet, et les modèles standard d'un dossier
 * (un par type, idempotent : l'existant est conservé).
 */
final class InitialiserTypesModeles
{
    /** Modèles retenus par défaut pour chaque nature de pièce. */
    private const PAR_DEFAUT = ['ACHAT_MARCHANDISE', 'AVOIR_ACHAT', 'VENTE_MARCHANDISES', 'AVOIR_VENTE', 'ENCAISSEMENT_BANQUE', 'DECAISSEMENT_BANQUE', 'RS_ACHAT', 'RS_VENTE'];

    public static function pourCabinet(int $cabinetId): void
    {
        foreach (IntegrationParDefaut::types() as $t) {
            TypeModeleIntegration::withoutGlobalScopes()->firstOrCreate(['cabinet_id' => $cabinetId, 'code' => $t['code']], $t);
        }
    }

    /** Crée les modèles standard du dossier qui manquent ; renvoie le nombre de modèles créés. */
    public static function pourDossier(Entreprise $entreprise): int
    {
        self::pourCabinet($entreprise->cabinet_id);
        $existants = ModeleIntegration::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->pluck('code')->all();
        $comptes = Compte::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->pluck('id', 'numero');
        $journaux = Journal::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->pluck('id', 'code');
        $journalOd = $journaux['OD'] ?? $journaux->first();
        $crees = 0;

        DB::transaction(function () use ($entreprise, $existants, $comptes, $journaux, $journalOd, &$crees) {
            $types = TypeModeleIntegration::withoutGlobalScopes()->where('cabinet_id', $entreprise->cabinet_id)->orderBy('id')->get();
            foreach ($types as $type) {
                if (in_array($type->code, $existants, true) || $journalOd === null) {
                    continue;
                }
                $modele = ModeleIntegration::withoutGlobalScopes()->create([
                    'cabinet_id' => $entreprise->cabinet_id, 'entreprise_id' => $entreprise->id, 'type_modele_id' => $type->id,
                    'code' => $type->code, 'libelle' => $type->libelle, 'libelle_ecriture' => $type->libelle.' {numero} {tiers}',
                    'journal_id' => $journaux[$type->journal_defaut] ?? $journalOd,
                    'par_defaut' => in_array($type->code, self::PAR_DEFAUT, true),
                ]);
                foreach (IntegrationParDefaut::lignes($type->nature) as $i => [$typeMontant, $compte, $sens]) {
                    $numero = $compte === '*' ? $type->compte_defaut : $compte;
                    $modele->lignes()->create([
                        'ordre' => $i + 1, 'type_montant' => $typeMontant, 'sens' => $sens,
                        'compte_id' => $numero === null ? null : self::compte($comptes, $numero),
                    ]);
                }
                $crees++;
            }
        });

        return $crees;
    }

    /**
     * Compte du plan du dossier : numéro exact, sinon premier sous-compte (ex. 4367 → 43671).
     *
     * @param  Collection<string, int>  $comptes
     */
    private static function compte($comptes, string $numero): ?int
    {
        if (isset($comptes[$numero])) {
            return (int) $comptes[$numero];
        }
        $sous = $comptes->keys()->sort()->first(fn ($n) => str_starts_with((string) $n, $numero));

        return $sous === null ? null : (int) $comptes[$sous];
    }
}
