<?php

namespace App\Domains\Accounting\Services\Etats;

use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Grand livre général (par compte) ou auxiliaire (par tiers), avec report à nouveau
 * et solde progressif. Sert aussi à l'interrogation d'un compte.
 */
final class GrandLivre
{
    /** Au-delà, l'utilisateur doit restreindre la période ou les comptes. */
    public const MAX_LIGNES = 20000;

    /**
     * @return list<array{id: int, numero: string, libelle: string, report: string, lignes: list<array<string, mixed>>, total_debit: string, total_credit: string, solde: string}>
     */
    public function calculer(FiltresEtat $f, ?int $compteId = null, ?int $tiersId = null, bool $auxiliaire = false): array
    {
        $du = $f->duTexte();
        $au = $f->auTexte();
        $cle = $auxiliaire ? 'l.tiers_id' : 'l.compte_id';

        $base = fn () => $f->requeteLignes()
            ->when($compteId, fn ($q) => $q->where('l.compte_id', $compteId))
            ->when($tiersId, fn ($q) => $q->where('l.tiers_id', $tiersId))
            ->when($auxiliaire, fn ($q) => $q->whereNotNull('l.tiers_id'));

        // Reports : soldes antérieurs à la période, dans l'exercice
        $reports = $base()
            ->whereRaw('DATE(e.date) < ?', [$du])
            ->groupBy($cle)
            ->selectRaw("{$cle} AS cle, SUM(l.debit) AS d, SUM(l.credit) AS c")
            ->get()
            ->keyBy('cle');

        $requete = $base()
            ->whereRaw('DATE(e.date) BETWEEN ? AND ?', [$du, $au])
            ->join('journaux as j', 'j.id', '=', 'e.journal_id')
            ->leftJoin('tiers as t', 't.id', '=', 'l.tiers_id')
            ->select([
                DB::raw("{$cle} AS cle"), 'l.id', 'l.ecriture_id', 'l.libelle', 'l.debit', 'l.credit', 'l.lettrage_id', 'l.echeance',
                'e.date', 'e.numero_piece', 'e.reference', 'e.statut', 'j.code as journal',
                'c.numero as compte_numero', 'c.libelle as compte_libelle', 't.code as tiers_code', 't.nom as tiers_nom',
            ])
            ->orderBy($auxiliaire ? 't.code' : 'c.numero')
            ->orderBy('e.date')->orderBy('j.code')->orderBy('e.numero_piece')->orderBy('l.ordre');

        if ((clone $requete)->count() > self::MAX_LIGNES) {
            throw ValidationException::withMessages(['du' => 'Trop de lignes : restreignez la période ou la plage de comptes.']);
        }

        $comptes = [];
        foreach ($requete->get() as $r) {
            $id = (int) $r->cle;
            if (! isset($comptes[$id])) {
                $report = isset($reports[$id]) ? Montant::de((string) $reports[$id]->d)->minus(Montant::de((string) $reports[$id]->c)) : BigDecimal::zero();
                $comptes[$id] = [
                    'id' => $id,
                    'numero' => $auxiliaire ? (string) $r->tiers_code : (string) $r->compte_numero,
                    'libelle' => $auxiliaire ? (string) $r->tiers_nom : (string) $r->compte_libelle,
                    'report' => $report,
                    'solde' => $report,
                    'total_debit' => BigDecimal::zero(),
                    'total_credit' => BigDecimal::zero(),
                    'lignes' => [],
                ];
            }

            $c = &$comptes[$id];
            $debit = Montant::de((string) $r->debit);
            $credit = Montant::de((string) $r->credit);
            $c['solde'] = $c['solde']->plus($debit)->minus($credit);
            $c['total_debit'] = $c['total_debit']->plus($debit);
            $c['total_credit'] = $c['total_credit']->plus($credit);
            $c['lignes'][] = [
                'id' => (int) $r->id,
                'ecriture_id' => (int) $r->ecriture_id,
                'date' => substr((string) $r->date, 0, 10),
                'journal' => $r->journal,
                'numero_piece' => (int) $r->numero_piece,
                'reference' => $r->reference,
                'libelle' => $r->libelle,
                'compte' => $r->compte_numero,
                'tiers' => $r->tiers_code,
                'debit' => Montant::texte($debit),
                'credit' => Montant::texte($credit),
                'solde' => Montant::texte($c['solde']),
                'lettre' => $r->lettrage_id !== null,
                'statut' => $r->statut,
            ];
            unset($c);
        }

        // Comptes ayant seulement un report (aucun mouvement sur la période)
        foreach ($reports as $id => $r) {
            if (! isset($comptes[(int) $id])) {
                $solde = Montant::de((string) $r->d)->minus(Montant::de((string) $r->c));
                if ($solde->isZero()) {
                    continue;
                }
                $info = $auxiliaire
                    ? DB::table('tiers')->where('id', $id)->first(['code as numero', 'nom as libelle'])
                    : DB::table('plan_comptable')->where('id', $id)->first(['numero', 'libelle']);
                $comptes[(int) $id] = [
                    'id' => (int) $id, 'numero' => (string) $info?->numero, 'libelle' => (string) $info?->libelle,
                    'report' => $solde, 'solde' => $solde, 'total_debit' => BigDecimal::zero(), 'total_credit' => BigDecimal::zero(), 'lignes' => [],
                ];
            }
        }

        usort($comptes, fn ($a, $b) => strcmp($a['numero'], $b['numero']));

        return array_map(fn ($c) => [
            'id' => $c['id'],
            'numero' => $c['numero'],
            'libelle' => $c['libelle'],
            'report' => Montant::texte($c['report']),
            'lignes' => $c['lignes'],
            'total_debit' => Montant::texte($c['total_debit']),
            'total_credit' => Montant::texte($c['total_credit']),
            'solde' => Montant::texte($c['solde']),
        ], $comptes);
    }
}
