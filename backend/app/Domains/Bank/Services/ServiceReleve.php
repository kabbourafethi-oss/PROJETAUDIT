<?php

namespace App\Domains\Bank\Services;

use App\Domains\Bank\Models\CompteBancaire;
use App\Domains\Bank\Models\FormatReleve;
use App\Domains\Bank\Models\LigneReleve;
use App\Domains\Bank\Models\RegleAffectation;
use App\Domains\Bank\Models\Releve;
use App\Support\Fichiers\LecteurTableur;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Import des relevés bancaires et application des règles d'affectation.
 */
final class ServiceReleve
{
    /**
     * Lit le fichier selon le format de la banque, écarte les doublons déjà importés
     * (même date, montants et libellé sur le même compte) et applique les règles.
     */
    public function importer(CompteBancaire $compte, FormatReleve $format, string $chemin, string $nomFichier, ?int $userId): Releve
    {
        $extension = pathinfo($nomFichier, PATHINFO_EXTENSION) === 'xlsx' ? 'xlsx' : 'csv';
        ['entetes' => $entetes, 'lignes' => $brutes] = LecteurTableur::lire($chemin, $extension, $format->separateur, $format->ligne_entete);

        $col = [];
        foreach ($format->mapping as $champ => $colonne) {
            $pos = array_search($colonne, $entetes, true);
            if ($colonne !== '' && $pos !== false) {
                $col[$champ] = (int) $pos;
            }
        }
        $manquants = array_diff(['date', 'libelle'], array_keys($col));
        if ($format->montant_signe ? ! isset($col['montant']) : (! isset($col['debit']) || ! isset($col['credit']))) {
            $manquants[] = $format->montant_signe ? 'montant' : 'debit/credit';
        }
        if ($manquants !== []) {
            throw ValidationException::withMessages(['fichier' => 'Colonnes introuvables pour le format '.$format->code.' : '.implode(', ', $manquants).'. En-têtes du fichier : '.implode(', ', $entetes).'.']);
        }

        $lignes = [];
        $erreurs = [];
        foreach ($brutes as $i => $b) {
            $n = $i + $format->ligne_entete + 1;
            $v = fn (string $champ) => isset($col[$champ]) ? trim((string) ($b[$col[$champ]] ?? '')) : '';

            $date = $this->date($v('date'), $format->format_date);
            if ($date === null) {
                $erreurs[] = "Ligne {$n} : date « {$v('date')} » invalide (format attendu {$format->format_date}).";

                continue;
            }

            try {
                if ($format->montant_signe) {
                    $m = Montant::de($v('montant'));
                    $debit = $m->isNegative() ? $m->negated() : BigDecimal::zero();
                    $credit = $m->isPositive() ? $m : BigDecimal::zero();
                } else {
                    $debit = Montant::de($v('debit'))->abs();
                    $credit = Montant::de($v('credit'))->abs();
                }
                $solde = $v('solde') !== '' ? Montant::de($v('solde')) : null;
            } catch (\InvalidArgumentException $e) {
                $erreurs[] = "Ligne {$n} : ".$e->getMessage();

                continue;
            }

            if ($debit->isZero() && $credit->isZero()) {
                continue; // lignes d'information (report de solde…)
            }

            $lignes[] = compact('date', 'debit', 'credit', 'solde') + ['libelle' => $v('libelle') ?: '(sans libellé)', 'reference' => $v('reference') ?: null];
        }

        if ($erreurs !== []) {
            throw ValidationException::withMessages(['fichier' => array_slice($erreurs, 0, 20)]);
        }
        if ($lignes === []) {
            throw ValidationException::withMessages(['fichier' => 'Aucun mouvement trouvé dans le fichier.']);
        }

        return DB::transaction(function () use ($compte, $nomFichier, $userId, $lignes) {
            $existantes = LigneReleve::where('compte_bancaire_id', $compte->id)->pluck('empreinte')->flip();
            $occurrences = [];
            $dernierSolde = null;

            $releve = Releve::withoutGlobalScopes()->create([
                'cabinet_id' => $compte->cabinet_id,
                'entreprise_id' => $compte->entreprise_id,
                'compte_bancaire_id' => $compte->id,
                'fichier_nom' => $nomFichier,
                'user_id' => $userId,
            ]);

            $creees = 0;
            $doublons = 0;
            foreach ($lignes as $l) {
                // Empreinte = date + montants + libellé + rang d'occurrence (deux frais identiques le même jour restent distincts)
                $base = implode('|', [$l['date']->toDateString(), Montant::texte($l['debit']), Montant::texte($l['credit']), mb_strtolower(preg_replace('/\s+/', ' ', $l['libelle']) ?? '')]);
                $occurrences[$base] = ($occurrences[$base] ?? 0) + 1;
                $empreinte = hash('sha256', $base.'|'.$occurrences[$base]);
                $dernierSolde = $l['solde'] ?? $dernierSolde;

                if (isset($existantes[$empreinte])) {
                    $doublons++;

                    continue;
                }

                $releve->lignes()->create([
                    'compte_bancaire_id' => $compte->id,
                    'date' => $l['date'],
                    'libelle' => mb_substr($l['libelle'], 0, 255),
                    'reference' => $l['reference'] ? mb_substr($l['reference'], 0, 50) : null,
                    'debit' => Montant::texte($l['debit']),
                    'credit' => Montant::texte($l['credit']),
                    'solde' => $l['solde'] ? Montant::texte($l['solde']) : null,
                    'empreinte' => $empreinte,
                ]);
                $creees++;
            }

            $dates = array_map(fn ($l) => $l['date'], $lignes);
            $releve->update([
                'date_debut' => min($dates),
                'date_fin' => max($dates),
                'solde_final' => $dernierSolde ? Montant::texte($dernierSolde) : null,
                'nb_lignes' => $creees,
                'nb_doublons' => $doublons,
            ]);

            $this->appliquerRegles($compte, $releve->lignes()->get()->all());

            return $releve;
        });
    }

    /**
     * Propose compte / tiers / libellé selon la première règle (par priorité) qui correspond.
     * Les propositions saisies à la main ne sont pas écrasées.
     *
     * @param  list<LigneReleve>  $lignes
     * @return int nombre de lignes affectées
     */
    public function appliquerRegles(CompteBancaire $compte, array $lignes): int
    {
        $regles = RegleAffectation::withoutGlobalScopes()
            ->where('entreprise_id', $compte->entreprise_id)->where('actif', true)
            ->orderBy('priorite')->orderBy('id')->get();

        $n = 0;
        foreach ($lignes as $ligne) {
            if ($ligne->statut !== 'a_traiter' || $ligne->ecriture_id || ($ligne->compte_id && ! $ligne->regle_id)) {
                continue;
            }
            $regle = $regles->first(fn (RegleAffectation $r) => $r->correspond($ligne->libelle, $ligne->estEntree()));
            if ($regle) {
                $ligne->update([
                    'regle_id' => $regle->id,
                    'compte_id' => $regle->compte_id,
                    'tiers_id' => $regle->tiers_id,
                    'libelle_ecriture' => $regle->libelle ?: $ligne->libelle,
                ]);
                $n++;
            }
        }

        return $n;
    }

    private function date(string $valeur, string $format): ?Carbon
    {
        foreach (array_unique([$format, 'Y-m-d', 'd/m/Y', 'd-m-Y', 'd/m/y']) as $f) {
            try {
                $d = Carbon::createFromFormat('!'.$f, $valeur);
                if ($d !== null && $d->format($f) === $valeur) {
                    return $d;
                }
            } catch (Throwable) {
                // format suivant
            }
        }

        return null;
    }
}
