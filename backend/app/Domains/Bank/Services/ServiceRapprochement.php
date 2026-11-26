<?php

namespace App\Domains\Bank\Services;

use App\Domains\Accounting\Actions\EnregistrerEcriture;
use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Models\LigneEcriture;
use App\Domains\Bank\Models\CompteBancaire;
use App\Domains\Bank\Models\LigneReleve;
use App\Domains\Core\Models\Exercice;
use App\Support\Montant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rapprochement bancaire : correspondance ligne de relevé ↔ ligne d'écriture du compte de banque.
 *
 * Conventions : une ENTRÉE d'argent (crédit du relevé) correspond à un DÉBIT du compte 532,
 * une SORTIE (débit du relevé) à un CRÉDIT du 532.
 * Les lignes du journal d'à-nouveaux sont considérées comme rapprochées (solde d'ouverture
 * rapproché sur l'exercice précédent).
 */
final class ServiceRapprochement
{
    public function __construct(private readonly EnregistrerEcriture $enregistrer) {}

    /** Lignes d'écriture du compte de banque, non rapprochées (hors à-nouveaux). */
    public function lignesComptablesLibres(CompteBancaire $compte, ?string $jusquAu = null): Builder
    {
        return DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('journaux as j', 'j.id', '=', 'e.journal_id')
            ->where('e.entreprise_id', $compte->entreprise_id)
            ->where('l.compte_id', $compte->compte_id)
            ->whereNull('l.rapprochement_id')
            ->where('j.type', '!=', 'a_nouveaux')
            ->when($jusquAu, fn (Builder $q) => $q->whereRaw('DATE(e.date) <= ?', [$jusquAu]))
            ->select(['l.id', 'l.libelle', 'l.debit', 'l.credit', 'e.date', 'e.numero_piece', 'e.reference', 'e.statut', 'e.id as ecriture_id', 'j.code as journal']);
    }

    public function rapprocher(CompteBancaire $compte, int $ligneReleveId, int $ligneEcritureId): void
    {
        DB::transaction(function () use ($compte, $ligneReleveId, $ligneEcritureId) {
            $releve = LigneReleve::where('compte_bancaire_id', $compte->id)->lockForUpdate()->findOrFail($ligneReleveId);
            $ligne = $this->lignesComptablesLibres($compte)->where('l.id', $ligneEcritureId)->lockForUpdate()->first();

            if ($releve->statut !== 'a_traiter') {
                throw ValidationException::withMessages(['rapprochement' => 'Cette ligne de relevé est déjà rapprochée ou ignorée.']);
            }
            if ($ligne === null) {
                throw ValidationException::withMessages(['rapprochement' => 'Ligne comptable introuvable sur le compte de banque, ou déjà rapprochée.']);
            }
            if (! $this->montantsConcordent($releve, $ligne)) {
                throw ValidationException::withMessages(['rapprochement' => 'Les montants ou les sens ne concordent pas (une entrée au relevé correspond à un débit en banque).']);
            }

            $this->lier($releve, $ligneEcritureId);
        });
    }

    public function delier(CompteBancaire $compte, int $ligneReleveId): void
    {
        DB::transaction(function () use ($compte, $ligneReleveId) {
            $releve = LigneReleve::where('compte_bancaire_id', $compte->id)->findOrFail($ligneReleveId);
            LigneEcriture::where('rapprochement_id', $releve->id)->update(['rapprochement_id' => null]);
            $releve->update(['statut' => 'a_traiter', 'ligne_ecriture_id' => null]);
        });
    }

    /**
     * Rapprochement automatique : même montant, même sens, écart de date ≤ $jours ;
     * en cas de choix, la date la plus proche l'emporte.
     *
     * @return int nombre de lignes rapprochées
     */
    public function automatique(CompteBancaire $compte, int $jours): int
    {
        return DB::transaction(function () use ($compte, $jours) {
            $releves = LigneReleve::where('compte_bancaire_id', $compte->id)->where('statut', 'a_traiter')->orderBy('date')->orderBy('id')->get();
            $libres = $this->lignesComptablesLibres($compte)->orderBy('e.date')->get();
            $utilisees = [];
            $n = 0;

            foreach ($releves as $r) {
                $candidat = $libres
                    ->filter(fn ($l) => ! isset($utilisees[$l->id]) && $this->montantsConcordent($r, $l)
                        && abs($r->date->diffInDays(Carbon::parse($l->date))) <= $jours)
                    ->sortBy(fn ($l) => abs($r->date->diffInDays(Carbon::parse($l->date))))
                    ->first();

                if ($candidat) {
                    $this->lier($r, (int) $candidat->id);
                    $utilisees[$candidat->id] = true;
                    $n++;
                }
            }

            return $n;
        });
    }

    /**
     * Génère au brouillard les écritures de banque des lignes de relevé affectées
     * (compte proposé par une règle ou saisi), puis les rapproche.
     *
     * @param  list<int>  $ids
     * @return array{creees: int, erreurs: list<string>}
     */
    public function genererEcritures(CompteBancaire $compte, array $ids, ?int $userId): array
    {
        $lignes = LigneReleve::where('compte_bancaire_id', $compte->id)->whereIn('id', $ids)
            ->where('statut', 'a_traiter')->whereNull('ecriture_id')->orderBy('date')->get();

        $creees = 0;
        $erreurs = [];
        foreach ($lignes as $r) {
            if (! $r->compte_id) {
                $erreurs[] = "{$r->date->format('d/m/Y')} {$r->libelle} : aucun compte de contrepartie.";

                continue;
            }
            $exercice = Exercice::withoutGlobalScopes()->where('entreprise_id', $compte->entreprise_id)
                ->whereDate('date_debut', '<=', $r->date)->whereDate('date_fin', '>=', $r->date)->first();
            if (! $exercice) {
                $erreurs[] = "{$r->date->format('d/m/Y')} {$r->libelle} : aucun exercice ne couvre cette date.";

                continue;
            }

            $montant = $r->montant();
            $banque = ['compte_id' => $compte->compte_id, 'debit' => $r->estEntree() ? $montant : '0', 'credit' => $r->estEntree() ? '0' : $montant];
            $contrepartie = ['compte_id' => $r->compte_id, 'tiers_id' => $r->tiers_id, 'debit' => $r->estEntree() ? '0' : $montant, 'credit' => $r->estEntree() ? $montant : '0'];

            try {
                DB::transaction(function () use ($r, $exercice, $compte, $banque, $contrepartie, $userId) {
                    $ecriture = $this->enregistrer->executer($exercice, [
                        'journal_id' => $compte->journal_id,
                        'date' => $r->date->toDateString(),
                        'libelle' => $r->libelle_ecriture ?: $r->libelle,
                        'reference' => $r->reference,
                        'lignes' => [$banque, $contrepartie],
                    ], null, SourceEcriture::Releve, $userId);

                    $r->update(['ecriture_id' => $ecriture->id]);
                    $this->lier($r, (int) $ecriture->lignes->firstWhere('compte_id', $compte->compte_id)->id);
                });
                $creees++;
            } catch (ValidationException $e) {
                $erreurs[] = "{$r->date->format('d/m/Y')} {$r->libelle} : ".collect($e->errors())->flatten()->first();
            }
        }

        return ['creees' => $creees, 'erreurs' => $erreurs];
    }

    /**
     * État de rapprochement à une date : solde du relevé, solde comptable et suspens.
     *
     * @return array{date: string, solde_comptable: string, solde_releve: ?string, non_passees_en_banque: string, non_comptabilisees: string, solde_theorique: string, ecart: ?string, suspens_comptables: list<array<string, mixed>>, suspens_bancaires: list<array<string, mixed>>}
     */
    public function etat(CompteBancaire $compte, Exercice $exercice, string $date): array
    {
        // Solde comptable du compte de banque dans l'exercice (à-nouveaux compris)
        $soldeComptable = Montant::de((string) DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->where('e.exercice_id', $exercice->id)->where('l.compte_id', $compte->compte_id)
            ->whereRaw('DATE(e.date) <= ?', [$date])
            ->selectRaw('COALESCE(SUM(l.debit) - SUM(l.credit), 0) AS s')->value('s'));

        // Solde du relevé : dernier solde indiqué par la banque à cette date
        $derniere = LigneReleve::where('compte_bancaire_id', $compte->id)->whereNotNull('solde')
            ->whereDate('date', '<=', $date)->orderByDesc('date')->orderByDesc('id')->first();
        $soldeReleve = $derniere?->solde !== null ? Montant::de($derniere->solde) : null;

        // Suspens appréciés À LA DATE : une ligne rapprochée avec un mouvement postérieur à la date
        // (ex. virement comptabilisé le 29/09, débité par la banque le 01/10) reste en suspens.
        $suspensComptables = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('journaux as j', 'j.id', '=', 'e.journal_id')
            ->leftJoin('lignes_releve as r', 'r.id', '=', 'l.rapprochement_id')
            ->where('e.exercice_id', $exercice->id)
            ->where('l.compte_id', $compte->compte_id)
            ->where('j.type', '!=', 'a_nouveaux')
            ->whereRaw('DATE(e.date) <= ?', [$date])
            ->where(fn (Builder $q) => $q->whereNull('l.rapprochement_id')->orWhereRaw('DATE(r.date) > ?', [$date]))
            ->orderBy('e.date')
            ->get(['l.id', 'l.libelle', 'l.debit', 'l.credit', 'e.date', 'e.numero_piece', 'e.id as ecriture_id', 'j.code as journal', 'r.id as releve_id'])
            ->map(fn ($l) => [
                'id' => (int) $l->id, 'ecriture_id' => (int) $l->ecriture_id, 'date' => substr((string) $l->date, 0, 10),
                'journal' => $l->journal, 'numero_piece' => (int) $l->numero_piece, 'libelle' => $l->libelle, 'rapprochee' => $l->releve_id !== null,
                'debit' => Montant::texte(Montant::de((string) $l->debit)), 'credit' => Montant::texte(Montant::de((string) $l->credit)),
            ])->values()->all();

        $suspensBancaires = DB::table('lignes_releve as r')
            ->leftJoin('lignes_ecriture as l', 'l.id', '=', 'r.ligne_ecriture_id')
            ->leftJoin('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->where('r.compte_bancaire_id', $compte->id)
            ->where('r.statut', '!=', 'ignoree')
            ->whereRaw('DATE(r.date) <= ?', [$date])
            ->where(fn (Builder $q) => $q->where('r.statut', 'a_traiter')->orWhereRaw('DATE(e.date) > ?', [$date]))
            ->orderBy('r.date')
            ->get(['r.id', 'r.date', 'r.libelle', 'r.debit', 'r.credit', 'r.statut'])
            ->map(fn ($l) => [
                'id' => (int) $l->id, 'date' => substr((string) $l->date, 0, 10), 'libelle' => $l->libelle, 'rapprochee' => $l->statut === 'rapprochee',
                'debit' => Montant::texte(Montant::de((string) $l->debit)), 'credit' => Montant::texte(Montant::de((string) $l->credit)),
            ])->values()->all();

        $somme = fn (array $lignes, string $cle) => Montant::somme(array_column($lignes, $cle));
        $nonEnBanque = $somme($suspensComptables, 'debit')->minus($somme($suspensComptables, 'credit'));
        $nonEnCompta = $somme($suspensBancaires, 'credit')->minus($somme($suspensBancaires, 'debit'));

        // Solde bancaire théorique = solde comptable − écritures non passées en banque + mouvements bancaires non comptabilisés
        $theorique = $soldeComptable->minus($nonEnBanque)->plus($nonEnCompta);

        return [
            'date' => $date,
            'solde_comptable' => Montant::texte($soldeComptable),
            'solde_releve' => $soldeReleve ? Montant::texte($soldeReleve) : null,
            'non_passees_en_banque' => Montant::texte($nonEnBanque),
            'non_comptabilisees' => Montant::texte($nonEnCompta),
            'solde_theorique' => Montant::texte($theorique),
            'ecart' => $soldeReleve ? Montant::texte($soldeReleve->minus($theorique)) : null,
            'suspens_comptables' => $suspensComptables,
            'suspens_bancaires' => $suspensBancaires,
        ];
    }

    private function montantsConcordent(LigneReleve $releve, object $ligne): bool
    {
        $debit532 = Montant::de((string) $ligne->debit);
        $credit532 = Montant::de((string) $ligne->credit);

        return $releve->estEntree()
            ? $debit532->isEqualTo(Montant::de($releve->credit)) && $credit532->isZero()
            : $credit532->isEqualTo(Montant::de($releve->debit)) && $debit532->isZero();
    }

    private function lier(LigneReleve $releve, int $ligneEcritureId): void
    {
        LigneEcriture::whereKey($ligneEcritureId)->update(['rapprochement_id' => $releve->id]);
        $releve->update(['statut' => 'rapprochee', 'ligne_ecriture_id' => $ligneEcritureId]);
    }
}
