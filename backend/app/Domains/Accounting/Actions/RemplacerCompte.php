<?php

namespace App\Domains\Accounting\Actions;

use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\LigneEcriture;
use App\Domains\Core\Models\Exercice;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Remplace un compte par un autre sur les lignes d'une période, de deux façons :
 *
 *  - remplacement direct : seules les écritures au BROUILLARD sont modifiées (une écriture
 *    validée est immuable). Les lignes lettrées ou rapprochées sont exclues ;
 *  - reclassement (comme dans Kompta) : une écriture est passée dans le journal choisi, à la
 *    date choisie, pour transférer le solde des lignes VALIDÉES du compte vers le compte cible
 *    (un couple de lignes par tiers). Les écritures d'origine restent intactes.
 *
 * Les deux opérations sont tracées dans le journal d'audit.
 */
final class RemplacerCompte
{
    public function __construct(private readonly EnregistrerEcriture $enregistrer) {}

    /**
     * @param  array{ancien_compte_id: int, nouveau_compte_id: int, du: string, au: string, journal_id?: int|null}  $p
     * @return array<string, mixed>
     */
    public function apercu(Exercice $exercice, array $p): array
    {
        [$ancien, $nouveau] = $this->verifierComptes($exercice->entreprise_id, $p);
        $base = $this->requete($exercice, $p);

        $lignes = (clone $base)->join('journaux as j', 'j.id', '=', 'e.journal_id')
            ->select(['l.id', 'l.debit', 'l.credit', 'l.libelle', 'l.lettrage_id', 'l.rapprochement_id', 'e.date', 'e.numero_piece', 'e.statut', 'e.id as ecriture_id', 'j.code as journal'])
            ->orderBy('e.date')->limit(500)->get();

        $soldeValide = array_reduce(
            $this->soldesValidesParTiers($exercice, $p),
            fn (BigDecimal $acc, BigDecimal $s) => $acc->plus($s),
            BigDecimal::zero(),
        );

        return [
            'ancien' => $ancien->only('id', 'numero', 'libelle'),
            'nouveau' => $nouveau->only('id', 'numero', 'libelle'),
            // Solde (débit − crédit) des lignes validées, transféré par un reclassement
            'solde_a_reclasser' => Montant::texte($soldeValide),
            'modifiables' => (clone $base)->where('e.statut', 'brouillard')->whereNull('l.lettrage_id')->whereNull('l.rapprochement_id')->count(),
            'validees' => (clone $base)->where('e.statut', 'validee')->count(),
            'bloquees' => (clone $base)->where('e.statut', 'brouillard')->where(fn (Builder $q) => $q->whereNotNull('l.lettrage_id')->orWhereNotNull('l.rapprochement_id'))->count(),
            'lignes' => $lignes->map(fn ($l) => [
                'id' => (int) $l->id, 'ecriture_id' => (int) $l->ecriture_id, 'date' => substr((string) $l->date, 0, 10), 'journal' => $l->journal,
                'numero_piece' => (int) $l->numero_piece, 'libelle' => $l->libelle, 'debit' => (string) $l->debit, 'credit' => (string) $l->credit,
                'statut' => $l->statut, 'modifiable' => $l->statut === 'brouillard' && $l->lettrage_id === null && $l->rapprochement_id === null,
            ])->all(),
        ];
    }

    /**
     * @param  array{ancien_compte_id: int, nouveau_compte_id: int, du: string, au: string, journal_id?: int|null}  $p
     */
    public function executer(Exercice $exercice, array $p): int
    {
        [$ancien, $nouveau] = $this->verifierComptes($exercice->entreprise_id, $p);

        return DB::transaction(function () use ($exercice, $p, $ancien, $nouveau) {
            $ids = $this->requete($exercice, $p)
                ->where('e.statut', 'brouillard')->whereNull('l.lettrage_id')->whereNull('l.rapprochement_id')
                ->pluck('l.id');

            $maj = ['compte_id' => $nouveau->id];
            if (! $nouveau->collectif) {
                $maj['tiers_id'] = null; // un tiers n'a de sens que sur un compte collectif
            }
            LigneEcriture::whereIn('id', $ids)->update($maj);

            activity('remplacement_compte')
                ->withProperties(['ancien' => $ancien->numero, 'nouveau' => $nouveau->numero, 'du' => $p['du'], 'au' => $p['au'], 'lignes' => $ids->count()])
                ->log("Remplacement du compte {$ancien->numero} par {$nouveau->numero}");

            return $ids->count();
        });
    }

    /**
     * Passe l'écriture de reclassement (au brouillard) et la renvoie.
     *
     * @param  array{ancien_compte_id: int, nouveau_compte_id: int, du: string, au: string, journal_id?: int|null, journal_reclassement_id: int, date_piece: string, reference?: ?string}  $p
     */
    public function reclasser(Exercice $exercice, array $p, int $auteurId): Ecriture
    {
        [$ancien, $nouveau] = $this->verifierComptes($exercice->entreprise_id, $p);

        $lignes = [];
        foreach ($this->soldesValidesParTiers($exercice, $p) as $tiers => $solde) {
            if ($solde->isZero()) {
                continue;
            }
            $montant = Montant::texte($solde->abs());
            $debiteur = $solde->isPositive();
            $libelle = "Reclassement {$ancien->numero} → {$nouveau->numero}";
            // Le compte d'origine est soldé, le compte cible reprend le même sens.
            $lignes[] = ['compte_id' => $ancien->id, 'tiers_id' => $tiers === 0 ? null : $tiers, 'libelle' => $libelle,
                'debit' => $debiteur ? '0' : $montant, 'credit' => $debiteur ? $montant : '0'];
            $lignes[] = ['compte_id' => $nouveau->id, 'tiers_id' => null, 'libelle' => $libelle,
                'debit' => $debiteur ? $montant : '0', 'credit' => $debiteur ? '0' : $montant];
        }

        if ($lignes === []) {
            throw ValidationException::withMessages(['ancien_compte_id' => "Aucun solde validé à reclasser sur le compte {$ancien->numero} pour cette période."]);
        }

        $ecriture = $this->enregistrer->executer($exercice, [
            'journal_id' => $p['journal_reclassement_id'],
            'date' => $p['date_piece'],
            'libelle' => "Reclassement du compte {$ancien->numero} vers {$nouveau->numero}",
            'reference' => ($p['reference'] ?? null) ?: "RECL-{$ancien->numero}-{$nouveau->numero}",
            'lignes' => $lignes,
        ], null, SourceEcriture::Manuelle, $auteurId);

        activity('remplacement_compte')
            ->withProperties(['ancien' => $ancien->numero, 'nouveau' => $nouveau->numero, 'du' => $p['du'], 'au' => $p['au'], 'ecriture_id' => $ecriture->id])
            ->log("Reclassement du compte {$ancien->numero} vers {$nouveau->numero}");

        return $ecriture;
    }

    /**
     * Solde (débit − crédit) des lignes validées du compte, par tiers (0 = sans tiers).
     *
     * @param  array<string, mixed>  $p
     * @return array<int, BigDecimal>
     */
    private function soldesValidesParTiers(Exercice $exercice, array $p): array
    {
        $soldes = [];
        foreach ($this->requete($exercice, $p)->where('e.statut', 'validee')
            ->groupBy('l.tiers_id')
            ->selectRaw('l.tiers_id, SUM(l.debit) - SUM(l.credit) AS solde')->get() as $r) {
            $soldes[(int) $r->tiers_id] = Montant::de((string) $r->solde);
        }

        return $soldes;
    }

    /** @param array<string, mixed> $p */
    private function requete(Exercice $exercice, array $p): Builder
    {
        return DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->where('e.exercice_id', $exercice->id)
            ->where('l.compte_id', $p['ancien_compte_id'])
            ->whereRaw('DATE(e.date) BETWEEN ? AND ?', [$p['du'], $p['au']])
            ->when($p['journal_id'] ?? null, fn (Builder $q, $j) => $q->where('e.journal_id', $j));
    }

    /**
     * @param  array<string, mixed>  $p
     * @return array{0: Compte, 1: Compte}
     */
    private function verifierComptes(int $entrepriseId, array $p): array
    {
        $comptes = Compte::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)
            ->whereIn('id', [$p['ancien_compte_id'], $p['nouveau_compte_id']])->get()->keyBy('id');
        $ancien = $comptes->get($p['ancien_compte_id']);
        $nouveau = $comptes->get($p['nouveau_compte_id']);

        if (! $ancien || ! $nouveau) {
            throw ValidationException::withMessages(['ancien_compte_id' => 'Comptes introuvables dans ce dossier.']);
        }
        if ($ancien->id === $nouveau->id) {
            throw ValidationException::withMessages(['nouveau_compte_id' => 'Le nouveau compte doit être différent.']);
        }
        if (! $nouveau->actif) {
            throw ValidationException::withMessages(['nouveau_compte_id' => "Le compte {$nouveau->numero} est inactif."]);
        }
        if ($nouveau->collectif) {
            throw ValidationException::withMessages(['nouveau_compte_id' => 'Impossible de basculer vers un compte collectif : les tiers sont rattachés à leur propre compte. Ressaisissez ces pièces.']);
        }

        return [$ancien, $nouveau];
    }
}
