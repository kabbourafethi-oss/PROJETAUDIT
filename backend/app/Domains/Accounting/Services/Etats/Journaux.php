<?php

namespace App\Domains\Accounting\Services\Etats;

use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;

/**
 * Consultation des journaux : centralisateur (totaux par journal et par mois).
 * Le détail des pièces passe par la liste des écritures filtrée par journal.
 */
final class Journaux
{
    /**
     * @return array{lignes: list<array<string, mixed>>, totaux: array{debit: string, credit: string}}
     */
    public function centralisateur(FiltresEtat $f): array
    {
        // Agrégation par jour en SQL (portable SQLite/MySQL), puis par mois en PHP.
        $rows = $f->requeteLignes()
            ->join('journaux as j', 'j.id', '=', 'e.journal_id')
            ->whereRaw('DATE(e.date) BETWEEN ? AND ?', [$f->duTexte(), $f->auTexte()])
            ->groupBy('j.id', 'j.code', 'j.libelle', 'e.date')
            ->selectRaw('j.id, j.code, j.libelle, e.date, SUM(l.debit) AS d, SUM(l.credit) AS c, COUNT(DISTINCT e.id) AS n')
            ->get();

        $groupes = [];
        foreach ($rows as $r) {
            $mois = Carbon::parse($r->date)->format('Y-m');
            $cle = "{$r->code}|{$mois}";
            $groupes[$cle] ??= ['journal_id' => (int) $r->id, 'journal' => $r->code, 'libelle' => $r->libelle, 'mois' => $mois, 'pieces' => 0, 'debit' => BigDecimal::zero(), 'credit' => BigDecimal::zero()];
            $groupes[$cle]['debit'] = $groupes[$cle]['debit']->plus(Montant::de((string) $r->d));
            $groupes[$cle]['credit'] = $groupes[$cle]['credit']->plus(Montant::de((string) $r->c));
            $groupes[$cle]['pieces'] += (int) $r->n;
        }
        ksort($groupes);

        $totalD = BigDecimal::zero();
        $totalC = BigDecimal::zero();
        $lignes = [];
        foreach ($groupes as $g) {
            $totalD = $totalD->plus($g['debit']);
            $totalC = $totalC->plus($g['credit']);
            $lignes[] = ['debit' => Montant::texte($g['debit']), 'credit' => Montant::texte($g['credit'])] + $g;
        }

        return ['lignes' => $lignes, 'totaux' => ['debit' => Montant::texte($totalD), 'credit' => Montant::texte($totalC)]];
    }
}
