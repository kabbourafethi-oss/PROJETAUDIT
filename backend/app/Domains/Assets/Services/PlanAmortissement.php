<?php

namespace App\Domains\Assets\Services;

use App\Domains\Assets\Models\Immobilisation;
use App\Domains\Core\Models\Exercice;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Plan d'amortissement d'une immobilisation, découpé selon les exercices du dossier
 * (prolongés à la même date anniversaire au-delà des exercices existants).
 *
 * Règles (⚠ à faire valider, docs/SEEDS_A_VERIFIER.md) :
 *  - linéaire : annuité = VO / durée ; prorata temporis AU JOUR la première année
 *    (et l'année de cession) ; la dernière annuité solde la valeur d'origine ;
 *  - dégressif : taux = (1 / durée) × coefficient paramétré ; prorata EN MOIS la première
 *    année (mois de mise en service inclus) ; bascule en linéaire dès que l'annuité linéaire
 *    sur la durée restante dépasse l'annuité dégressive ;
 *  - aucune dotation au-delà de la date de cession.
 */
final class PlanAmortissement
{
    private const ECHELLE_CALCUL = 10;

    /**
     * @return list<array{exercice: string, debut: string, fin: string, base: string, dotation: string, cumul: string, vnc: string, exercice_id: ?int}>
     */
    public function calculer(Immobilisation $immo): array
    {
        $immo->loadMissing('famille');
        $vo = Montant::de($immo->valeur_origine);
        $mes = $immo->date_mise_en_service->copy()->startOfDay();
        $fin = $immo->date_cession?->copy()->startOfDay();
        $duree = max(1, $immo->duree_annees);

        $coefficient = null;
        if ($immo->methode === 'degressif') {
            $coefficient = ParametresImmobilisations::coefficient($immo->cabinet()->firstOrFail(), $duree)
                ?? throw ValidationException::withMessages(['methode' => "Pas de coefficient dégressif pour une durée de {$duree} an(s)."]);
        }

        $lignes = [];
        $cumul = BigDecimal::zero();
        $lineaireBascule = null;   // annuité linéaire figée après bascule (dégressif)
        $rang = 0;

        foreach ($this->periodes($immo->entreprise_id, $mes) as $p) {
            if ($cumul->isGreaterThanOrEqualTo($vo) || ($fin && $p['debut']->gt($fin))) {
                break;
            }
            $rang++;
            $vnc = $vo->minus($cumul);
            $debutEffectif = $mes->gt($p['debut']) ? $mes : $p['debut'];
            $finEffective = $fin && $fin->lt($p['fin']) ? $fin : $p['fin'];
            $joursPeriode = (int) $p['debut']->diffInDays($p['fin']) + 1;
            $fractionJours = BigDecimal::of((int) $debutEffectif->diffInDays($finEffective) + 1)->dividedBy($joursPeriode, self::ECHELLE_CALCUL, RoundingMode::HalfUp);

            if ($coefficient === null) {
                $dotation = $vo->dividedBy($duree, self::ECHELLE_CALCUL, RoundingMode::HalfUp)->multipliedBy($fractionJours);
            } else {
                $taux = BigDecimal::of($coefficient)->dividedBy($duree, self::ECHELLE_CALCUL, RoundingMode::HalfUp);
                $restantes = max(1, $duree - ($rang - 1));
                if ($lineaireBascule === null) {
                    $degressif = $vnc->multipliedBy($taux);
                    $lineaire = $vnc->dividedBy($restantes, self::ECHELLE_CALCUL, RoundingMode::HalfUp);
                    if ($rang > 1 && $lineaire->isGreaterThanOrEqualTo($degressif)) {
                        $lineaireBascule = $lineaire;
                    }
                }
                $annuelle = $lineaireBascule ?? $vnc->multipliedBy($taux);
                // Première année : prorata en mois ; année de cession : prorata en jours
                $fraction = $rang === 1
                    ? BigDecimal::of($this->moisEntre($debutEffectif, $p['fin']))->dividedBy(12, self::ECHELLE_CALCUL, RoundingMode::HalfUp)
                    : $fractionJours;
                if ($rang === 1 && $fin && $fin->lt($p['fin'])) {
                    $fraction = BigDecimal::of($this->moisEntre($debutEffectif, $fin))->dividedBy(12, self::ECHELLE_CALCUL, RoundingMode::HalfUp);
                }
                $dotation = $annuelle->multipliedBy($fraction);
            }

            $dotation = $dotation->toScale(Montant::DECIMALES, RoundingMode::HalfUp);
            // Dernière annuité (ou dépassement d'arrondi) : on solde exactement la VO
            if ($dotation->isGreaterThan($vnc) || ($fin === null && $this->estDerniere($immo, $p['fin'], $coefficient !== null, $rang, $duree))) {
                $dotation = $vnc;
            }
            $cumul = $cumul->plus($dotation);

            $lignes[] = [
                'exercice' => $p['code'],
                'exercice_id' => $p['id'],
                'debut' => $p['debut']->toDateString(),
                'fin' => $p['fin']->toDateString(),
                'base' => Montant::texte($vnc),
                'dotation' => Montant::texte($dotation),
                'cumul' => Montant::texte($cumul),
                'vnc' => Montant::texte($vo->minus($cumul)),
            ];
        }

        return $lignes;
    }

    /** Dotation théorique de l'exercice jusqu'à une date (prorata en jours de la ligne du plan). */
    public function dotationJusquAu(Immobilisation $immo, Exercice $exercice, Carbon $date): BigDecimal
    {
        $ligne = collect($this->calculer($immo))->first(fn ($l) => $l['debut'] === $exercice->date_debut->toDateString());
        if (! $ligne) {
            return BigDecimal::zero();
        }

        $debut = Carbon::parse(max($ligne['debut'], $immo->date_mise_en_service->toDateString()));
        $finLigne = Carbon::parse($ligne['fin']);
        if ($immo->date_cession && $immo->date_cession->lt($finLigne)) {
            $finLigne = $immo->date_cession->copy();
        }
        if ($date->gte($finLigne)) {
            return Montant::de($ligne['dotation']);
        }
        if ($date->lt($debut)) {
            return BigDecimal::zero();
        }

        $fraction = BigDecimal::of((int) $debut->diffInDays($date) + 1)->dividedBy((int) $debut->diffInDays($finLigne) + 1, self::ECHELLE_CALCUL, RoundingMode::HalfUp);

        return Montant::de($ligne['dotation'])->multipliedBy($fraction)->toScale(Montant::DECIMALES, RoundingMode::HalfUp);
    }

    /** Cumul théorique des amortissements jusqu'à une date incluse. */
    public function cumulAu(Immobilisation $immo, Carbon $date): BigDecimal
    {
        $cumul = BigDecimal::zero();
        foreach ($this->calculer($immo) as $l) {
            if (Carbon::parse($l['fin'])->lte($date)) {
                $cumul = $cumul->plus(Montant::de($l['dotation']));
            } elseif (Carbon::parse($l['debut'])->lte($date)) {
                $exercice = new Exercice(['date_debut' => $l['debut'], 'date_fin' => $l['fin']]);
                $cumul = $cumul->plus($this->dotationJusquAu($immo, $exercice, $date));
            }
        }

        return $cumul;
    }

    /**
     * Périodes annuelles alignées sur les exercices du dossier, à partir de celle qui contient $depuis.
     *
     * @return \Generator<array{id: ?int, code: string, debut: Carbon, fin: Carbon}>
     */
    private function periodes(int $entrepriseId, Carbon $depuis): \Generator
    {
        $exercices = Exercice::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)->orderBy('date_debut')->get();
        $reference = $exercices->last();
        $debut = $reference
            ? $reference->date_debut->copy()->setYear($depuis->year)
            : $depuis->copy()->startOfYear();
        while ($debut->gt($depuis)) {
            $debut->subYear();
        }

        for ($i = 0; $i < 120; $i++) {
            $existant = $exercices->first(fn (Exercice $x) => $x->date_debut->lte($debut) && $x->date_fin->gte($debut));
            if ($existant) {
                yield ['id' => $existant->id, 'code' => $existant->code, 'debut' => $existant->date_debut->copy(), 'fin' => $existant->date_fin->copy()];
                $debut = $existant->date_fin->copy()->addDay();
            } else {
                $fin = $debut->copy()->addYear()->subDay();
                yield ['id' => null, 'code' => (string) $fin->year, 'debut' => $debut->copy(), 'fin' => $fin];
                $debut = $fin->copy()->addDay();
            }
        }
    }

    /** Nombre de mois civils de $debut à $fin, mois de début inclus. */
    private function moisEntre(Carbon $debut, Carbon $fin): int
    {
        return max(1, ($fin->year - $debut->year) * 12 + $fin->month - $debut->month + 1);
    }

    /** La période qui se termine à $finPeriode est-elle la dernière du plan ? */
    private function estDerniere(Immobilisation $immo, Carbon $finPeriode, bool $degressif, int $rang, int $duree): bool
    {
        if ($degressif) {
            return $rang >= $duree;
        }

        return $finPeriode->gte($immo->date_mise_en_service->copy()->addYearsNoOverflow($duree)->subDay());
    }
}
