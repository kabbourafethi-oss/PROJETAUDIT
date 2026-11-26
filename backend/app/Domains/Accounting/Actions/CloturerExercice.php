<?php

namespace App\Domains\Accounting\Actions;

use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Enums\StatutEcriture;
use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Core\Actions\CreerExercice;
use App\Domains\Core\Enums\StatutExercice;
use App\Domains\Core\Enums\StatutPeriode;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\Exercice;
use App\Domains\Core\Models\Periode;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Clôture d'un exercice et génération des à-nouveaux dans l'exercice suivant.
 *
 * - Préalables : exercice ouvert, aucune écriture au brouillard.
 * - L'exercice suivant est créé s'il n'existe pas (même durée, dates contiguës).
 * - À-nouveaux : une écriture validée dans le journal d'à-nouveaux, à la première date de N+1,
 *   reprenant le solde de chaque compte de bilan (classes 1 à 5), détaillé par tiers pour les
 *   comptes collectifs (le lettrage peut se poursuivre), et le résultat (classes 6-7) sur le
 *   compte de résultat paramétré (128 par défaut).
 * - Périodes et exercice passent à « clôturé » : plus aucune saisie possible.
 */
final class CloturerExercice
{
    public const COMPTE_RESULTAT_DEFAUT = '128';

    public function __construct(
        private readonly EnregistrerEcriture $enregistrer,
        private readonly ValiderEcritures $valider,
        private readonly CreerExercice $creerExercice,
    ) {}

    /**
     * Contrôles préalables, sans rien modifier.
     *
     * @return array<string, mixed>
     */
    public function controles(Exercice $exercice): array
    {
        $brouillards = Ecriture::withoutGlobalScopes()->where('exercice_id', $exercice->id)->where('statut', StatutEcriture::Brouillard->value)->count();
        $suivant = $this->suivant($exercice);
        $resultat = $this->resultat($exercice);

        return [
            'exercice' => $exercice->code,
            'statut' => $exercice->statut->value,
            'brouillards' => $brouillards,
            'exercice_suivant' => $suivant?->code,
            'exercice_suivant_a_creer' => $suivant === null,
            'resultat' => Montant::texte($resultat),
            'compte_resultat' => $this->compteResultat($exercice->loadMissing('entreprise.cabinet')->entreprise)->numero ?? self::COMPTE_RESULTAT_DEFAUT,
            'peut_cloturer' => $exercice->statut === StatutExercice::Ouvert && $brouillards === 0,
        ];
    }

    /** @return array{exercice_suivant: string, lignes_a_nouveaux: int, resultat: string} */
    public function executer(Exercice $exercice, int $userId): array
    {
        if ($exercice->statut !== StatutExercice::Ouvert) {
            throw ValidationException::withMessages(['exercice' => "L'exercice {$exercice->code} est déjà clôturé."]);
        }
        $brouillards = Ecriture::withoutGlobalScopes()->where('exercice_id', $exercice->id)->where('statut', StatutEcriture::Brouillard->value)->count();
        if ($brouillards > 0) {
            throw ValidationException::withMessages(['exercice' => "{$brouillards} écriture(s) au brouillard : validez-les ou supprimez-les avant de clôturer."]);
        }

        $entreprise = $exercice->loadMissing('entreprise.cabinet')->entreprise;
        $journal = Journal::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('type', 'a_nouveaux')->where('actif', true)->first()
            ?? throw ValidationException::withMessages(['exercice' => "Aucun journal d'à-nouveaux actif dans ce dossier."]);
        $compteResultat = $this->compteResultat($entreprise)
            ?? throw ValidationException::withMessages(['exercice' => 'Le compte de résultat '.self::COMPTE_RESULTAT_DEFAUT.' est absent du plan comptable.']);

        return DB::transaction(function () use ($exercice, $entreprise, $journal, $compteResultat, $userId) {
            $suivant = $this->suivant($exercice) ?? $this->creerSuivant($exercice);
            if ($suivant->statut !== StatutExercice::Ouvert) {
                throw ValidationException::withMessages(['exercice' => "L'exercice suivant {$suivant->code} est clôturé."]);
            }

            $this->supprimerANouveaux($suivant);

            $lignes = $this->lignesANouveaux($exercice, $entreprise);
            $resultat = $this->resultat($exercice);
            if (! $resultat->isZero()) {
                // Bénéfice (C − D > 0) au crédit du compte de résultat, perte au débit
                $lignes[] = [
                    'compte_id' => $compteResultat->id, 'tiers_id' => null, 'libelle' => "Résultat de l'exercice {$exercice->code}",
                    'debit' => $resultat->isNegative() ? Montant::texte($resultat->negated()) : '0', 'credit' => $resultat->isPositive() ? Montant::texte($resultat) : '0',
                ];
            }

            if (count($lignes) >= 2) {
                $an = $this->enregistrer->executer($suivant, [
                    'journal_id' => $journal->id,
                    'date' => $suivant->date_debut->toDateString(),
                    'libelle' => "À-nouveaux {$suivant->code} (clôture {$exercice->code})",
                    'lignes' => $lignes,
                ], null, SourceEcriture::ANouveaux, $userId);
                $this->valider->executer($entreprise->id, [$an->id], $userId);
            }

            Periode::withoutGlobalScopes()->where('exercice_id', $exercice->id)->update(['statut' => StatutPeriode::Cloturee->value]);
            $exercice->update(['statut' => StatutExercice::Cloture]);
            activity('cloture')->performedOn($exercice)->log("Clôture de l'exercice {$exercice->code}");

            return ['exercice_suivant' => $suivant->code, 'lignes_a_nouveaux' => count($lignes), 'resultat' => Montant::texte($resultat)];
        });
    }

    /** Réouverture : supprime les à-nouveaux générés dans l'exercice suivant (s'il est encore ouvert). */
    public function rouvrir(Exercice $exercice): void
    {
        if ($exercice->statut !== StatutExercice::Cloture) {
            throw ValidationException::withMessages(['exercice' => "L'exercice {$exercice->code} n'est pas clôturé."]);
        }
        $suivant = $this->suivant($exercice);
        if ($suivant && $suivant->statut !== StatutExercice::Ouvert) {
            throw ValidationException::withMessages(['exercice' => "Rouvrez d'abord l'exercice suivant {$suivant->code}."]);
        }

        DB::transaction(function () use ($exercice, $suivant) {
            if ($suivant) {
                $this->supprimerANouveaux($suivant);
            }
            Periode::withoutGlobalScopes()->where('exercice_id', $exercice->id)->update(['statut' => StatutPeriode::Ouverte->value]);
            $exercice->update(['statut' => StatutExercice::Ouvert]);
            activity('cloture')->performedOn($exercice)->log("Réouverture de l'exercice {$exercice->code}");
        });
    }

    /** Résultat de l'exercice : crédit − débit des classes 6 et 7. */
    public function resultat(Exercice $exercice): BigDecimal
    {
        return Montant::de((string) DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('plan_comptable as c', 'c.id', '=', 'l.compte_id')
            ->where('e.exercice_id', $exercice->id)->whereIn('c.classe', [6, 7])
            ->selectRaw('COALESCE(SUM(l.credit) - SUM(l.debit), 0) AS r')->value('r'));
    }

    /**
     * Soldes des comptes de bilan (classes 1 à 5), par tiers sur les comptes collectifs.
     *
     * @return list<array<string, mixed>>
     */
    private function lignesANouveaux(Exercice $exercice, Entreprise $entreprise): array
    {
        $soldes = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('plan_comptable as c', 'c.id', '=', 'l.compte_id')
            ->where('e.exercice_id', $exercice->id)->whereBetween('c.classe', [1, 5])
            ->groupBy('l.compte_id', 'c.numero', 'c.collectif', 'l.tiers_id')
            ->selectRaw('l.compte_id, c.numero, c.collectif, l.tiers_id, SUM(l.debit) - SUM(l.credit) AS solde')
            ->orderBy('c.numero')->get();

        $lignes = [];
        foreach ($soldes as $s) {
            $solde = Montant::de((string) $s->solde);
            if ($solde->isZero()) {
                continue;
            }
            $lignes[] = [
                'compte_id' => (int) $s->compte_id,
                'tiers_id' => $s->collectif ? ($s->tiers_id ? (int) $s->tiers_id : null) : null,
                'libelle' => "À-nouveau {$s->numero}",
                'debit' => $solde->isPositive() ? Montant::texte($solde) : '0',
                'credit' => $solde->isNegative() ? Montant::texte($solde->negated()) : '0',
            ];
        }

        return $lignes;
    }

    /**
     * Supprime les à-nouveaux générés (écritures validées, donc hors garde-fou du modèle :
     * opération volontairement limitée aux écritures de source « a_nouveaux » d'un exercice ouvert).
     */
    private function supprimerANouveaux(Exercice $suivant): void
    {
        $ids = Ecriture::withoutGlobalScopes()->where('exercice_id', $suivant->id)->where('source', SourceEcriture::ANouveaux->value)->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }
        $lettrees = DB::table('lignes_ecriture')->whereIn('ecriture_id', $ids)->where(fn ($q) => $q->whereNotNull('lettrage_id')->orWhereNotNull('rapprochement_id'))->exists();
        if ($lettrees) {
            throw ValidationException::withMessages(['exercice' => "Des lignes d'à-nouveaux de {$suivant->code} sont lettrées ou rapprochées : délettrez-les avant de régénérer les à-nouveaux."]);
        }
        DB::table('lignes_ecriture')->whereIn('ecriture_id', $ids)->delete();
        DB::table('ecritures')->whereIn('id', $ids)->delete();
    }

    private function suivant(Exercice $exercice): ?Exercice
    {
        return Exercice::withoutGlobalScopes()->where('exercice_precedent_id', $exercice->id)->first();
    }

    private function creerSuivant(Exercice $exercice): Exercice
    {
        $debut = $exercice->date_fin->copy()->addDay();
        $mois = (int) round($exercice->date_debut->diffInMonths($exercice->date_fin->copy()->addDay()));
        $fin = $debut->copy()->addMonthsNoOverflow(max(1, $mois))->subDay();
        $code = ctype_digit($exercice->code) ? (string) ((int) $exercice->code + 1) : $debut->format('Y');

        return $this->creerExercice->executer($exercice->loadMissing('entreprise')->entreprise, $code, $debut, $fin);
    }

    private function compteResultat(Entreprise $entreprise): ?Compte
    {
        $numero = (string) ($entreprise->cabinet->parametres['compte_resultat'] ?? self::COMPTE_RESULTAT_DEFAUT);

        return Compte::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('numero', $numero)->first();
    }
}
