<?php

namespace App\Domains\Assets\Services;

use App\Domains\Accounting\Actions\EnregistrerEcriture;
use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Assets\Models\Dotation;
use App\Domains\Assets\Models\Immobilisation;
use App\Domains\Core\Models\Exercice;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Comptabilisation des dotations aux amortissements d'un exercice, jusqu'à une date
 * (fin d'exercice = annuel ; fin de mois = mensuel).
 *
 * Idempotent : on ne comptabilise que l'écart entre la dotation théorique à la date
 * et ce qui a déjà été comptabilisé dans l'exercice. Une écriture OD au brouillard par
 * passage, une ligne débit 68x / crédit 28x par famille.
 */
final class ComptabilisationDotations
{
    public function __construct(
        private readonly PlanAmortissement $plan,
        private readonly EnregistrerEcriture $enregistrer,
    ) {}

    /**
     * Ce qui reste à comptabiliser, par immobilisation.
     *
     * @param  list<int>|null  $immobilisationIds  restreindre (cession)
     * @return list<array{immobilisation: Immobilisation, theorique: string, deja: string, a_comptabiliser: string}>
     */
    public function calculer(Exercice $exercice, Carbon $jusquAu, ?array $immobilisationIds = null): array
    {
        if ($jusquAu->lt($exercice->date_debut) || $jusquAu->gt($exercice->date_fin)) {
            throw ValidationException::withMessages(['jusqu_au' => "La date doit être comprise dans l'exercice {$exercice->code}."]);
        }

        $immos = Immobilisation::withoutGlobalScopes()->with('famille')
            ->where('entreprise_id', $exercice->entreprise_id)
            ->whereDate('date_mise_en_service', '<=', $jusquAu->toDateString())
            ->where(fn ($q) => $q->whereNull('date_cession')->orWhereDate('date_cession', '>=', $exercice->date_debut->toDateString()))
            ->when($immobilisationIds !== null, fn ($q) => $q->whereIn('id', $immobilisationIds))
            ->orderBy('code')->get();

        $deja = Dotation::where('exercice_id', $exercice->id)->whereIn('immobilisation_id', $immos->pluck('id'))
            ->groupBy('immobilisation_id')->selectRaw('immobilisation_id, SUM(montant) AS m')->pluck('m', 'immobilisation_id');

        $resultat = [];
        foreach ($immos as $immo) {
            $theorique = $this->plan->dotationJusquAu($immo, $exercice, $jusquAu);
            $dejaComptabilise = Montant::de((string) ($deja[$immo->id] ?? '0'));
            $reste = $theorique->minus($dejaComptabilise);
            $resultat[] = [
                'immobilisation' => $immo,
                'theorique' => Montant::texte($theorique),
                'deja' => Montant::texte($dejaComptabilise),
                'a_comptabiliser' => Montant::texte($reste->isNegative() ? BigDecimal::zero() : $reste),
            ];
        }

        return $resultat;
    }

    /**
     * Génère l'écriture de dotation (brouillard) et les dotations associées.
     *
     * @param  list<int>|null  $immobilisationIds
     * @return array{ecriture_id: ?int, montant: string, immobilisations: int}
     */
    public function generer(Exercice $exercice, Carbon $jusquAu, ?int $userId, ?array $immobilisationIds = null, ?string $libelle = null): array
    {
        $aPasser = collect($this->calculer($exercice, $jusquAu, $immobilisationIds))
            ->filter(fn ($l) => Montant::de($l['a_comptabiliser'])->isPositive())->values();

        if ($aPasser->isEmpty()) {
            return ['ecriture_id' => null, 'montant' => '0.000', 'immobilisations' => 0];
        }

        $journal = Journal::withoutGlobalScopes()->where('entreprise_id', $exercice->entreprise_id)->where('type', 'od')->where('actif', true)->orderBy('id')->first()
            ?? throw ValidationException::withMessages(['journal' => "Aucun journal d'opérations diverses actif dans ce dossier."]);

        return DB::transaction(function () use ($aPasser, $exercice, $jusquAu, $userId, $journal, $libelle) {
            $lignes = $this->lignesParFamille($aPasser);
            $ecriture = $this->enregistrer->executer($exercice, [
                'journal_id' => $journal->id,
                'date' => $jusquAu->toDateString(),
                'libelle' => $libelle ?? 'Dotations aux amortissements au '.$jusquAu->format('d/m/Y'),
                'lignes' => $lignes,
            ], null, SourceEcriture::Immobilisation, $userId);

            foreach ($aPasser as $l) {
                Dotation::create([
                    'immobilisation_id' => $l['immobilisation']->id,
                    'exercice_id' => $exercice->id,
                    'ecriture_id' => $ecriture->id,
                    'jusqu_au' => $jusquAu,
                    'montant' => $l['a_comptabiliser'],
                ]);
            }

            return [
                'ecriture_id' => $ecriture->id,
                'montant' => Montant::texte(Montant::somme($aPasser->pluck('a_comptabiliser'))),
                'immobilisations' => $aPasser->count(),
            ];
        });
    }

    /**
     * Débit compte de dotation / crédit compte d'amortissement, cumulés par famille.
     *
     * @param  Collection<int, array{immobilisation: Immobilisation, theorique: string, deja: string, a_comptabiliser: string}>  $aPasser
     * @return list<array<string, mixed>>
     */
    private function lignesParFamille(Collection $aPasser): array
    {
        $lignes = [];
        foreach ($aPasser->groupBy(fn ($l) => $l['immobilisation']->famille_id) as $groupe) {
            $famille = $groupe->first()['immobilisation']->famille;
            $montant = Montant::texte(Montant::somme($groupe->pluck('a_comptabiliser')));
            $lignes[] = ['compte_id' => $famille->compte_dotation_id, 'libelle' => "Dotation {$famille->libelle}", 'debit' => $montant, 'credit' => '0'];
            $lignes[] = ['compte_id' => $famille->compte_amortissement_id, 'libelle' => "Amortissement {$famille->libelle}", 'debit' => '0', 'credit' => $montant];
        }

        return $lignes;
    }
}
