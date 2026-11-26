<?php

namespace Database\Seeders;

use App\Domains\Bank\Models\CompteBancaire;
use App\Domains\Bank\Models\FormatReleve;
use App\Domains\Bank\Models\RegleAffectation;
use App\Domains\Bank\Services\ServiceRapprochement;
use App\Domains\Bank\Services\ServiceReleve;
use App\Domains\Core\Models\Entreprise;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Banque de démonstration : un compte bancaire par dossier, des règles d'affectation,
 * et un relevé (janvier → septembre 2026) cohérent avec les écritures du journal BQ1,
 * augmenté de frais bancaires non comptabilisés. Le relevé est importé et rapproché
 * automatiquement ; les frais restent « à traiter » pour la démonstration.
 */
class DemoBanqueSeeder extends Seeder
{
    public function run(ServiceReleve $releves, ServiceRapprochement $rapprochement): void
    {
        foreach (Entreprise::withoutGlobalScopes()->orderBy('id')->get() as $entreprise) {
            $compte = self::creerCompteBancaire($entreprise);

            $chemin = tempnam(sys_get_temp_dir(), 'releve').'.csv';
            file_put_contents($chemin, self::releveCsv($entreprise, '2026-09-30'));
            $releves->importer($compte, $compte->format()->firstOrFail(), $chemin, 'releve_BIAT_2026-01_09.csv', null);
            @unlink($chemin);

            $rapprochement->automatique($compte, 5);
        }
    }

    /** Compte bancaire BIAT sur 532 / BQ1 avec les règles d'affectation usuelles. */
    public static function creerCompteBancaire(Entreprise $entreprise): CompteBancaire
    {
        $id = fn (string $table, string $col, string $val) => (int) DB::table($table)->where('entreprise_id', $entreprise->id)->where($col, $val)->value('id');

        $compte = CompteBancaire::withoutGlobalScopes()->create([
            'cabinet_id' => $entreprise->cabinet_id,
            'entreprise_id' => $entreprise->id,
            'libelle' => 'BIAT compte courant',
            'banque' => 'BIAT',
            'rib' => '08'.str_pad((string) $entreprise->id, 18, '0', STR_PAD_LEFT),
            'compte_id' => $id('plan_comptable', 'numero', '532'),
            'journal_id' => $id('journaux', 'code', 'BQ1'),
            'format_releve_id' => FormatReleve::withoutGlobalScopes()->where('cabinet_id', $entreprise->cabinet_id)->where('code', 'STD')->value('id'),
        ]);

        foreach ([
            ['Frais de tenue de compte', 'COMMISSION', '627', 'Frais bancaires', 10],
            ['Agios', 'AGIOS', '651', 'Agios bancaires', 20],
            ['Timbre sur chèque', 'TIMBRE', '627', 'Frais bancaires', 30],
        ] as [$nom, $motif, $numero, $libelle, $priorite]) {
            RegleAffectation::withoutGlobalScopes()->create([
                'cabinet_id' => $entreprise->cabinet_id, 'entreprise_id' => $entreprise->id,
                'nom' => $nom, 'motif' => $motif, 'mode' => 'contient', 'sens' => 'sortie',
                'compte_id' => $id('plan_comptable', 'numero', $numero), 'libelle' => $libelle, 'priorite' => $priorite,
            ]);
        }

        return $compte;
    }

    /**
     * Relevé CSV (format STD) : mouvements BQ1 jusqu'à la date (date de valeur +1 à +2 jours),
     * plus une commission mensuelle et des agios trimestriels. Solde à partir des à-nouveaux.
     */
    public static function releveCsv(Entreprise $entreprise, string $jusquAu): string
    {
        $mouvements = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('journaux as j', 'j.id', '=', 'e.journal_id')
            ->join('plan_comptable as c', 'c.id', '=', 'l.compte_id')
            ->where('e.entreprise_id', $entreprise->id)->where('c.numero', '532')
            ->whereRaw('DATE(e.date) <= ?', [$jusquAu])
            ->orderBy('e.date')->orderBy('e.id')
            ->get(['e.date', 'e.libelle', 'e.reference', 'l.debit', 'l.credit', 'j.type']);

        $solde = BigDecimal::zero();
        $lignes = [];
        foreach ($mouvements as $i => $m) {
            $debit532 = Montant::de((string) $m->debit);
            $credit532 = Montant::de((string) $m->credit);
            if ($m->type === 'a_nouveaux') {
                $solde = $solde->plus($debit532)->minus($credit532); // solde d'ouverture, pas un mouvement du relevé

                continue;
            }
            $date = Carbon::parse($m->date)->addDays(1 + $i % 2);
            // Vu de la banque : un débit du 532 est un crédit du relevé (entrée d'argent)
            $lignes[] = [$date, strtoupper('VIR '.$m->libelle), $m->reference ?? '', $credit532, $debit532];
        }

        foreach (range(1, (int) Carbon::parse($jusquAu)->month) as $mois) {
            $lignes[] = [Carbon::create(2026, $mois, 28), 'COMMISSION TENUE DE COMPTE', '', Montant::de('15.000'), BigDecimal::zero()];
            if ($mois % 3 === 0) {
                $lignes[] = [Carbon::create(2026, $mois, 30), 'AGIOS DEBITEURS TRIMESTRE', '', Montant::de('42.750'), BigDecimal::zero()];
            }
        }
        usort($lignes, fn ($a, $b) => $a[0] <=> $b[0]);

        $csv = "Date;Libellé;Référence;Débit;Crédit;Solde\n";
        foreach ($lignes as [$date, $libelle, $ref, $debit, $credit]) {
            $solde = $solde->minus($debit)->plus($credit);
            $f = fn (BigDecimal $v) => $v->isZero() ? '' : str_replace('.', ',', Montant::texte($v));
            $csv .= implode(';', [$date->format('d/m/Y'), str_replace(';', ' ', $libelle), $ref, $f($debit), $f($credit), str_replace('.', ',', Montant::texte($solde))])."\n";
        }

        return $csv;
    }
}
