<?php

namespace App\Domains\Payroll\Services;

use App\Domains\Payroll\Models\Conge;
use App\Domains\Payroll\Models\ParametresPaie;
use App\Domains\Payroll\Models\Salarie;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

/**
 * Solde de congés payés d'une année, à une date : jours acquis (jours par mois × mois de présence
 * commencés, de janvier — ou de l'embauche — jusqu'au mois de la date) moins congés payés pris.
 */
final class SoldeConges
{
    /** @return array{acquis: string, pris: string, solde: string} */
    public function calculer(Salarie $salarie, Carbon $date): array
    {
        $taux = BigDecimal::of((string) (ParametresPaie::withoutGlobalScopes()->where('entreprise_id', $salarie->entreprise_id)->value('jours_conge_mois') ?? '1'));
        $debutAnnee = $date->copy()->startOfYear();
        $debut = $salarie->date_embauche->max($debutAnnee)->copy()->startOfMonth();
        $fin = ($salarie->date_sortie !== null ? $salarie->date_sortie->min($date) : $date)->copy()->startOfMonth();
        $mois = $fin->lt($debut) ? 0 : ($fin->year - $debut->year) * 12 + $fin->month - $debut->month + 1;

        $acquis = $taux->multipliedBy($mois)->toScale(1, RoundingMode::HalfUp);
        $pris = BigDecimal::of((string) (Conge::withoutGlobalScopes()
            ->where('salarie_id', $salarie->id)->where('nature', 'conge_paye')->where('statut', 'valide')
            ->whereYear('date_debut', $date->year)->sum('jours') ?: '0'))->toScale(1);

        return ['acquis' => (string) $acquis, 'pris' => (string) $pris, 'solde' => (string) $acquis->minus($pris)];
    }
}
