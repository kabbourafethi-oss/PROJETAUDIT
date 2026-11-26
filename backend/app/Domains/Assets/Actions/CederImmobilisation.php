<?php

namespace App\Domains\Assets\Actions;

use App\Domains\Accounting\Actions\EnregistrerEcriture;
use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Assets\Models\Immobilisation;
use App\Domains\Assets\Services\ComptabilisationDotations;
use App\Domains\Assets\Services\ParametresImmobilisations;
use App\Domains\Assets\Services\PlanAmortissement;
use App\Domains\Core\Models\Exercice;
use App\Support\Montant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cession (ou mise au rebut, prix 0) d'une immobilisation :
 *  1. dotation complémentaire jusqu'à la date de cession ;
 *  2. écriture de sortie : débit amortissements cumulés + débit contrepartie (prix),
 *     crédit valeur d'origine, et plus-value (crédit) ou moins-value (débit) sur les comptes paramétrés.
 */
final class CederImmobilisation
{
    public function __construct(
        private readonly ComptabilisationDotations $dotations,
        private readonly PlanAmortissement $plan,
        private readonly EnregistrerEcriture $enregistrer,
    ) {}

    /** @return array{vnc: string, cumul: string, resultat: string, ecriture_id: int} */
    public function executer(Immobilisation $immo, Carbon $date, string $prix, ?int $compteContrepartieId, int $userId): array
    {
        if ($immo->estCedee()) {
            throw ValidationException::withMessages(['date_cession' => 'Cette immobilisation est déjà cédée.']);
        }
        if ($date->lt($immo->date_mise_en_service)) {
            throw ValidationException::withMessages(['date_cession' => 'La date de cession précède la mise en service.']);
        }
        $prixCession = Montant::de($prix);
        if ($prixCession->isPositive() && ! $compteContrepartieId) {
            throw ValidationException::withMessages(['compte_contrepartie_id' => 'Indiquez le compte qui reçoit le prix de cession (banque, créance…).']);
        }

        $exercice = Exercice::withoutGlobalScopes()->where('entreprise_id', $immo->entreprise_id)
            ->whereDate('date_debut', '<=', $date->toDateString())->whereDate('date_fin', '>=', $date->toDateString())->first()
            ?? throw ValidationException::withMessages(['date_cession' => 'Aucun exercice ne couvre cette date.']);

        $parametres = ParametresImmobilisations::pour($immo->cabinet()->firstOrFail());
        $compte = fn (string $numero) => Compte::withoutGlobalScopes()->where('entreprise_id', $immo->entreprise_id)->where('numero', $numero)->value('id')
            ?? throw ValidationException::withMessages(['compte' => "Le compte {$numero} (plus/moins-value de cession) est absent du plan comptable."]);

        return DB::transaction(function () use ($immo, $date, $prixCession, $compteContrepartieId, $userId, $exercice, $parametres, $compte) {
            $immo->update(['date_cession' => $date, 'prix_cession' => Montant::texte($prixCession)]);
            $immo->load('famille');

            // 1. Dotation complémentaire de l'exercice jusqu'à la date de cession
            $this->dotations->generer($exercice, $date, $userId, [$immo->id], "Dotation complémentaire — cession {$immo->code}");

            // 2. Sortie de l'actif
            $vo = Montant::de($immo->valeur_origine);
            $cumul = $this->plan->cumulAu($immo, $date);
            $vnc = $vo->minus($cumul);
            $resultat = $prixCession->minus($vnc);   // > 0 : plus-value

            $lignes = [];
            if ($cumul->isPositive()) {
                $lignes[] = ['compte_id' => $immo->famille->compte_amortissement_id, 'libelle' => "Amortissements cumulés {$immo->code}", 'debit' => Montant::texte($cumul), 'credit' => '0'];
            }
            if ($prixCession->isPositive()) {
                $lignes[] = ['compte_id' => $compteContrepartieId, 'libelle' => "Prix de cession {$immo->code}", 'debit' => Montant::texte($prixCession), 'credit' => '0'];
            }
            $lignes[] = ['compte_id' => $immo->famille->compte_immobilisation_id, 'libelle' => "Sortie {$immo->libelle}", 'debit' => '0', 'credit' => Montant::texte($vo)];
            if ($resultat->isPositive()) {
                $lignes[] = ['compte_id' => $compte($parametres['compte_plus_value']), 'libelle' => "Plus-value de cession {$immo->code}", 'debit' => '0', 'credit' => Montant::texte($resultat)];
            } elseif ($resultat->isNegative()) {
                $lignes[] = ['compte_id' => $compte($parametres['compte_moins_value']), 'libelle' => "Moins-value de cession {$immo->code}", 'debit' => Montant::texte($resultat->negated()), 'credit' => '0'];
            }

            $journal = Journal::withoutGlobalScopes()->where('entreprise_id', $immo->entreprise_id)->where('type', 'od')->where('actif', true)->orderBy('id')->firstOrFail();
            $ecriture = $this->enregistrer->executer($exercice, [
                'journal_id' => $journal->id,
                'date' => $date->toDateString(),
                'libelle' => "Cession {$immo->code} — {$immo->libelle}",
                'lignes' => $lignes,
            ], null, SourceEcriture::Immobilisation, $userId);

            $immo->update(['ecriture_cession_id' => $ecriture->id]);

            return ['vnc' => Montant::texte($vnc), 'cumul' => Montant::texte($cumul), 'resultat' => Montant::texte($resultat), 'ecriture_id' => $ecriture->id];
        });
    }

    /** Annule une cession dont l'écriture est encore au brouillard (la dotation complémentaire reste à supprimer si besoin). */
    public function annuler(Immobilisation $immo): void
    {
        if (! $immo->estCedee()) {
            throw ValidationException::withMessages(['cession' => "Cette immobilisation n'est pas cédée."]);
        }
        $ecriture = $immo->ecriture_cession_id ? Ecriture::withoutGlobalScopes()->find($immo->ecriture_cession_id) : null;
        if ($ecriture?->estValidee()) {
            throw ValidationException::withMessages(['cession' => "L'écriture de cession est validée : contrepassez-la avant d'annuler la cession."]);
        }

        DB::transaction(function () use ($immo, $ecriture) {
            $ecriture?->delete();
            $immo->update(['date_cession' => null, 'prix_cession' => null, 'ecriture_cession_id' => null]);
        });
    }
}
