<?php

namespace App\Domains\Payroll\Services;

use App\Domains\Payroll\Models\Conge;
use App\Domains\Payroll\Models\ParametresPaie;
use App\Domains\Payroll\Models\Pointage;
use App\Domains\Payroll\Models\Salarie;
use Illuminate\Support\Carbon;

/**
 * Éléments variables déduits du pointage et des absences du mois. Ils servent de valeurs par
 * défaut au calcul du bulletin : une valeur saisie sur le bulletin les remplace.
 *
 *  HEURES_TRAV, HS_125, HS_175 ← pointage du mois ;
 *  JOURS_ABSENCE ← jours ouvrés des absences non payées validées tombant dans le mois.
 */
final class ElementsAutomatiques
{
    /** @return array<string, string> */
    public function pour(Salarie $salarie, int $annee, int $mois): array
    {
        $elements = [];

        $p = Pointage::withoutGlobalScopes()->where('salarie_id', $salarie->id)->where('annee', $annee)->where('mois', $mois)->first();
        if ($p !== null) {
            $elements['HEURES_TRAV'] = (string) $p->heures_normales;
            $elements['HS_125'] = (string) $p->hs_125;
            $elements['HS_175'] = (string) $p->hs_175;
        }

        $debut = Carbon::create($annee, $mois, 1);
        $fin = $debut->copy()->endOfMonth()->startOfDay();
        $joursSemaine = (int) (ParametresPaie::withoutGlobalScopes()->where('entreprise_id', $salarie->entreprise_id)->value('jours_semaine') ?? 6);

        $absences = Conge::withoutGlobalScopes()
            ->where('salarie_id', $salarie->id)->where('statut', 'valide')->whereIn('nature', Conge::NON_PAYEES)
            ->whereDate('date_debut', '<=', $fin->toDateString())->whereDate('date_fin', '>=', $debut->toDateString())
            ->get();
        if ($absences->isNotEmpty()) {
            $jours = 0;
            foreach ($absences as $a) {
                $jours += self::joursOuvres($a->date_debut->max($debut), $a->date_fin->min($fin), $joursSemaine);
            }
            $elements['JOURS_ABSENCE'] = (string) $jours;
        }

        return $elements;
    }

    /** Jours ouvrés entre deux dates incluses (dimanche chômé ; samedi aussi en semaine de 5 jours). */
    public static function joursOuvres(Carbon $debut, Carbon $fin, int $joursSemaine = 6): int
    {
        $n = 0;
        for ($d = $debut->copy()->startOfDay(); $d->lte($fin); $d->addDay()) {
            if ($d->isSunday() || ($joursSemaine <= 5 && $d->isSaturday())) {
                continue;
            }
            $n++;
        }

        return $n;
    }
}
