<?php

namespace App\Domains\Accounting\Services;

use App\Domains\Accounting\Enums\FormuleModele;
use App\Domains\Accounting\Enums\SensCompte;
use App\Domains\Accounting\Models\LigneModeleEcriture;
use App\Domains\Accounting\Models\ModeleEcriture;
use App\Domains\Accounting\Models\TauxTaxe;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * Calcule les lignes d'une écriture à partir d'un modèle et d'un montant TTC.
 *
 * Règles retenues (⚠ à faire valider par un expert-comptable, voir docs/SEEDS_A_VERIFIER.md) :
 *   base         = TTC − timbre
 *   HT           = base / ((1 + FODEC) × (1 + TVA))
 *   FODEC        = HT × taux FODEC
 *   TVA          = (HT + FODEC) × taux TVA
 *   HT ajusté    = base − FODEC − TVA      (l'écart d'arrondi est absorbé par le HT)
 *   RS           = TTC × taux RS
 *   Net à payer  = TTC − RS
 * Les taux sont lus dans la table taux_taxes, en vigueur à la date de la pièce.
 */
final class GenerateurModele
{
    /**
     * @return list<array{compte_id: int|null, tiers_id: int|null, libelle: string, debit: string, credit: string}>
     */
    public function generer(ModeleEcriture $modele, string $ttc, string $date, ?int $tiersId, ?string $libelle): array
    {
        $modele->loadMissing('lignes.compte');
        $montantTtc = Montant::de($ttc);

        if (! $montantTtc->isPositive()) {
            throw ValidationException::withMessages(['ttc' => 'Le montant TTC doit être positif.']);
        }

        $taux = fn (FormuleModele $f): ?TauxTaxe => ($code = $modele->lignes->firstWhere('formule', $f)?->taux_taxe_code)
            ? $this->taux($modele->cabinet_id, $code, $date)
            : null;

        $timbre = Montant::de($taux(FormuleModele::Timbre)?->montant_fixe);
        $tFodec = (string) ($taux(FormuleModele::Fodec)->taux ?? '0');
        $tTva = (string) ($taux(FormuleModele::Tva)->taux ?? '0');
        $tRs = (string) ($taux(FormuleModele::Rs)->taux ?? '0');

        $base = $montantTtc->minus($timbre);
        $diviseur = BigDecimal::one()->plus(BigDecimal::of($tFodec)->dividedBy(100, 10, RoundingMode::HalfUp))
            ->multipliedBy(BigDecimal::one()->plus(BigDecimal::of($tTva)->dividedBy(100, 10, RoundingMode::HalfUp)));
        $ht = $base->dividedBy($diviseur, Montant::DECIMALES, RoundingMode::HalfUp);
        $fodec = Montant::pourcentage($ht, $tFodec);
        $tva = Montant::pourcentage($ht->plus($fodec), $tTva);
        $ht = $base->minus($fodec)->minus($tva);
        $rs = Montant::pourcentage($montantTtc, $tRs);

        $montants = [
            FormuleModele::Ttc->value => $montantTtc,
            FormuleModele::Net->value => $montantTtc->minus($rs),
            FormuleModele::Ht->value => $ht,
            FormuleModele::Tva->value => $tva,
            FormuleModele::Fodec->value => $fodec,
            FormuleModele::Timbre->value => $timbre,
            FormuleModele::Rs->value => $rs,
        ];

        $libelle = $libelle ?: $modele->libelle;
        $calcul = [];

        foreach ($modele->lignes as $l) {
            $montant = $l->formule === FormuleModele::Prorata
                ? $montantTtc->multipliedBy(BigDecimal::of((string) ($l->coefficient ?? '0')))->toScale(Montant::DECIMALES, RoundingMode::HalfUp)
                : $montants[$l->formule->value];
            if ($montant->isZero()) {
                continue;
            }
            $calcul[] = ['ligne' => $l, 'montant' => $montant];
        }

        $calcul = $this->equilibrerProrata($calcul);

        return array_map(fn (array $c) => [
            'compte_id' => $c['ligne']->compte_id,
            'tiers_id' => $c['ligne']->compte?->collectif ? $tiersId : null,
            'libelle' => $c['ligne']->libelle ?: $libelle,
            'debit' => $c['ligne']->sens === SensCompte::Debit ? Montant::texte($c['montant']) : '0.000',
            'credit' => $c['ligne']->sens === SensCompte::Credit ? Montant::texte($c['montant']) : '0.000',
        ], $calcul);
    }

    /**
     * Les arrondis au millime des lignes « prorata » peuvent créer un écart d'équilibre :
     * il est absorbé par la plus grosse ligne prorata.
     *
     * @param  list<array{ligne: LigneModeleEcriture, montant: BigDecimal}>  $calcul
     * @return list<array{ligne: LigneModeleEcriture, montant: BigDecimal}>
     */
    private function equilibrerProrata(array $calcul): array
    {
        $prorata = array_filter($calcul, fn (array $c) => $c['ligne']->formule === FormuleModele::Prorata);
        if ($prorata === []) {
            return $calcul;
        }

        $ecart = BigDecimal::zero(); // débit − crédit
        foreach ($calcul as $c) {
            $ecart = $c['ligne']->sens === SensCompte::Debit ? $ecart->plus($c['montant']) : $ecart->minus($c['montant']);
        }
        if ($ecart->isZero()) {
            return $calcul;
        }

        $cle = array_key_first($prorata);
        foreach ($prorata as $i => $c) {
            if ($c['montant']->isGreaterThan($calcul[$cle]['montant'])) {
                $cle = $i;
            }
        }
        $calcul[$cle]['montant'] = $calcul[$cle]['ligne']->sens === SensCompte::Debit
            ? $calcul[$cle]['montant']->minus($ecart)
            : $calcul[$cle]['montant']->plus($ecart);

        return $calcul;
    }

    private function taux(int $cabinetId, string $code, string $date): TauxTaxe
    {
        $taux = TauxTaxe::withoutGlobalScopes()
            ->where('cabinet_id', $cabinetId)
            ->where('code', $code)
            ->enVigueurLe($date)
            ->first();

        if ($taux === null) {
            throw ValidationException::withMessages(['modele' => "Aucun taux « {$code} » en vigueur au {$date}."]);
        }

        return $taux;
    }
}
