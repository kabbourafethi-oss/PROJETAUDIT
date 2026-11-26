<?php

namespace App\Domains\Tax\Services;

use App\Domains\Payroll\Models\BulletinPaie;
use App\Domains\Tax\Models\DeclarationMensuelle;
use App\Domains\Tax\Models\LigneDeclarationMensuelle;
use App\Domains\Tax\Models\RubriqueDm;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Calcul d'une déclaration mensuelle au brouillard.
 *
 * Montant d'une rubrique : mouvements des lignes affectées (compte), cumul des bulletins validés
 * du mois (paie : montant de la rubrique de paie source) ou saisie conservée (fixe).
 * Assiette : montant × 100 ÷ taux (retenue_taux), brut des bulletins (paie), saisie (fixe).
 * TVA : collectée − déductible − crédit reporté du mois précédent ; un solde négatif devient le
 * crédit de TVA reporté sur le mois suivant.
 */
final class CalculDm
{
    public function __construct(private readonly LignesDm $lignesDm) {}

    public function recalculer(DeclarationMensuelle $d): DeclarationMensuelle
    {
        $rubriques = $this->rubriques($d->entreprise_id, $d->annee, $d->mois);
        $lignes = $this->lignesDm->pour($d->entreprise_id, $d->annee, $d->mois, $rubriques);
        $parRubrique = LignesDm::totaux($lignes);
        $saisies = $d->lignes()->where('saisie', true)->get()->keyBy('code');
        $bulletins = BulletinPaie::withoutGlobalScopes()->where('entreprise_id', $d->entreprise_id)
            ->where('annee', $d->annee)->where('mois', $d->mois)->where('statut', 'valide')->get();
        $brutPaie = $bulletins->reduce(fn (BigDecimal $a, BulletinPaie $b) => $a->plus(Montant::de($b->brut)), BigDecimal::zero());

        $nouvelles = [];
        $retenues = BigDecimal::zero();
        $taxes = BigDecimal::zero();
        $tvaNette = BigDecimal::zero();

        foreach ($rubriques as $r) {
            $saisie = $saisies->get($r->code);
            $montant = match ($r->type_montant) {
                'compte' => $parRubrique[$r->id] ?? BigDecimal::zero(),
                'paie' => $bulletins->reduce(fn (BigDecimal $a, BulletinPaie $b) => $a->plus(Montant::de((string) ($b->montants[$r->source_paie] ?? '0'))), BigDecimal::zero()),
                default => Montant::de($saisie !== null ? (string) $saisie->montant : '0'),
            };
            $assiette = match ($r->type_assiette) {
                'retenue_taux' => $r->taux && ! BigDecimal::of((string) $r->taux)->isZero()
                    ? $montant->multipliedBy(100)->dividedBy(BigDecimal::of((string) $r->taux), Montant::DECIMALES, RoundingMode::HalfUp)
                    : BigDecimal::zero(),
                'paie' => $brutPaie,
                'fixe' => Montant::de($saisie !== null ? (string) $saisie->assiette : '0'),
                default => BigDecimal::zero(),
            };

            match ($r->section) {
                'tva' => $tvaNette = $tvaNette->plus($montant->multipliedBy($r->signe)),
                'taxe' => $taxes = $taxes->plus($montant),
                default => $retenues = $retenues->plus($montant),
            };

            $nouvelles[] = [
                'rubrique_dm_id' => $r->id, 'ordre' => $r->ordre, 'code' => $r->code, 'libelle' => $r->libelle, 'section' => $r->section,
                'code_rapport' => $r->code_rapport, 'assiette' => Montant::texte($assiette), 'taux' => $r->taux,
                'montant' => Montant::texte($montant), 'saisie' => $saisie !== null,
            ];
        }

        $anterieur = $this->creditTvaAnterieur($d);
        $netTva = $tvaNette->minus($anterieur);
        $tvaDue = $netTva->isNegative() ? BigDecimal::zero() : $netTva;
        $reporte = $netTva->isNegative() ? $netTva->negated() : BigDecimal::zero();

        $brouillard = DB::table('ecritures')->where('entreprise_id', $d->entreprise_id)->where('statut', 'brouillard')
            ->whereRaw('DATE(date) BETWEEN ? AND ?', [Carbon::create($d->annee, $d->mois, 1)->toDateString(), Carbon::create($d->annee, $d->mois, 1)->endOfMonth()->toDateString()])
            ->count();

        return DB::transaction(function () use ($d, $nouvelles, $retenues, $taxes, $tvaDue, $anterieur, $reporte, $brouillard, $lignes) {
            // Mise à jour en place (identifiants stables pour la saisie), lignes des rubriques disparues retirées
            $existantes = $d->lignes()->get()->keyBy('code');
            foreach ($nouvelles as $n) {
                $l = $existantes->pull($n['code']);
                $l ? $l->update($n) : $d->lignes()->create($n);
            }
            $existantes->each->delete();
            $d->update([
                'total_retenues' => Montant::texte($retenues),
                'tva_due' => Montant::texte($tvaDue),
                'credit_tva_anterieur' => Montant::texte($anterieur),
                'credit_tva_reporte' => Montant::texte($reporte),
                'total_taxes' => Montant::texte($taxes),
                'total_a_payer' => Montant::texte($retenues->plus($tvaDue)->plus($taxes)),
                'lignes_brouillard' => $brouillard,
                'lignes_non_affectees' => $lignes->filter(fn ($l) => $l->rubrique_id === null && ! $l->exclue)->count(),
            ]);

            return $d->load('lignes');
        });
    }

    /** @return Collection<int, RubriqueDm> rubriques actives et en vigueur sur le mois */
    public function rubriques(int $entrepriseId, int $annee, int $mois): Collection
    {
        $debut = Carbon::create($annee, $mois, 1)->toDateString();

        return RubriqueDm::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)->where('actif', true)
            ->where(fn ($q) => $q->whereNull('effet_fin')->orWhereDate('effet_fin', '>=', $debut))
            ->orderBy('ordre')->orderBy('code')->get();
    }

    /** Crédit de TVA reporté par la dernière déclaration clôturée du mois précédent. */
    private function creditTvaAnterieur(DeclarationMensuelle $d): BigDecimal
    {
        $precedent = Carbon::create($d->annee, $d->mois, 1)->subMonth();
        $credit = DeclarationMensuelle::withoutGlobalScopes()->where('entreprise_id', $d->entreprise_id)
            ->where('annee', $precedent->year)->where('mois', $precedent->month)->where('statut', 'cloturee')
            ->orderByDesc('version')->value('credit_tva_reporte');

        return Montant::de($credit !== null ? (string) $credit : '0');
    }

    /** Ligne saisie à la main : montant et assiette des rubriques « fixe ». */
    public function saisir(LigneDeclarationMensuelle $ligne, ?string $assiette, ?string $montant): void
    {
        $ligne->update(array_filter([
            'assiette' => $assiette !== null ? Montant::texte(Montant::de($assiette)) : null,
            'montant' => $montant !== null ? Montant::texte(Montant::de($montant)) : null,
        ], fn ($v) => $v !== null) + ['saisie' => true]);
    }
}
