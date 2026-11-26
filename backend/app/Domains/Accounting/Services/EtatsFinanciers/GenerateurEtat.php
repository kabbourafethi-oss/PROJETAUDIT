<?php

namespace App\Domains\Accounting\Services\EtatsFinanciers;

use App\Domains\Accounting\Models\ModeleEtat;
use App\Domains\Accounting\Models\RubriqueEtat;
use App\Domains\Core\Models\Exercice;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Calcule un état financier à partir d'un modèle, pour l'exercice N et l'exercice précédent.
 *
 * Valeur de base d'un compte selon le type de rubrique (en « débit − crédit ») :
 *   solde      : solde de clôture (à-nouveaux compris) ;
 *   mouvement  : mouvements de l'exercice hors à-nouveaux ;
 *   variation  : solde de clôture − solde d'ouverture (à-nouveaux) ;
 *   tresorerie : flux de trésorerie attribués au compte de contrepartie (crédit − débit des
 *                lignes non-trésorerie des écritures qui mouvementent la trésorerie), plus les
 *                flux des écritures dont toutes les lignes de trésorerie portent une opération
 *                de trésorerie : ceux-là vont directement à la rubrique de l'opération ;
 *   tresorerie_debut / _fin : solde des comptes de trésorerie du modèle, à l'ouverture / clôture ;
 *   total_positif / total_negatif : total borné à sup(x ; 0) / inf(x ; 0) ;
 *   saisie     : zéro, sauf valeur forcée.
 * Les valeurs « forcées » (code → montant) remplacent le calcul de la rubrique (saisies de la liasse).
 * La rubrique présente « débit − crédit » si son sens est « debit », l'opposé sinon
 * (sauf « tresorerie », exprimé directement en encaissements positifs).
 */
final class GenerateurEtat
{
    /** @var array<int, array<string, array{solde: BigDecimal, ouverture: BigDecimal, mouvement: BigDecimal, tresorerie: BigDecimal}>> */
    private array $memo = [];

    /** @var array<string, array<string, BigDecimal>> flux affectés par opération, par rubrique */
    private array $memoRubriques = [];

    /**
     * @return array{modele: array<string, mixed>, exercice: string, exercice_precedent: ?string, lignes: list<array<string, mixed>>}
     */
    public function generer(ModeleEtat $modele, Exercice $exercice): array
    {
        $modele->loadMissing('rubriques');
        $precedent = $exercice->loadMissing('precedent')->precedent;

        $n = $this->valeurs($modele, $exercice);
        $n1 = $precedent ? $this->valeurs($modele, $precedent) : null;

        return [
            'modele' => $modele->only('id', 'code', 'libelle', 'type'),
            'exercice' => $exercice->code,
            'exercice_precedent' => $precedent?->code,
            'lignes' => $modele->rubriques->map(fn (RubriqueEtat $r) => [
                'code' => $r->code, 'libelle' => $r->libelle, 'niveau' => $r->niveau, 'type' => $r->type, 'gras' => $r->gras, 'note' => $r->note,
                'n' => $r->type === 'titre' ? null : Montant::texte($n[$r->code]),
                'n1' => $r->type === 'titre' || $n1 === null ? null : Montant::texte($n1[$r->code]),
            ])->values()->all(),
        ];
    }

    /**
     * Valeur de chaque rubrique (code → montant) pour un exercice.
     *
     * @param  array<string, BigDecimal>  $forces
     * @return array<string, BigDecimal>
     */
    public function valeurs(ModeleEtat $modele, Exercice $exercice, array $forces = []): array
    {
        $forces = array_change_key_case($forces, CASE_UPPER);
        $comptes = $this->donneesComptes($modele, $exercice);
        $parOperation = $this->memoRubriques[$this->cle($modele, $exercice)] ?? [];
        $rubriques = $modele->rubriques->keyBy(fn (RubriqueEtat $r) => strtoupper($r->code));
        $valeurs = [];

        $calculer = function (string $code, array $pile = []) use (&$calculer, &$valeurs, $rubriques, $comptes, $modele, $parOperation, $forces): BigDecimal {
            if (isset($valeurs[$code])) {
                return $valeurs[$code];
            }
            if (isset($forces[$code]) && $rubriques->has($code)) {
                return $valeurs[$code] = $forces[$code]->toScale(Montant::DECIMALES);
            }
            $r = $rubriques->get($code) ?? throw new InvalidArgumentException("Rubrique « {$code} » inconnue dans le modèle {$modele->code}.");
            if (in_array($code, $pile, true)) {
                throw new InvalidArgumentException("Formule circulaire autour de la rubrique « {$code} ».");
            }

            $valeur = match ($r->type) {
                'titre', 'saisie' => BigDecimal::zero(),
                'total', 'total_positif', 'total_negatif' => $this->borner($r->type, array_reduce(
                    Plages::formule($r->formule),
                    fn (BigDecimal $acc, array $terme) => $acc->plus($calculer($terme[1], [...$pile, $code])->multipliedBy($terme[0])),
                    BigDecimal::zero(),
                )),
                'tresorerie_debut', 'tresorerie_fin' => $this->somme($comptes, Plages::analyser($modele->comptes_tresorerie), $r->type === 'tresorerie_debut' ? 'ouverture' : 'solde', 'debit'),
                'tresorerie' => $this->somme($comptes, Plages::analyser($r->plages), 'tresorerie', 'tresorerie')
                    ->plus($parOperation[$code] ?? BigDecimal::zero()),
                'solde', 'mouvement', 'variation' => $this->somme($comptes, Plages::analyser($r->plages), $r->type, $r->sens),
                default => throw new InvalidArgumentException("Type de rubrique inconnu : {$r->type}."),
            };

            return $valeurs[$code] = $valeur->toScale(Montant::DECIMALES);
        };

        foreach ($rubriques->keys() as $code) {
            $calculer((string) $code);
        }

        return $valeurs;
    }

    private function borner(string $type, BigDecimal $valeur): BigDecimal
    {
        return match ($type) {
            'total_positif' => BigDecimal::max($valeur, BigDecimal::zero()),
            'total_negatif' => BigDecimal::min($valeur, BigDecimal::zero()),
            default => $valeur,
        };
    }

    /**
     * @param  array<string, array{solde: BigDecimal, ouverture: BigDecimal, mouvement: BigDecimal, tresorerie: BigDecimal}>  $comptes
     * @param  list<array{de: string, a: string, signe: int, filtre: ?string}>  $plages
     */
    private function somme(array $comptes, array $plages, string $type, string $sens): BigDecimal
    {
        $total = BigDecimal::zero();
        foreach ($plages as $plage) {
            foreach ($comptes as $numero => $c) {
                if (! Plages::contient($plage, (string) $numero)) {
                    continue;
                }
                $base = match ($type) {
                    'solde', 'ouverture' => $c[$type],
                    'mouvement' => $c['mouvement'],
                    'variation' => $c['solde']->minus($c['ouverture']),
                    'tresorerie' => $c['tresorerie'],
                    default => BigDecimal::zero(),
                };
                // Filtre (D) / (C) : sur le sens du solde de clôture du compte
                $reference = $type === 'mouvement' ? $c['mouvement'] : $c['solde'];
                if (($plage['filtre'] === 'D' && ! $reference->isPositive()) || ($plage['filtre'] === 'C' && ! $reference->isNegative())) {
                    continue;
                }
                $valeur = match ($sens) {
                    'credit' => $base->negated(),
                    default => $base,           // « debit », ou « tresorerie » déjà orienté
                };
                $total = $total->plus($valeur->multipliedBy($plage['signe']));
            }
        }

        return $total;
    }

    /**
     * Agrégats par numéro de compte (débit − crédit) : clôture, ouverture, mouvements, flux de trésorerie.
     *
     * @return array<string, array{solde: BigDecimal, ouverture: BigDecimal, mouvement: BigDecimal, tresorerie: BigDecimal}>
     */
    private function donneesComptes(ModeleEtat $modele, Exercice $exercice): array
    {
        $cle = $this->cle($modele, $exercice);
        if (isset($this->memo[$cle])) {
            return $this->memo[$cle];
        }

        $rows = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('journaux as j', 'j.id', '=', 'e.journal_id')
            ->join('plan_comptable as c', 'c.id', '=', 'l.compte_id')
            ->where('e.exercice_id', $exercice->id)
            ->groupBy('c.numero')
            ->selectRaw("c.numero,
                SUM(l.debit) - SUM(l.credit) AS solde,
                SUM(CASE WHEN j.type = 'a_nouveaux' THEN l.debit - l.credit ELSE 0 END) AS ouverture")
            ->get();

        $comptes = [];
        foreach ($rows as $r) {
            $solde = Montant::de((string) $r->solde);
            $ouverture = Montant::de((string) $r->ouverture);
            $comptes[(string) $r->numero] = ['solde' => $solde, 'ouverture' => $ouverture, 'mouvement' => $solde->minus($ouverture), 'tresorerie' => BigDecimal::zero()];
        }

        if ($modele->type === 'flux') {
            [$parCompte, $parRubrique] = $this->fluxTresorerie($exercice, Plages::analyser($modele->comptes_tresorerie));
            foreach ($parCompte as $numero => $flux) {
                $comptes[$numero] ??= ['solde' => BigDecimal::zero(), 'ouverture' => BigDecimal::zero(), 'mouvement' => BigDecimal::zero(), 'tresorerie' => BigDecimal::zero()];
                $comptes[$numero]['tresorerie'] = $flux;
            }
            $this->memoRubriques[$cle] = $parRubrique;
        }

        return $this->memo[$cle] = $comptes;
    }

    private function cle(ModeleEtat $modele, Exercice $exercice): string
    {
        return $exercice->id.'|'.($modele->type === 'flux' ? (string) $modele->comptes_tresorerie : '');
    }

    /**
     * Encaissements (+) / décaissements (−) attribués aux comptes de contrepartie.
     *
     * Pour chaque écriture (hors à-nouveaux) qui mouvemente la trésorerie, chaque ligne
     * non-trésorerie porte un flux égal à son « crédit − débit ». L'écriture étant équilibrée,
     * la somme de ces flux est exactement la variation de trésorerie qu'elle produit ;
     * un virement entre deux comptes de trésorerie ne produit aucun flux.
     *
     * Exception : si TOUTES les lignes de trésorerie de l'écriture portent une opération de
     * trésorerie, le mouvement de chacune (débit − crédit) va à la rubrique de son opération
     * (une opération sans rubrique, comme un virement interne, ne produit aucun flux).
     *
     * @param  list<array{de: string, a: string, signe: int, filtre: ?string}>  $tresorerie
     * @return array{0: array<string, BigDecimal>, 1: array<string, BigDecimal>} flux par compte, flux par rubrique
     */
    private function fluxTresorerie(Exercice $exercice, array $tresorerie): array
    {
        $estTresorerie = fn (string $numero) => collect($tresorerie)->contains(fn ($p) => Plages::contient($p, $numero));

        $lignes = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('journaux as j', 'j.id', '=', 'e.journal_id')
            ->join('plan_comptable as c', 'c.id', '=', 'l.compte_id')
            ->leftJoin('operations_tresorerie as o', 'o.id', '=', 'l.operation_tresorerie_id')
            ->where('e.exercice_id', $exercice->id)
            ->where('j.type', '!=', 'a_nouveaux')
            ->get(['l.ecriture_id', 'c.numero', 'l.debit', 'l.credit', 'l.operation_tresorerie_id', 'o.rubrique']);

        $parEcriture = $lignes->groupBy('ecriture_id');
        $flux = [];
        $parRubrique = [];
        foreach ($parEcriture as $lignesEcriture) {
            $lignesTresorerie = $lignesEcriture->filter(fn ($l) => $estTresorerie((string) $l->numero));
            if ($lignesTresorerie->isEmpty()) {
                continue;
            }

            if ($lignesTresorerie->every(fn ($l) => $l->operation_tresorerie_id !== null)) {
                foreach ($lignesTresorerie as $l) {
                    if ($l->rubrique === null || $l->rubrique === '') {
                        continue;
                    }
                    $code = strtoupper((string) $l->rubrique);
                    $montant = Montant::de((string) $l->debit)->minus(Montant::de((string) $l->credit));
                    $parRubrique[$code] = ($parRubrique[$code] ?? BigDecimal::zero())->plus($montant);
                }

                continue;
            }

            foreach ($lignesEcriture as $l) {
                if ($estTresorerie((string) $l->numero)) {
                    continue;
                }
                $montant = Montant::de((string) $l->credit)->minus(Montant::de((string) $l->debit));
                $flux[(string) $l->numero] = ($flux[(string) $l->numero] ?? BigDecimal::zero())->plus($montant);
            }
        }

        return [$flux, $parRubrique];
    }
}
