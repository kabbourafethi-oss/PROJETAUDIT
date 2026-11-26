<?php

namespace App\Domains\Payroll\Services;

use App\Domains\Payroll\Models\BulletinPaie;
use App\Domains\Payroll\Models\LigneBulletin;
use App\Domains\Payroll\Models\RubriquePaie;
use App\Domains\Payroll\Models\Salarie;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * États de paie, calculés sur les bulletins VALIDÉS (sauf mention) :
 * journal de paie, récapitulatif par rubrique, déclaration CNSS trimestrielle, cumuls annuels
 * (certificat de retenue IRPP, attestation de salaire) et ordre de virement.
 */
final class EtatsPaie
{
    private const CUMULS = ['brut', 'cot_sal', 'imposable', 'irpp', 'css', 'net', 'cot_pat'];

    /**
     * Journal de paie d'un mois : une ligne par bulletin (brouillards compris, signalés).
     *
     * @return array{lignes: list<array<string, mixed>>, totaux: array<string, string>}
     */
    public function journal(int $entrepriseId, int $annee, int $mois): array
    {
        $bulletins = $this->bulletins($entrepriseId, $annee, [$mois], false);
        $lignes = $bulletins->map(fn (BulletinPaie $b) => [
            'matricule' => $b->salarie->matricule,
            'nom' => $b->salarie->nomComplet(),
            'statut' => $b->statut,
        ] + $this->cumuls($b))->values()->all();

        return ['lignes' => $lignes, 'totaux' => $this->totaux($lignes)];
    }

    /**
     * Total du mois par rubrique (bulletins validés).
     *
     * @return list<array{code: string, libelle: string, sens: string, montant: string, salaries: int}>
     */
    public function recapitulatif(int $entrepriseId, int $annee, int $mois): array
    {
        $ids = $this->bulletins($entrepriseId, $annee, [$mois])->pluck('id');

        return LigneBulletin::query()->whereIn('bulletin_paie_id', $ids)
            ->orderBy('ordre')->get()
            ->groupBy('code')
            ->map(fn (Collection $l) => [
                'code' => (string) $l->first()?->code,
                'libelle' => (string) $l->first()?->libelle,
                'sens' => (string) $l->first()?->sens,
                'montant' => Montant::texte($l->reduce(fn (BigDecimal $a, LigneBulletin $x) => $a->plus(Montant::de($x->montant)), BigDecimal::zero())),
                'salaries' => $l->count(),
            ])->values()->all();
    }

    /**
     * Déclaration trimestrielle des salaires à la CNSS : salaire brut de chaque mois du trimestre
     * par salarié, et cotisations du trimestre.
     *
     * @return array{trimestre: int, mois: list<int>, lignes: list<array<string, mixed>>, totaux: array<string, string>, cotisations: array<string, string>}
     */
    public function cnss(int $entrepriseId, int $annee, int $trimestre): array
    {
        $mois = [3 * $trimestre - 2, 3 * $trimestre - 1, 3 * $trimestre];
        $bulletins = $this->bulletins($entrepriseId, $annee, $mois);

        $lignes = $bulletins->groupBy('salarie_id')->map(function (Collection $bs) use ($mois) {
            /** @var BulletinPaie $premier */
            $premier = $bs->first();
            $s = $premier->salarie;
            $ligne = ['matricule_cnss' => $s->getAttribute('matricule_cnss') ?? '', 'cin' => $s->getAttribute('cin') ?? '', 'nom' => $s->nomComplet()];
            $total = BigDecimal::zero();
            foreach ($mois as $i => $m) {
                /** @var BulletinPaie|null $duMois */
                $duMois = $bs->first(fn (BulletinPaie $b) => $b->mois === $m);
                $brut = Montant::de($duMois !== null ? (string) $duMois->brut : '0');
                $ligne['m'.($i + 1)] = Montant::texte($brut);
                $total = $total->plus($brut);
            }
            $ligne['total'] = Montant::texte($total);

            return $ligne;
        })->sortBy('nom')->values()->all();

        $somme = fn (string $code) => Montant::texte($bulletins->reduce(fn (BigDecimal $a, BulletinPaie $b) => $a->plus(Montant::de((string) ($b->montants[$code] ?? '0'))), BigDecimal::zero()));
        $sal = $somme('CNSS');
        $pat = $somme('CNSS_PAT');
        $at = $somme('ACC_TRAV');

        return [
            'trimestre' => $trimestre,
            'mois' => $mois,
            'lignes' => $lignes,
            'totaux' => $this->totaux($lignes, ['m1', 'm2', 'm3', 'total']),
            'cotisations' => [
                'salariale' => $sal, 'patronale' => $pat, 'accident_travail' => $at,
                'total' => Montant::texte(Montant::de($sal)->plus(Montant::de($pat))->plus(Montant::de($at))),
            ],
        ];
    }

    /**
     * Cumuls annuels d'un salarié (certificat de retenue IRPP, attestation de salaire).
     *
     * @return array{mois: int, premier_mois: ?int, dernier_mois: ?int}&array<string, mixed>
     */
    public function annuel(Salarie $salarie, int $annee): array
    {
        $bulletins = BulletinPaie::withoutGlobalScopes()->where('salarie_id', $salarie->id)->where('annee', $annee)->where('statut', 'valide')->orderBy('mois')->get();
        $cumuls = [];
        foreach (self::CUMULS as $c) {
            $cumuls[$c] = Montant::texte($bulletins->reduce(fn (BigDecimal $a, BulletinPaie $b) => $a->plus(Montant::de($this->cumuls($b)[$c])), BigDecimal::zero()));
        }

        return $cumuls + ['mois' => $bulletins->count(), 'premier_mois' => $bulletins->first()?->mois, 'dernier_mois' => $bulletins->last()?->mois];
    }

    /**
     * Ordre de virement des salaires du mois : salariés payés par virement, avec RIB et net.
     *
     * @return array{virements: list<array<string, mixed>>, autres: list<array<string, mixed>>, total_virements: string, rib_manquants: int}
     */
    public function virement(int $entrepriseId, int $annee, int $mois): array
    {
        $virements = [];
        $autres = [];
        foreach ($this->bulletins($entrepriseId, $annee, [$mois]) as $b) {
            $s = $b->salarie;
            $ligne = ['matricule' => $s->matricule, 'nom' => $s->nomComplet(), 'banque' => $s->getAttribute('banque') ?? '', 'rib' => $s->getAttribute('rib') ?? '', 'net' => Montant::texte(Montant::de($b->net))];
            if (($s->getAttribute('mode_paiement') ?? 'virement') === 'virement') {
                $virements[] = $ligne;
            } else {
                $autres[] = $ligne + ['mode' => $s->getAttribute('mode_paiement')];
            }
        }

        return [
            'virements' => $virements,
            'autres' => $autres,
            'total_virements' => $this->totaux($virements, ['net'])['net'],
            'rib_manquants' => count(array_filter($virements, fn ($l) => $l['rib'] === '')),
        ];
    }

    /**
     * @param  list<int>  $mois
     * @return Collection<int, BulletinPaie>
     */
    private function bulletins(int $entrepriseId, int $annee, array $mois, bool $validesSeulement = true): Collection
    {
        return BulletinPaie::withoutGlobalScopes()
            ->where('entreprise_id', $entrepriseId)->where('annee', $annee)->whereIn('mois', $mois)
            ->when($validesSeulement, fn ($q) => $q->where('statut', 'valide'))
            ->with('salarie')
            ->get()
            ->sortBy(fn (BulletinPaie $b) => $b->salarie->matricule)
            ->values();
    }

    /** @return array<string, string> */
    private function cumuls(BulletinPaie $b): array
    {
        return [
            'brut' => Montant::texte(Montant::de($b->brut)),
            'cot_sal' => Montant::texte(Montant::de($b->cot_sal)),
            'imposable' => Montant::texte(Montant::de($b->imposable)),
            'irpp' => Montant::texte(Montant::de((string) ($b->montants['IRPP'] ?? '0'))),
            'css' => Montant::texte(Montant::de((string) ($b->montants['CSS'] ?? '0'))),
            'net' => Montant::texte(Montant::de($b->net)),
            'cot_pat' => Montant::texte(Montant::de($b->cot_pat)),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lignes
     * @param  list<string>|null  $cles
     * @return array<string, string>
     */
    private function totaux(array $lignes, ?array $cles = null): array
    {
        $totaux = [];
        foreach ($cles ?? self::CUMULS as $c) {
            $totaux[$c] = Montant::texte(array_reduce($lignes, fn (BigDecimal $a, array $l) => $a->plus(Montant::de((string) ($l[$c] ?? '0'))), BigDecimal::zero()));
        }

        return $totaux;
    }

    /** Libellé d'une rubrique pour les exports (repli sur le code). */
    public static function libelleRubrique(int $entrepriseId, string $code): string
    {
        return (string) (RubriquePaie::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)->where('code', $code)->value('libelle') ?? $code);
    }
}
