<?php

namespace App\Domains\Accounting\Services;

use App\Domains\Accounting\Actions\EnregistrerEcriture;
use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Import;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Accounting\Models\OperationTresorerie;
use App\Domains\Accounting\Models\Tiers;
use App\Domains\Core\Models\Exercice;
use App\Support\Fichiers\LecteurTableur;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Import d'écritures depuis un fichier Excel / CSV.
 *
 * Étapes : lecture → analyse (erreurs ligne par ligne + aperçu) → exécution (job).
 * Les lignes sont regroupées en pièces par (journal, date, n° de pièce/référence) ;
 * chaque pièce doit être équilibrée.
 */
final class ImportEcritures
{
    /** Champs attendus et obligatoires. */
    public const CHAMPS = ['journal', 'date', 'piece', 'compte', 'tiers', 'tresorerie', 'libelle', 'debit', 'credit'];

    public const OBLIGATOIRES = ['journal', 'date', 'compte'];

    public function __construct(private readonly EnregistrerEcriture $enregistrer) {}

    /**
     * Lit le fichier : en-têtes + lignes (tableaux de chaînes).
     *
     * @return array{entetes: list<string>, lignes: list<list<string>>}
     */
    public function lire(string $cheminAbsolu, string $extension): array
    {
        return LecteurTableur::lire($cheminAbsolu, $extension);
    }

    /**
     * Analyse le fichier selon le mapping (champ → nom de colonne) et met à jour l'import.
     */
    public function analyser(Import $import): Import
    {
        $exercice = Exercice::withoutGlobalScopes()->findOrFail($import->exercice_id);
        ['entetes' => $entetes, 'lignes' => $lignes] = $this->lire(Storage::path($import->fichier_chemin), pathinfo($import->fichier_nom, PATHINFO_EXTENSION));
        $index = $this->indexColonnes($entetes, $import->mapping);

        [$pieces, $erreurs] = $this->construirePieces($import->entreprise_id, $exercice, $lignes, $index);

        $import->update([
            'statut' => $erreurs === [] ? 'pret' : 'erreurs',
            'nb_lignes' => count($lignes),
            'nb_erreurs' => count($erreurs),
            'rapport' => [
                'entetes' => $entetes,
                'erreurs' => array_slice($erreurs, 0, 500),
                'nb_pieces' => count($pieces),
                'apercu' => array_slice(array_merge(...array_map(fn ($p) => $p['apercu'], array_values($pieces)) ?: [[]]), 0, 30),
            ],
        ]);

        return $import;
    }

    /** Crée les écritures (au brouillard) d'un import analysé sans erreur. */
    public function executer(Import $import): Import
    {
        $exercice = Exercice::withoutGlobalScopes()->findOrFail($import->exercice_id);
        ['entetes' => $entetes, 'lignes' => $lignes] = $this->lire(Storage::path($import->fichier_chemin), pathinfo($import->fichier_nom, PATHINFO_EXTENSION));
        [$pieces, $erreurs] = $this->construirePieces($import->entreprise_id, $exercice, $lignes, $this->indexColonnes($entetes, $import->mapping));

        if ($erreurs !== []) {
            $import->update(['statut' => 'erreurs', 'nb_erreurs' => count($erreurs)]);

            return $import;
        }

        $import->update(['statut' => 'en_cours']);
        $creees = 0;
        $echecs = [];

        foreach ($pieces as $cle => $piece) {
            try {
                $this->enregistrer->executer($exercice, $piece['ecriture'], null, SourceEcriture::Import, $import->user_id, $import->id);
                $creees++;
            } catch (ValidationException $e) {
                $echecs[] = ['ligne' => $piece['premiere_ligne'], 'message' => "Pièce {$cle} : ".collect($e->errors())->flatten()->first()];
            } catch (Throwable $e) {
                $echecs[] = ['ligne' => $piece['premiere_ligne'], 'message' => "Pièce {$cle} : erreur inattendue."];
                report($e);
            }
        }

        $import->update([
            'statut' => $echecs === [] ? 'termine' : 'termine_avec_erreurs',
            'nb_ecritures' => $creees,
            'nb_erreurs' => count($echecs),
            'rapport' => array_merge($import->rapport ?? [], ['erreurs' => $echecs]),
        ]);

        return $import;
    }

    /**
     * @param  list<string>  $entetes
     * @param  array<string, string>  $mapping
     * @return array<string, int>
     */
    private function indexColonnes(array $entetes, array $mapping): array
    {
        $index = [];
        foreach ($mapping as $champ => $colonne) {
            $pos = array_search($colonne, $entetes, true);
            if ($colonne !== '' && $pos !== false) {
                $index[$champ] = (int) $pos;
            }
        }
        foreach (self::OBLIGATOIRES as $champ) {
            if (! isset($index[$champ])) {
                throw ValidationException::withMessages(['mapping' => "La colonne du champ « {$champ} » est obligatoire."]);
            }
        }
        if (! isset($index['debit']) && ! isset($index['credit'])) {
            throw ValidationException::withMessages(['mapping' => 'Associez au moins la colonne débit ou crédit.']);
        }

        return $index;
    }

    /**
     * @param  list<list<string>>  $lignes
     * @param  array<string, int>  $index
     * @return array{0: array<string, array<string, mixed>>, 1: list<array{ligne: int, message: string}>}
     */
    private function construirePieces(int $entrepriseId, Exercice $exercice, array $lignes, array $index): array
    {
        $journaux = Journal::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)->pluck('id', 'code');
        $comptes = Compte::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)->pluck('id', 'numero');
        $tiers = Tiers::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)->pluck('id', 'code');
        $operations = OperationTresorerie::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)->pluck('id', 'code');

        $pieces = [];
        $erreurs = [];

        foreach ($lignes as $i => $brute) {
            $n = $i + 2; // n° de ligne dans le fichier (en-tête = 1)
            $v = fn (string $champ) => isset($index[$champ]) ? trim((string) ($brute[$index[$champ]] ?? '')) : '';

            $journalCode = strtoupper($v('journal'));
            $journalId = $journaux[$journalCode] ?? null;
            if ($journalId === null) {
                $erreurs[] = ['ligne' => $n, 'message' => "Journal « {$journalCode} » inconnu."];
            }

            $date = $this->date($v('date'));
            if ($date === null) {
                $erreurs[] = ['ligne' => $n, 'message' => "Date « {$v('date')} » invalide (attendu JJ/MM/AAAA)."];
            } elseif ($date->lt($exercice->date_debut) || $date->gt($exercice->date_fin)) {
                $erreurs[] = ['ligne' => $n, 'message' => "Date {$date->format('d/m/Y')} hors exercice {$exercice->code}."];
            }

            $numero = $v('compte');
            $compteId = $comptes[$numero] ?? null;
            if ($compteId === null) {
                $erreurs[] = ['ligne' => $n, 'message' => "Compte « {$numero} » inconnu dans le plan du dossier."];
            }

            $tiersCode = strtoupper($v('tiers'));
            $tiersId = $tiersCode !== '' ? ($tiers[$tiersCode] ?? null) : null;
            if ($tiersCode !== '' && $tiersId === null) {
                $erreurs[] = ['ligne' => $n, 'message' => "Tiers « {$tiersCode} » inconnu."];
            }

            // Opération de trésorerie (colonne « Trésorerie » de Kompta), par code
            $operationCode = strtoupper($v('tresorerie'));
            $operationId = $operationCode !== '' ? ($operations[$operationCode] ?? null) : null;
            if ($operationCode !== '' && $operationId === null) {
                $erreurs[] = ['ligne' => $n, 'message' => "Opération de trésorerie « {$operationCode} » inconnue."];
            }

            try {
                $debit = Montant::de($v('debit'));
                $credit = Montant::de($v('credit'));
            } catch (\InvalidArgumentException $e) {
                $erreurs[] = ['ligne' => $n, 'message' => $e->getMessage()];

                continue;
            }

            if ($journalId === null || $date === null) {
                continue;
            }

            $cle = $journalCode.'|'.$date->toDateString().'|'.($v('piece') ?: 'L'.$n);
            $pieces[$cle] ??= [
                'premiere_ligne' => $n,
                'debit' => BigDecimal::zero(),
                'credit' => BigDecimal::zero(),
                'ecriture' => ['journal_id' => $journalId, 'date' => $date->toDateString(), 'libelle' => $v('libelle') ?: 'Import', 'reference' => $v('piece') ?: null, 'lignes' => []],
                'apercu' => [],
            ];
            $pieces[$cle]['debit'] = $pieces[$cle]['debit']->plus($debit);
            $pieces[$cle]['credit'] = $pieces[$cle]['credit']->plus($credit);
            $pieces[$cle]['ecriture']['lignes'][] = [
                'compte_id' => $compteId, 'tiers_id' => $tiersId, 'libelle' => $v('libelle') ?: null,
                'debit' => Montant::texte($debit), 'credit' => Montant::texte($credit), 'operation_tresorerie_id' => $operationId,
            ];
            $pieces[$cle]['apercu'][] = [
                'ligne' => $n, 'journal' => $journalCode, 'date' => $date->toDateString(), 'piece' => $v('piece'),
                'compte' => $numero, 'tiers' => $tiersCode, 'tresorerie' => $operationCode, 'libelle' => $v('libelle'),
                'debit' => Montant::texte($debit), 'credit' => Montant::texte($credit),
            ];
        }

        foreach ($pieces as $cle => $p) {
            if (! $p['debit']->isEqualTo($p['credit'])) {
                $erreurs[] = ['ligne' => $p['premiere_ligne'], 'message' => "Pièce {$cle} déséquilibrée : débit {$p['debit']} ≠ crédit {$p['credit']}."];
            }
        }

        usort($erreurs, fn ($a, $b) => $a['ligne'] <=> $b['ligne']);

        return [$pieces, $erreurs];
    }

    /** Accepte JJ/MM/AAAA, JJ-MM-AAAA, AAAA-MM-JJ et les dates Excel déjà converties. */
    private function date(string $valeur): ?Carbon
    {
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd/m/y'] as $format) {
            try {
                $d = Carbon::createFromFormat('!'.$format, $valeur);
                if ($d !== null && $d->format($format) === $valeur) {
                    return $d;
                }
            } catch (Throwable) {
                // format suivant
            }
        }

        return null;
    }
}
