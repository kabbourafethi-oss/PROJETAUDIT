<?php

namespace App\Domains\Accounting\Services\Etats;

use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Balance générale ou auxiliaire (8 colonnes : ouverture, mouvements, cumuls, soldes).
 *
 * L'agrégation se fait en SQL (index entreprise/exercice/date) ; les soldes sont calculés
 * en décimal exact. « Ouverture » = mouvements de l'exercice antérieurs à la date de début
 * (dont le journal d'à-nouveaux).
 */
final class Balance
{
    /**
     * @return array{lignes: list<array<string, mixed>>, totaux: array<string, string>, equilibree: bool}
     */
    public function calculer(FiltresEtat $f, bool $auxiliaire = false): array
    {
        $du = $f->duTexte();
        $au = $f->auTexte();

        $q = $f->requeteLignes()
            ->whereRaw('DATE(e.date) <= ?', [$au])
            ->selectRaw(
                'SUM(CASE WHEN DATE(e.date) < ? THEN l.debit ELSE 0 END) AS ouv_d,
                 SUM(CASE WHEN DATE(e.date) < ? THEN l.credit ELSE 0 END) AS ouv_c,
                 SUM(CASE WHEN DATE(e.date) >= ? THEN l.debit ELSE 0 END) AS mvt_d,
                 SUM(CASE WHEN DATE(e.date) >= ? THEN l.credit ELSE 0 END) AS mvt_c',
                [$du, $du, $du, $du],
            );

        if ($auxiliaire) {
            $q->join('tiers as t', 't.id', '=', 'l.tiers_id')
                ->addSelect(['t.id as id', 't.code as numero', 't.nom as libelle', 'c.numero as compte', DB::raw('c.classe as classe')])
                ->groupBy('t.id', 't.code', 't.nom', 'c.numero', 'c.classe')
                ->orderBy('c.numero')->orderBy('t.code');
        } else {
            $q->addSelect(['c.id as id', 'c.numero', 'c.libelle', 'c.classe'])
                ->groupBy('c.id', 'c.numero', 'c.libelle', 'c.classe')
                ->orderBy('c.numero');
        }

        $totaux = array_fill_keys(['ouv_d', 'ouv_c', 'mvt_d', 'mvt_c', 'cum_d', 'cum_c', 'solde_d', 'solde_c'], BigDecimal::zero());
        $lignes = [];

        foreach ($q->get() as $r) {
            $v = [
                'ouv_d' => Montant::de((string) $r->ouv_d),
                'ouv_c' => Montant::de((string) $r->ouv_c),
                'mvt_d' => Montant::de((string) $r->mvt_d),
                'mvt_c' => Montant::de((string) $r->mvt_c),
            ];
            // Ouverture présentée en solde (débiteur ou créditeur)
            $ouv = $v['ouv_d']->minus($v['ouv_c']);
            $v['ouv_d'] = $ouv->isPositive() ? $ouv : BigDecimal::zero();
            $v['ouv_c'] = $ouv->isNegative() ? $ouv->negated() : BigDecimal::zero();
            $v['cum_d'] = $v['ouv_d']->plus($v['mvt_d']);
            $v['cum_c'] = $v['ouv_c']->plus($v['mvt_c']);
            $solde = $v['cum_d']->minus($v['cum_c']);
            $v['solde_d'] = $solde->isPositive() ? $solde : BigDecimal::zero();
            $v['solde_c'] = $solde->isNegative() ? $solde->negated() : BigDecimal::zero();

            if ($v['cum_d']->isZero() && $v['cum_c']->isZero()) {
                continue;
            }

            foreach ($v as $cle => $montant) {
                $totaux[$cle] = $totaux[$cle]->plus($montant);
            }

            $lignes[] = [
                'id' => (int) $r->id,
                'numero' => $r->numero,
                'libelle' => $r->libelle,
                'classe' => (int) $r->classe,
                'compte' => $auxiliaire ? $r->compte : null,
            ] + array_map(fn (BigDecimal $m) => Montant::texte($m), $v);
        }

        return [
            'lignes' => $lignes,
            'totaux' => array_map(fn (BigDecimal $m) => Montant::texte($m), $totaux),
            'equilibree' => $totaux['mvt_d']->isEqualTo($totaux['mvt_c'])
                && $totaux['solde_d']->isEqualTo($totaux['solde_c']),
        ];
    }
}
