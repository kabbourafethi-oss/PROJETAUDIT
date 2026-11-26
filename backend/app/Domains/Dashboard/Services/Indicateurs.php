<?php

namespace App\Domains\Dashboard\Services;

use App\Domains\Core\Models\Cabinet;
use App\Domains\Core\Models\Exercice;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Indicateurs du tableau de bord, calculés sur un périmètre de dossiers
 * (tous les dossiers accessibles, ou le dossier en cours).
 */
final class Indicateurs
{
    /** Catégories de lettrage selon le type du compte. */
    private const CATEGORIES = ['client' => 'clients', 'fournisseur' => 'fournisseurs'];

    /**
     * Lignes non lettrées des comptes lettrables, par dossier et par catégorie.
     *
     * @param  list<int>  $dossiers
     * @return array{total: int, dossiers_concernes: int, dossiers_total: int, categories: array<string, int>, par_dossier: list<array<string, mixed>>}
     */
    public function lettrage(array $dossiers): array
    {
        $rows = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('plan_comptable as c', 'c.id', '=', 'l.compte_id')
            ->join('entreprises as en', 'en.id', '=', 'e.entreprise_id')
            ->whereIn('e.entreprise_id', $dossiers)
            ->where('c.lettrable', true)
            ->whereNull('l.lettrage_id')
            ->groupBy('e.entreprise_id', 'en.code', 'en.raison_sociale', 'en.couleur', 'c.type')
            ->selectRaw('e.entreprise_id, en.code, en.raison_sociale, en.couleur, c.type, COUNT(*) AS n, COUNT(DISTINCT l.compte_id) AS comptes')
            ->get();

        $categories = ['clients' => 0, 'fournisseurs' => 0, 'debiteurs_crediteurs' => 0];
        $parDossier = [];
        foreach ($rows as $r) {
            $cat = self::CATEGORIES[$r->type] ?? 'debiteurs_crediteurs';
            $categories[$cat] += (int) $r->n;
            $parDossier[$r->entreprise_id] ??= [
                'entreprise_id' => (int) $r->entreprise_id, 'code' => $r->code, 'raison_sociale' => $r->raison_sociale, 'couleur' => $r->couleur,
                'comptes' => 0, 'lignes' => 0, 'clients' => 0, 'fournisseurs' => 0, 'debiteurs_crediteurs' => 0,
            ];
            $parDossier[$r->entreprise_id][$cat] += (int) $r->n;
            $parDossier[$r->entreprise_id]['lignes'] += (int) $r->n;
            $parDossier[$r->entreprise_id]['comptes'] += (int) $r->comptes;
        }

        $liste = array_values($parDossier);
        usort($liste, fn ($a, $b) => $b['lignes'] <=> $a['lignes']);

        return [
            'total' => array_sum($categories),
            'dossiers_concernes' => count($liste),
            'dossiers_total' => count($dossiers),
            'categories' => $categories,
            'par_dossier' => $liste,
        ];
    }

    /**
     * Relevés bancaires à traiter et dossiers sans relevé récent.
     *
     * @param  list<int>  $dossiers
     * @return array<string, mixed>
     */
    public function releves(array $dossiers, Cabinet $cabinet): array
    {
        $seuil = ParametresCabinet::seuilReleve($cabinet);
        $aujourdhui = Carbon::today();

        $comptes = DB::table('comptes_bancaires as cb')
            ->join('entreprises as en', 'en.id', '=', 'cb.entreprise_id')
            ->whereIn('cb.entreprise_id', $dossiers)->where('cb.actif', true)
            ->leftJoin('releves as r', 'r.compte_bancaire_id', '=', 'cb.id')
            ->groupBy('cb.entreprise_id', 'en.code', 'en.raison_sociale', 'en.couleur')
            ->selectRaw('cb.entreprise_id, en.code, en.raison_sociale, en.couleur, MAX(r.date_fin) AS dernier')
            ->get()->keyBy('entreprise_id');

        $aTraiter = DB::table('lignes_releve as l')
            ->join('comptes_bancaires as cb', 'cb.id', '=', 'l.compte_bancaire_id')
            ->whereIn('cb.entreprise_id', $dossiers)->where('l.statut', 'a_traiter')
            ->groupBy('cb.entreprise_id')
            ->selectRaw('cb.entreprise_id, COUNT(*) AS lignes, COUNT(DISTINCT l.releve_id) AS releves')
            ->get()->keyBy('entreprise_id');

        $liste = [];
        $sansReleve = [];
        foreach ($comptes as $id => $c) {
            $t = $aTraiter->get($id);
            $dernier = $c->dernier ? Carbon::parse($c->dernier) : null;
            if ($t) {
                $liste[] = [
                    'entreprise_id' => (int) $id, 'code' => $c->code, 'raison_sociale' => $c->raison_sociale, 'couleur' => $c->couleur,
                    'releves' => (int) $t->releves, 'lignes' => (int) $t->lignes, 'dernier_releve' => $dernier?->toDateString(),
                ];
            }
            $jours = $dernier ? (int) $dernier->diffInDays($aujourdhui) : null;
            if ($jours === null || $jours > $seuil) {
                $sansReleve[] = ['entreprise_id' => (int) $id, 'code' => $c->code, 'raison_sociale' => $c->raison_sociale, 'jours' => $jours];
            }
        }
        usort($liste, fn ($a, $b) => $b['lignes'] <=> $a['lignes']);
        usort($sansReleve, fn ($a, $b) => ($b['jours'] ?? PHP_INT_MAX) <=> ($a['jours'] ?? PHP_INT_MAX));

        return [
            'releves_non_traites' => array_sum(array_column($liste, 'releves')),
            'lignes_a_rapprocher' => array_sum(array_column($liste, 'lignes')),
            'par_dossier' => $liste,
            'seuil_jours' => $seuil,
            'sans_releve' => $sansReleve,
        ];
    }

    /**
     * Chiffre d'affaires (comptes 70) et résultat (classes 7 − 6) par mois de l'exercice, N et N−1.
     *
     * @return array<string, mixed>
     */
    public function caResultat(Exercice $exercice): array
    {
        $serieN = $this->seriesMensuelles($exercice);
        $precedent = $exercice->precedent;
        $serieN1 = $precedent ? $this->seriesMensuelles($precedent) : null;

        $mois = [];
        foreach ($serieN as $i => $m) {
            $mois[] = [
                'rang' => $i + 1,
                'mois' => $m['mois'],
                'ca' => $m['ca'],
                'resultat' => $m['resultat'],
                'ca_n1' => $serieN1[$i]['ca'] ?? null,
                'resultat_n1' => $serieN1[$i]['resultat'] ?? null,
            ];
        }

        $somme = fn (array $s, string $cle) => Montant::texte(Montant::somme(array_column($s, $cle)));

        return [
            'exercice' => $exercice->code,
            'exercice_precedent' => $precedent?->code,
            'mois' => $mois,
            'totaux' => [
                'ca' => $somme($serieN, 'ca'), 'resultat' => $somme($serieN, 'resultat'),
                'ca_n1' => $serieN1 ? $somme($serieN1, 'ca') : null, 'resultat_n1' => $serieN1 ? $somme($serieN1, 'resultat') : null,
            ],
        ];
    }

    /** Résultat cumulé de l'exercice (brouillard compris). */
    public function resultat(Exercice $exercice): string
    {
        return Montant::texte(Montant::somme(array_column($this->seriesMensuelles($exercice), 'resultat')));
    }

    /**
     * @return list<array{mois: string, ca: string, resultat: string}>
     */
    private function seriesMensuelles(Exercice $exercice): array
    {
        // Agrégation par jour (portable SQLite / MySQL), regroupée par mois en PHP
        $rows = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('plan_comptable as c', 'c.id', '=', 'l.compte_id')
            ->where('e.exercice_id', $exercice->id)
            ->whereIn('c.classe', [6, 7])
            ->groupBy('e.date', 'c.classe')
            ->selectRaw("e.date, c.classe, SUM(l.credit) - SUM(l.debit) AS net, SUM(CASE WHEN c.numero LIKE '70%' THEN l.credit - l.debit ELSE 0 END) AS ca")
            ->get();

        $series = [];
        $curseur = $exercice->date_debut->copy()->startOfMonth();
        while ($curseur->lte($exercice->date_fin)) {
            $series[$curseur->format('Y-m')] = ['mois' => $curseur->format('Y-m'), 'ca' => BigDecimal::zero(), 'resultat' => BigDecimal::zero()];
            $curseur->addMonthNoOverflow();
        }

        foreach ($rows as $r) {
            $cle = Carbon::parse($r->date)->format('Y-m');
            if (! isset($series[$cle])) {
                continue;
            }
            // Produits (7) et charges (6) : crédit − débit donne directement leur contribution au résultat
            $series[$cle]['resultat'] = $series[$cle]['resultat']->plus(Montant::de((string) $r->net));
            $series[$cle]['ca'] = $series[$cle]['ca']->plus(Montant::de((string) $r->ca));
        }

        return array_values(array_map(fn ($s) => ['mois' => $s['mois'], 'ca' => Montant::texte($s['ca']), 'resultat' => Montant::texte($s['resultat'])], $series));
    }

    /**
     * Prochaines échéances fiscales et sociales (paramétrées par le cabinet).
     *
     * @return list<array{code: string, libelle: string, date: string, jours: int}>
     */
    public function echeancier(Cabinet $cabinet, int $horizonJours = 75): array
    {
        $aujourdhui = Carbon::today();
        $limite = $aujourdhui->copy()->addDays($horizonJours);
        $resultat = [];

        foreach (ParametresCabinet::echeances($cabinet) as $e) {
            $curseur = $aujourdhui->copy()->startOfMonth();
            while ($curseur->lte($limite)) {
                if ($e['mois'] === null || in_array($curseur->month, $e['mois'], true)) {
                    $date = $curseur->copy()->day(min($e['jour'], $curseur->daysInMonth));
                    if ($date->gte($aujourdhui) && $date->lte($limite)) {
                        $resultat[] = ['code' => $e['code'], 'libelle' => $e['libelle'], 'date' => $date->toDateString(), 'jours' => (int) $aujourdhui->diffInDays($date)];
                    }
                }
                $curseur->addMonthNoOverflow();
            }
        }

        usort($resultat, fn ($a, $b) => strcmp($a['date'], $b['date']));

        return $resultat;
    }
}
