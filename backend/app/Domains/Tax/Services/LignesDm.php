<?php

namespace App\Domains\Tax\Services;

use App\Domains\Tax\Models\AffectationDm;
use App\Domains\Tax\Models\DeclarationMensuelle;
use App\Domains\Tax\Models\RubriqueDm;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Lignes d'écriture du mois sur les comptes des rubriques DM « compte », et leur rubrique.
 *
 * Ne sont retenues que les écritures VALIDÉES du mois, hors paie (reprise directement des
 * bulletins par les rubriques « paie ») et hors écritures d'intégration de DM. Rattachement :
 *  1. affectation explicite (Suivi DM) — éventuellement « exclue » ;
 *  2. rubrique dont le code de taux de taxe est celui de la ligne ;
 *  3. rubrique « par défaut » des comptes de la ligne ;
 *  4. seule rubrique couvrant le compte ;
 * sinon la ligne est « non affectée » (signalée sur la déclaration).
 */
final class LignesDm
{
    /**
     * @param  Collection<int, RubriqueDm>  $rubriques
     * @return Collection<int, stdClass> lignes avec rubrique_id (null = non affectée), exclue, montant signé selon le sens de la rubrique
     */
    public function pour(int $entrepriseId, int $annee, int $mois, Collection $rubriques): Collection
    {
        $parCompte = $rubriques->where('type_montant', 'compte');
        $prefixes = $parCompte->flatMap(fn (RubriqueDm $r) => $r->comptes ?? [])->unique()->values()->all();
        if ($prefixes === []) {
            return collect();
        }

        $debut = Carbon::create($annee, $mois, 1);
        $integrations = DeclarationMensuelle::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)->whereNotNull('ecriture_id')->pluck('ecriture_id');

        $lignes = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('journaux as j', 'j.id', '=', 'e.journal_id')
            ->join('plan_comptable as c', 'c.id', '=', 'l.compte_id')
            ->leftJoin('taux_taxes as t', 't.id', '=', 'l.taux_taxe_id')
            ->where('e.entreprise_id', $entrepriseId)
            ->where('e.statut', 'validee')
            ->where('e.source', '!=', 'paie')
            ->whereNotIn('e.id', $integrations)
            ->where('j.type', '!=', 'a_nouveaux')
            ->whereRaw('DATE(e.date) BETWEEN ? AND ?', [$debut->toDateString(), $debut->copy()->endOfMonth()->toDateString()])
            ->where(function ($q) use ($prefixes) {
                foreach ($prefixes as $p) {
                    $q->orWhere('c.numero', 'like', $p.'%');
                }
            })
            ->orderBy('e.date')->orderBy('e.id')
            ->get(['l.id', 'l.libelle', 'l.debit', 'l.credit', 'e.id as ecriture_id', 'e.date', 'e.numero_piece', 'e.reference', 'j.code as journal', 'c.numero as compte', 't.code as taux_taxe']);

        $affectations = AffectationDm::withoutGlobalScopes()->whereIn('ligne_ecriture_id', $lignes->pluck('id'))->get()->keyBy('ligne_ecriture_id');
        $ordonnees = $parCompte->sortBy('ordre')->values();

        return $lignes->map(function ($l) use ($affectations, $ordonnees) {
            $numero = (string) $l->compte;
            $exclue = false;
            $rubrique = null;

            if ($a = $affectations->get($l->id)) {
                $rubrique = $a->rubrique_dm_id ? $ordonnees->firstWhere('id', $a->rubrique_dm_id) : null;
                $exclue = $a->rubrique_dm_id === null;
            } else {
                $candidates = $ordonnees->filter(fn (RubriqueDm $r) => $r->couvre($numero));
                $rubrique = ($l->taux_taxe ? $candidates->firstWhere('taux_taxe_code', $l->taux_taxe) : null)
                    ?? $candidates->firstWhere('par_defaut', true)
                    ?? ($candidates->count() === 1 ? $candidates->first() : null);
            }

            $l->debit = Montant::texte(Montant::de((string) $l->debit));
            $l->credit = Montant::texte(Montant::de((string) $l->credit));
            $l->date = substr((string) $l->date, 0, 10);
            $mouvement = Montant::de($l->credit)->minus(Montant::de($l->debit)); // crédit − débit
            $l->rubrique_id = $rubrique?->id;
            $l->rubrique_code = $rubrique?->code;
            $l->exclue = $exclue;
            $l->montant = Montant::texte($rubrique?->sens === 'debit' ? $mouvement->negated() : $mouvement);
            $l->explicite = $affectations->has($l->id);

            return $l;
        });
    }

    /**
     * Total par rubrique des lignes affectées.
     *
     * @param  Collection<int, stdClass>  $lignes
     * @return array<int, BigDecimal>
     */
    public static function totaux(Collection $lignes): array
    {
        $totaux = [];
        foreach ($lignes as $l) {
            if ($l->rubrique_id !== null && ! $l->exclue) {
                $totaux[$l->rubrique_id] = ($totaux[$l->rubrique_id] ?? BigDecimal::zero())->plus(Montant::de($l->montant));
            }
        }

        return $totaux;
    }
}
