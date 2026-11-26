<?php

namespace App\Domains\Accounting\Actions;

use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Enums\StatutEcriture;
use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Accounting\Models\OperationTresorerie;
use App\Domains\Accounting\Models\Tiers;
use App\Domains\Core\Enums\StatutExercice;
use App\Domains\Core\Enums\StatutPeriode;
use App\Domains\Core\Models\Exercice;
use App\Domains\Core\Models\Periode;
use App\Domains\Documents\Enums\StatutDocument;
use App\Domains\Documents\Models\Document;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crée ou modifie une écriture au brouillard, avec tous les contrôles bloquants :
 *  - au moins 2 lignes, montants ≥ 0, jamais débit ET crédit sur une même ligne ;
 *  - équilibre débit = crédit (arithmétique décimale exacte) ;
 *  - date dans l'exercice, exercice ouvert, période ouverte ;
 *  - journal et comptes du dossier, actifs ; tiers obligatoire sur compte collectif ;
 *  - numéro de pièce séquentiel par journal et exercice, ou par mois si le journal est en
 *    numérotation mensuelle (attribué sous verrou) ;
 *  - journal « intégré » : alimenté uniquement par les intégrations (pas de saisie manuelle) ;
 *  - journal avec contrôle des doublons : n° de document unique dans le journal et l'exercice ;
 *  - opération de trésorerie de la ligne appartenant au dossier.
 *
 * Les erreurs sont renvoyées sous les clés « lignes.N.champ » pour la grille de saisie.
 */
final class EnregistrerEcriture
{
    /**
     * @param  array{journal_id: int, date: string, libelle: string, reference?: ?string, date_operation?: ?string, document_id?: ?int, lignes: list<array<string, mixed>>}  $donnees
     */
    public function executer(
        Exercice $exercice,
        array $donnees,
        ?Ecriture $existante = null,
        SourceEcriture $source = SourceEcriture::Manuelle,
        ?int $auteurId = null,
        ?int $importId = null,
    ): Ecriture {
        if ($existante?->estValidee()) {
            throw ValidationException::withMessages(['ecriture' => 'Une écriture validée ne peut plus être modifiée : contrepassez-la.']);
        }

        $entrepriseId = $exercice->entreprise_id;
        $date = Carbon::parse($donnees['date'])->startOfDay();

        $this->verifierPeriode($exercice, $date);
        $journal = $this->verifierJournal($entrepriseId, (int) $donnees['journal_id'], $source);
        $reference = trim((string) ($donnees['reference'] ?? '')) ?: null;
        // Une contrepassation reprend volontairement le n° de document de la pièce d'origine.
        if ($source !== SourceEcriture::Contrepassation) {
            $this->verifierDoublon($journal, $exercice, $reference, $existante);
        }
        $lignes = $this->verifierLignes($entrepriseId, $donnees['lignes'], (string) $donnees['libelle']);
        $mois = $journal->numerotation === 'mensuelle' ? $date->month : 0;

        return DB::transaction(function () use ($exercice, $donnees, $existante, $source, $auteurId, $importId, $journal, $date, $lignes, $mois, $reference) {
            $entete = [
                'journal_id' => $journal->id,
                'date' => $date,
                'libelle' => $donnees['libelle'],
                'reference' => $reference,
            ];
            // Date opération (Kompta) : conservée si la clé est absente
            if (array_key_exists('date_operation', $donnees)) {
                $entete['date_operation'] = $donnees['date_operation'] ?: null;
            }
            // Pièce justificative (traitement d'un document) : conservée si la clé est absente
            if (array_key_exists('document_id', $donnees)) {
                $entete['document_id'] = $this->verifierDocument($exercice->entreprise_id, $donnees['document_id']);
            }

            if ($existante) {
                // Changement de journal (ou de mois en numérotation mensuelle) : nouveau numéro.
                if ($existante->journal_id !== $journal->id || $existante->mois_numerotation !== $mois) {
                    $entete['numero_piece'] = $this->prochainNumero($journal->id, $exercice->id, $mois);
                    $entete['mois_numerotation'] = $mois;
                }
                $existante->update($entete);
                $existante->lignes()->delete();
                $ecriture = $existante;
            } else {
                $ecriture = Ecriture::withoutGlobalScopes()->create($entete + [
                    'cabinet_id' => $exercice->cabinet_id,
                    'entreprise_id' => $exercice->entreprise_id,
                    'exercice_id' => $exercice->id,
                    'numero_piece' => $this->prochainNumero($journal->id, $exercice->id, $mois),
                    'mois_numerotation' => $mois,
                    'statut' => StatutEcriture::Brouillard,
                    'source' => $source,
                    'created_by' => $auteurId,
                    'import_id' => $importId,
                ]);
            }

            // Toute pièce porte un n° de document : à défaut (écritures générées, imports sans
            // colonne pièce), format Kompta « mois-mvt », ex. « 1-22 » = 22e mouvement de janvier.
            if ($ecriture->reference === null) {
                $ecriture->update(['reference' => "{$date->month}-{$ecriture->numero_piece}"]);
            }

            $ecriture->lignes()->createMany($lignes);

            return $ecriture->load('lignes');
        });
    }

    /** Numéro suivant, calculé sous verrou pour éviter les doublons en saisie concurrente. */
    private function prochainNumero(int $journalId, int $exerciceId, int $mois): int
    {
        $max = Ecriture::withoutGlobalScopes()
            ->where('journal_id', $journalId)
            ->where('exercice_id', $exerciceId)
            ->where('mois_numerotation', $mois)
            ->lockForUpdate()
            ->max('numero_piece');

        return ((int) $max) + 1;
    }

    private function verifierPeriode(Exercice $exercice, Carbon $date): void
    {
        if ($exercice->statut !== StatutExercice::Ouvert) {
            throw ValidationException::withMessages(['date' => "L'exercice {$exercice->code} est clôturé."]);
        }
        if ($date->lt($exercice->date_debut) || $date->gt($exercice->date_fin)) {
            throw ValidationException::withMessages(['date' => "La date doit être comprise dans l'exercice {$exercice->code}."]);
        }

        $periode = Periode::withoutGlobalScopes()
            ->where('exercice_id', $exercice->id)
            ->whereDate('date_debut', '<=', $date->toDateString())
            ->whereDate('date_fin', '>=', $date->toDateString())
            ->first();

        if ($periode === null || $periode->statut !== StatutPeriode::Ouverte) {
            throw ValidationException::withMessages(['date' => 'La période de cette date est verrouillée ou clôturée.']);
        }
    }

    /** Le document justificatif doit appartenir au dossier et ne pas être rejeté. */
    private function verifierDocument(int $entrepriseId, mixed $documentId): ?int
    {
        if ($documentId === null || $documentId === '') {
            return null;
        }
        $document = Document::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)->find((int) $documentId);
        if ($document === null) {
            throw ValidationException::withMessages(['document_id' => 'Document introuvable dans ce dossier.']);
        }
        if ($document->statut === StatutDocument::Rejete) {
            throw ValidationException::withMessages(['document_id' => 'Ce document a été rejeté : il ne peut pas justifier une écriture.']);
        }

        return $document->id;
    }

    private function verifierJournal(int $entrepriseId, int $journalId, SourceEcriture $source): Journal
    {
        $journal = Journal::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)->find($journalId);

        if ($journal === null || ! $journal->actif) {
            throw ValidationException::withMessages(['journal_id' => 'Journal introuvable ou inactif dans ce dossier.']);
        }
        if ($journal->integre && in_array($source, [SourceEcriture::Manuelle, SourceEcriture::Modele], true)) {
            throw ValidationException::withMessages(['journal_id' => "Le journal {$journal->code} est alimenté par intégration : la saisie manuelle y est interdite."]);
        }

        return $journal;
    }

    /** N° de document unique dans le journal et l'exercice, si le journal le demande. */
    private function verifierDoublon(Journal $journal, Exercice $exercice, ?string $reference, ?Ecriture $existante): void
    {
        if (! $journal->controle_doublon || $reference === null) {
            return;
        }

        $doublon = Ecriture::withoutGlobalScopes()
            ->where('journal_id', $journal->id)
            ->where('exercice_id', $exercice->id)
            ->where('reference', $reference)
            ->when($existante, fn ($q) => $q->whereKeyNot($existante->id))
            ->first();

        if ($doublon !== null) {
            throw ValidationException::withMessages(['reference' => "Le n° de document « {$reference} » existe déjà dans le journal {$journal->code} (pièce {$doublon->numero_piece})."]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lignes
     * @return list<array<string, mixed>>
     */
    private function verifierLignes(int $entrepriseId, array $lignes, string $libelleParDefaut): array
    {
        $erreurs = [];

        // Lignes entièrement vides ignorées (grille de saisie)
        $lignes = array_values(array_filter($lignes, fn ($l) => ! empty($l['compte_id']) || ! $this->estNul($l['debit'] ?? null) || ! $this->estNul($l['credit'] ?? null)));

        if (count($lignes) < 2) {
            throw ValidationException::withMessages(['lignes' => 'Une écriture comporte au moins deux lignes.']);
        }

        $comptes = Compte::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)
            ->whereIn('id', array_filter(array_column($lignes, 'compte_id')))->get()->keyBy('id');
        $tiers = Tiers::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)
            ->whereIn('id', array_filter(array_column($lignes, 'tiers_id')))->get()->keyBy('id');
        $operations = OperationTresorerie::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)
            ->whereIn('id', array_filter(array_column($lignes, 'operation_tresorerie_id')))->pluck('id')->map(fn ($id) => (int) $id)->all();

        $totalDebit = BigDecimal::zero();
        $totalCredit = BigDecimal::zero();
        $resultat = [];

        foreach ($lignes as $i => $l) {
            try {
                $debit = Montant::de($l['debit'] ?? null);
                $credit = Montant::de($l['credit'] ?? null);
            } catch (\InvalidArgumentException $e) {
                $erreurs["lignes.$i.debit"] = $e->getMessage();

                continue;
            }

            $compte = $comptes->get((int) ($l['compte_id'] ?? 0));
            if ($compte === null) {
                $erreurs["lignes.$i.compte_id"] = 'Compte introuvable dans ce dossier.';
            } elseif (! $compte->actif) {
                $erreurs["lignes.$i.compte_id"] = "Le compte {$compte->numero} est inactif.";
            }

            if ($debit->isNegative() || $credit->isNegative()) {
                $erreurs["lignes.$i.debit"] = 'Les montants doivent être positifs.';
            } elseif ($debit->isPositive() && $credit->isPositive()) {
                $erreurs["lignes.$i.credit"] = 'Une ligne ne peut pas avoir à la fois un débit et un crédit.';
            } elseif ($debit->isZero() && $credit->isZero()) {
                $erreurs["lignes.$i.debit"] = 'Montant nul.';
            }

            $tiersId = empty($l['tiers_id']) ? null : (int) $l['tiers_id'];
            if ($compte?->collectif && $tiersId === null) {
                $erreurs["lignes.$i.tiers_id"] = "Le compte collectif {$compte->numero} exige un tiers.";
            }
            if ($tiersId !== null) {
                $t = $tiers->get($tiersId);
                if ($t === null) {
                    $erreurs["lignes.$i.tiers_id"] = 'Tiers introuvable dans ce dossier.';
                } elseif ($compte && $t->compte_id !== $compte->id) {
                    $erreurs["lignes.$i.tiers_id"] = "Le tiers {$t->code} est rattaché à un autre compte collectif.";
                }
            }

            $operationId = empty($l['operation_tresorerie_id']) ? null : (int) $l['operation_tresorerie_id'];
            if ($operationId !== null && ! in_array($operationId, $operations, true)) {
                $erreurs["lignes.$i.operation_tresorerie_id"] = 'Opération de trésorerie introuvable dans ce dossier.';
            }

            $totalDebit = $totalDebit->plus($debit);
            $totalCredit = $totalCredit->plus($credit);

            $resultat[] = [
                'ordre' => $i + 1,
                'compte_id' => $compte?->id,
                'tiers_id' => $tiersId,
                'libelle' => ($l['libelle'] ?? null) ?: $libelleParDefaut,
                'debit' => Montant::texte($debit),
                'credit' => Montant::texte($credit),
                'echeance' => $l['echeance'] ?? null,
                'taux_taxe_id' => $l['taux_taxe_id'] ?? null,
                'operation_tresorerie_id' => $operationId,
            ];
        }

        if ($erreurs === [] && ! $totalDebit->isEqualTo($totalCredit)) {
            $ecart = Montant::texte($totalDebit->minus($totalCredit)->abs());
            $erreurs['lignes'] = "Écriture déséquilibrée : débit {$totalDebit} ≠ crédit {$totalCredit} (écart {$ecart}).";
        }

        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }

        return $resultat;
    }

    /** Montant absent ou égal à zéro (une saisie invalide n'est pas « nulle » : elle sera signalée). */
    private function estNul(mixed $v): bool
    {
        if ($v === null || $v === '') {
            return true;
        }

        try {
            return Montant::de(is_scalar($v) ? (string) $v : '')->isZero();
        } catch (\InvalidArgumentException) {
            return false;
        }
    }
}
