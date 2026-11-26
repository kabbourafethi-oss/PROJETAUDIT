<?php

namespace App\Domains\Assets\Services;

use App\Domains\Assets\Models\Dotation;
use App\Domains\Assets\Models\Immobilisation;
use App\Domains\Core\Models\Exercice;
use App\Support\Montant;
use Brick\Math\BigDecimal;

/**
 * Tableau des immobilisations et des amortissements d'un exercice, par famille :
 * valeur d'origine, amortissements antérieurs, dotation de l'exercice, cumul, VNC,
 * et dotation déjà comptabilisée (pour repérer ce qui reste à passer).
 */
final class TableauImmobilisations
{
    public function __construct(private readonly PlanAmortissement $plan) {}

    /**
     * @return array{familles: list<array<string, mixed>>, totaux: array<string, string>}
     */
    public function calculer(Exercice $exercice): array
    {
        $debut = $exercice->date_debut->copy();
        $veille = $debut->copy()->subDay();

        $immos = Immobilisation::withoutGlobalScopes()->with('famille')
            ->where('entreprise_id', $exercice->entreprise_id)
            ->whereDate('date_mise_en_service', '<=', $exercice->date_fin->toDateString())
            ->where(fn ($q) => $q->whereNull('date_cession')->orWhereDate('date_cession', '>=', $debut->toDateString()))
            ->orderBy('code')->get();

        $comptabilise = Dotation::where('exercice_id', $exercice->id)->whereIn('immobilisation_id', $immos->pluck('id'))
            ->groupBy('immobilisation_id')->selectRaw('immobilisation_id, SUM(montant) AS m')->pluck('m', 'immobilisation_id');

        $cles = ['valeur_origine', 'anterieurs', 'dotation', 'cumul', 'vnc', 'comptabilise', 'sorties'];
        $totaux = array_fill_keys($cles, BigDecimal::zero());
        $familles = [];

        foreach ($immos->groupBy('famille_id') as $groupe) {
            $famille = $groupe->first()->famille;
            $sous = array_fill_keys($cles, BigDecimal::zero());
            $lignes = [];

            foreach ($groupe as $immo) {
                $vo = Montant::de($immo->valeur_origine);
                $anterieurs = $immo->date_mise_en_service->lte($veille) ? $this->plan->cumulAu($immo, $veille) : BigDecimal::zero();
                $dotation = $this->plan->dotationJusquAu($immo, $exercice, $exercice->date_fin->copy());
                $cumul = $anterieurs->plus($dotation);
                $cedee = $immo->date_cession && $immo->date_cession->lte($exercice->date_fin);
                $valeurs = [
                    'valeur_origine' => $vo,
                    'anterieurs' => $anterieurs,
                    'dotation' => $dotation,
                    'cumul' => $cedee ? BigDecimal::zero() : $cumul,
                    'vnc' => $cedee ? BigDecimal::zero() : $vo->minus($cumul),
                    'comptabilise' => Montant::de((string) ($comptabilise[$immo->id] ?? '0')),
                    'sorties' => $cedee ? $vo : BigDecimal::zero(),
                ];
                foreach ($cles as $k) {
                    $sous[$k] = $sous[$k]->plus($valeurs[$k]);
                }

                $lignes[] = [
                    'id' => $immo->id, 'code' => $immo->code, 'libelle' => $immo->libelle,
                    'date_mise_en_service' => $immo->date_mise_en_service->toDateString(),
                    'methode' => $immo->methode, 'duree_annees' => $immo->duree_annees,
                    'date_cession' => $immo->date_cession?->toDateString(),
                ] + array_map(fn (BigDecimal $m) => Montant::texte($m), $valeurs);
            }

            foreach ($cles as $k) {
                $totaux[$k] = $totaux[$k]->plus($sous[$k]);
            }
            $familles[] = [
                'id' => $famille->id, 'code' => $famille->code, 'libelle' => $famille->libelle,
                'lignes' => $lignes,
                'totaux' => array_map(fn (BigDecimal $m) => Montant::texte($m), $sous),
            ];
        }

        return ['familles' => $familles, 'totaux' => array_map(fn (BigDecimal $m) => Montant::texte($m), $totaux)];
    }
}
