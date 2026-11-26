<?php

namespace App\Domains\Accounting\Services\Lettrage;

use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Lettrage;
use App\Domains\Accounting\Models\LigneEcriture;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * Lettrage manuel, partiel et automatique des comptes lettrables d'un dossier.
 *
 * Le lettrage porte sur l'ensemble des exercices du dossier (une facture 2025 peut être
 * réglée en 2026). Les lignes doivent appartenir au même compte et, s'il s'agit d'un
 * compte collectif, au même tiers.
 */
final class ServiceLettrage
{
    /**
     * Lettre un ensemble de lignes. Total si solde nul, sinon partiel (sur demande explicite).
     *
     * @param  list<int>  $ligneIds
     */
    public function lettrer(int $entrepriseId, array $ligneIds, bool $partiel, ?int $userId, string $origine = 'manuel'): Lettrage
    {
        return DB::transaction(function () use ($entrepriseId, $ligneIds, $partiel, $userId, $origine) {
            $lignes = $this->lignesDuDossier($entrepriseId)->whereIn('l.id', $ligneIds)->lockForUpdate()->get();

            if ($lignes->count() !== count(array_unique($ligneIds)) || $lignes->count() < 2) {
                throw ValidationException::withMessages(['lignes' => 'Sélectionnez au moins deux lignes du dossier.']);
            }
            if ($lignes->pluck('compte_id')->unique()->count() > 1) {
                throw ValidationException::withMessages(['lignes' => 'Les lignes doivent appartenir au même compte.']);
            }
            if ($lignes->pluck('tiers_id')->unique()->count() > 1) {
                throw ValidationException::withMessages(['lignes' => 'Les lignes doivent concerner le même tiers.']);
            }
            if ($lignes->whereNotNull('lettrage_id')->isNotEmpty()) {
                throw ValidationException::withMessages(['lignes' => 'Certaines lignes sont déjà lettrées : délettrez-les d’abord.']);
            }

            $compte = Compte::withoutGlobalScopes()->findOrFail($lignes->first()->compte_id);
            if (! $compte->lettrable) {
                throw ValidationException::withMessages(['lignes' => "Le compte {$compte->numero} n'est pas lettrable."]);
            }

            $solde = $this->solde($lignes);
            if (! $solde->isZero() && ! $partiel) {
                throw ValidationException::withMessages(['lignes' => 'Lettrage déséquilibré (écart '.Montant::texte($solde->abs()).') : cochez « lettrage partiel » pour lettrer malgré l’écart.']);
            }

            $lettrage = Lettrage::withoutGlobalScopes()->create([
                'cabinet_id' => $compte->cabinet_id,
                'entreprise_id' => $entrepriseId,
                'compte_id' => $compte->id,
                'code' => $this->prochainCode($compte->id),
                'type' => $solde->isZero() ? 'total' : 'partiel',
                'ecart' => Montant::texte($solde),
                'origine' => $origine,
                'user_id' => $userId,
            ]);

            // Mise à jour en masse : seul le champ de suivi change (autorisé sur les écritures validées)
            LigneEcriture::whereIn('id', $lignes->pluck('id'))->update(['lettrage_id' => $lettrage->id]);

            return $lettrage;
        });
    }

    public function delettrer(int $entrepriseId, int $lettrageId): void
    {
        DB::transaction(function () use ($entrepriseId, $lettrageId) {
            $lettrage = Lettrage::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)->findOrFail($lettrageId);
            LigneEcriture::where('lettrage_id', $lettrage->id)->update(['lettrage_id' => null]);
            activity('lettrage')->performedOn($lettrage)->log("délettrage {$lettrage->code}");
            $lettrage->delete();
        });
    }

    /**
     * Lettrage automatique d'un compte (ou de tous les comptes lettrables).
     *
     * Stratégies, dans l'ordre :
     *   1. référence : lignes d'un même tiers partageant la même référence de pièce, soldées ;
     *   2. montant   : une ligne au débit et une au crédit de même montant (même tiers) ;
     *   3. combinaison : un règlement soldant jusqu'à `maxLignes` factures, dans une fenêtre de `jours`.
     *
     * @param  list<string>  $strategies
     * @return array{lettrages: int, lignes: int}
     */
    public function automatique(int $entrepriseId, ?int $compteId, array $strategies, int $maxLignes, int $jours, ?int $userId): array
    {
        $comptes = Compte::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)->where('lettrable', true)
            ->when($compteId, fn ($q) => $q->whereKey($compteId))->pluck('id');

        $total = ['lettrages' => 0, 'lignes' => 0];

        foreach ($comptes as $id) {
            // Regroupement par tiers (null pour un compte non collectif)
            $parTiers = $this->lignesDuDossier($entrepriseId)
                ->where('l.compte_id', $id)->whereNull('l.lettrage_id')
                ->orderBy('e.date')->orderBy('l.id')->get()
                ->groupBy(fn ($l) => (string) $l->tiers_id);

            foreach ($parTiers as $lignes) {
                foreach ($this->groupesASolder($lignes, $strategies, $maxLignes, $jours) as $groupe) {
                    $this->lettrer($entrepriseId, $groupe, false, $userId, 'auto');
                    $total['lettrages']++;
                    $total['lignes'] += count($groupe);
                }
            }
        }

        return $total;
    }

    /**
     * Groupes de lignes soldés trouvés par les stratégies (sans recouvrement).
     *
     * @param  Collection<int, stdClass>  $lignes
     * @param  list<string>  $strategies
     * @return list<list<int>>
     */
    private function groupesASolder(Collection $lignes, array $strategies, int $maxLignes, int $jours): array
    {
        $libres = $lignes->keyBy('id');
        $groupes = [];
        $prendre = function (array $ids) use (&$libres, &$groupes) {
            $groupes[] = $ids;
            foreach ($ids as $id) {
                $libres->forget($id);
            }
        };
        $signe = fn ($l) => Montant::de((string) $l->debit)->minus(Montant::de((string) $l->credit));

        if (in_array('reference', $strategies, true)) {
            foreach ($libres->whereNotNull('reference')->where('reference', '!=', '')->groupBy('reference') as $groupe) {
                if ($groupe->count() >= 2 && $this->solde($groupe)->isZero()) {
                    $prendre($groupe->pluck('id')->all());
                }
            }
        }

        if (in_array('montant', $strategies, true)) {
            foreach ($libres->values() as $l) {
                if (! $libres->has($l->id)) {
                    continue;
                }
                $montant = $signe($l);
                $contrepartie = $libres->first(fn ($x) => $x->id !== $l->id && $signe($x)->isEqualTo($montant->negated()));
                if ($contrepartie) {
                    $prendre([$l->id, $contrepartie->id]);
                }
            }
        }

        if (in_array('combinaison', $strategies, true)) {
            // Chaque mouvement d'un sens est soldé par une combinaison de mouvements de l'autre sens
            foreach ($libres->values() as $pivot) {
                if (! $libres->has($pivot->id)) {
                    continue;
                }
                $cible = $signe($pivot)->negated();
                $date = Carbon::parse($pivot->date);
                $candidats = $libres
                    ->filter(fn ($x) => $x->id !== $pivot->id
                        && $signe($x)->isPositive() === $cible->isPositive()
                        && abs($date->diffInDays(Carbon::parse($x->date))) <= $jours)
                    ->take(20)->values()->all();

                $combinaison = $this->sousEnsemble($candidats, $cible, $maxLignes - 1, $signe);
                if ($combinaison !== null) {
                    $prendre([$pivot->id, ...$combinaison]);
                }
            }
        }

        return $groupes;
    }

    /**
     * Recherche d'un sous-ensemble de lignes dont la somme vaut exactement $cible (profondeur limitée).
     *
     * @param  list<object>  $candidats
     * @param  callable(object): BigDecimal  $signe
     * @return list<int>|null
     */
    private function sousEnsemble(array $candidats, BigDecimal $cible, int $max, callable $signe, int $depart = 0): ?array
    {
        if ($max <= 0) {
            return null;
        }
        for ($i = $depart; $i < count($candidats); $i++) {
            $valeur = $signe($candidats[$i]);
            if ($valeur->isEqualTo($cible)) {
                return [$candidats[$i]->id];
            }
            // On ne poursuit que si le reste garde le même signe (pas de dépassement)
            $reste = $cible->minus($valeur);
            if ($reste->isPositive() === $cible->isPositive() && ! $reste->isZero()) {
                $suite = $this->sousEnsemble($candidats, $reste, $max - 1, $signe, $i + 1);
                if ($suite !== null) {
                    return [$candidats[$i]->id, ...$suite];
                }
            }
        }

        return null;
    }

    private function prochainCode(int $compteId): string
    {
        $codes = Lettrage::withoutGlobalScopes()->where('compte_id', $compteId)->lockForUpdate()->pluck('code');
        $max = $codes->sortBy(fn ($c) => CodeLettrage::rang($c))->last();

        return CodeLettrage::suivant($max);
    }

    /** @param Collection<int, stdClass> $lignes */
    private function solde(Collection $lignes): BigDecimal
    {
        return Montant::somme($lignes->pluck('debit')->map(fn ($v) => (string) $v))
            ->minus(Montant::somme($lignes->pluck('credit')->map(fn ($v) => (string) $v)));
    }

    /** Lignes du dossier (tous exercices) avec les informations utiles au lettrage. */
    public function lignesDuDossier(int $entrepriseId): Builder
    {
        return DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->where('e.entreprise_id', $entrepriseId)
            ->select(['l.id', 'l.compte_id', 'l.tiers_id', 'l.debit', 'l.credit', 'l.lettrage_id', 'l.libelle', 'e.date', 'e.reference', 'e.numero_piece', 'e.journal_id', 'e.statut', 'e.id as ecriture_id']);
    }
}
