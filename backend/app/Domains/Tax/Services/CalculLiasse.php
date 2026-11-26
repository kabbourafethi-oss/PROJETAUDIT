<?php

namespace App\Domains\Tax\Services;

use App\Domains\Accounting\Models\ModeleEtat;
use App\Domains\Accounting\Models\RubriqueEtat;
use App\Domains\Accounting\Services\EtatsFinanciers\GenerateurEtat;
use App\Domains\Accounting\Services\EtatsFinanciers\Plages;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\Exercice;
use App\Domains\Tax\Data\LiasseFiscaleParDefaut;
use App\Domains\Tax\Models\LiasseFiscale;
use App\Domains\Tax\Models\LigneLiasse;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Calcul de la liasse fiscale d'un exercice (N et N−1) sur le moteur des états financiers :
 * les lignes du dossier forment un modèle d'état « en mémoire », les valeurs saisies sont forcées.
 */
final class CalculLiasse
{
    private GenerateurEtat $generateur;

    public function __construct()
    {
        $this->generateur = new GenerateurEtat;
    }

    /** Installe les lignes par défaut du dossier (idempotent). */
    public static function initialiser(Entreprise $entreprise): void
    {
        if (LigneLiasse::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->exists()) {
            return;
        }
        $base = ['cabinet_id' => $entreprise->cabinet_id, 'entreprise_id' => $entreprise->id];
        foreach (array_chunk(LiasseFiscaleParDefaut::lignes(), 100) as $lot) {
            LigneLiasse::withoutGlobalScopes()->insert(array_map(fn ($l) => $base + $l, $lot));
        }
    }

    /**
     * @return list<array<string, mixed>> lignes avec valeurs N (calculée et retenue) et N−1
     */
    public function calculer(LiasseFiscale $liasse): array
    {
        $lignes = $this->lignes($liasse->entreprise_id);
        $modele = $this->modele($lignes);
        $exercice = $liasse->exercice()->firstOrFail();
        $saisies = $this->saisies($liasse);

        $calcule = $this->generateur->valeurs($modele, $exercice);
        $retenu = $saisies === [] ? $calcule : $this->generateur->valeurs($modele, $exercice, $saisies);

        $precedent = $exercice->loadMissing('precedent')->precedent;
        $n1 = null;
        if ($precedent !== null) {
            $liasseN1 = LiasseFiscale::withoutGlobalScopes()->where('entreprise_id', $liasse->entreprise_id)->where('exercice_id', $precedent->id)->first();
            $n1 = $this->generateur->valeurs($modele, $precedent, $liasseN1 ? $this->saisies($liasseN1) : []);
        }

        return $lignes->map(fn (LigneLiasse $l) => [
            'id' => $l->id, 'formulaire' => $l->formulaire, 'code' => $l->code, 'libelle' => $l->libelle, 'type' => $l->type,
            'niveau' => $l->niveau, 'parent_code' => $l->parent_code, 'calcul' => $l->calcul, 'sens' => $l->sens,
            'plages' => $l->plages, 'formule' => $l->formule,
            'calcule' => Montant::texte($calcule[$l->code]),
            'n' => Montant::texte($retenu[$l->code]),
            'saisie' => isset($saisies[$l->code]),
            'n1' => $n1 === null ? null : Montant::texte($n1[$l->code]),
        ])->values()->all();
    }

    /**
     * Contrôles de cohérence de la liasse.
     *
     * @param  list<array<string, mixed>>  $lignes  résultat de calculer()
     * @return list<array{libelle: string, gauche: string, droite: string, ecart: string, ok: bool}>
     */
    public function controles(LiasseFiscale $liasse, array $lignes): array
    {
        $v = collect($lignes)->mapWithKeys(fn ($l) => [$l['code'] => Montant::de($l['n'])]);
        $get = fn (string $code) => $v->get($code, BigDecimal::zero());
        $controle = function (string $libelle, BigDecimal $gauche, BigDecimal $droite) {
            $ecart = $gauche->minus($droite);

            return ['libelle' => $libelle, 'gauche' => Montant::texte($gauche), 'droite' => Montant::texte($droite), 'ecart' => Montant::texte($ecart), 'ok' => $ecart->isZero()];
        };

        $controles = [
            $controle('Équilibre : total des actifs (net) = total des capitaux propres et passifs', $get('F60012068'), $get('F60020053')),
            $controle('Résultat du bilan = résultat net de l’état de résultat', $get('F60020007'), $get('F60030084')),
            $controle('Variation de trésorerie = trésorerie de clôture − trésorerie d’ouverture', $get('F60040025'), $get('F60040027')->minus($get('F60040026'))),
            $controle('Résultat fiscal : résultat comptable repris = résultat après modifications comptables + impôt', $get('F60050002'), $get('F60030089')->plus($get('F60030077'))),
        ];

        $nonAffectes = $this->comptesNonAffectes($liasse);
        $controles[] = [
            'libelle' => 'Comptes à solde non nul non repris dans la liasse'.($nonAffectes === [] ? '' : ' : '.implode(', ', array_slice($nonAffectes, 0, 15)).(count($nonAffectes) > 15 ? '…' : '')),
            'gauche' => (string) count($nonAffectes), 'droite' => '0', 'ecart' => (string) count($nonAffectes), 'ok' => $nonAffectes === [],
        ];

        return $controles;
    }

    /**
     * Comptes des classes 1 à 7 à solde non nul qu'aucune ligne « comptes » du bilan (classes 1 à 5)
     * ou de l'état de résultat (classes 6 et 7) ne couvre.
     *
     * @return list<string>
     */
    public function comptesNonAffectes(LiasseFiscale $liasse): array
    {
        $lignes = $this->lignes($liasse->entreprise_id);
        $plages = fn (array $formulaires) => $lignes->whereIn('formulaire', $formulaires)
            ->filter(fn (LigneLiasse $l) => in_array($l->calcul, ['solde', 'mouvement'], true) && $l->plages)
            ->flatMap(fn (LigneLiasse $l) => Plages::analyser($l->plages))->all();
        $bilan = $plages(['actif', 'passif']);
        $resultat = $plages(['resultat']);

        $soldes = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('plan_comptable as c', 'c.id', '=', 'l.compte_id')
            ->where('e.exercice_id', $liasse->exercice_id)
            ->groupBy('c.numero')
            ->selectRaw('c.numero, SUM(l.debit) - SUM(l.credit) AS solde')
            ->get();

        $manquants = [];
        foreach ($soldes as $s) {
            $numero = (string) $s->numero;
            $solde = Montant::de((string) $s->solde);
            if ($solde->isZero() || ! preg_match('/^[1-7]/', $numero)) {
                continue;
            }
            $couvrantes = in_array($numero[0], ['6', '7'], true) ? $resultat : $bilan;
            $couvert = collect($couvrantes)->contains(fn ($p) => $p['signe'] === 1 && Plages::contient($p, $numero)
                && ($p['filtre'] === null || ($p['filtre'] === 'D' && $solde->isPositive()) || ($p['filtre'] === 'C' && $solde->isNegative())));
            if (! $couvert) {
                $manquants[] = $numero;
            }
        }

        return $manquants;
    }

    /** @return Collection<int, LigneLiasse> */
    public function lignes(int $entrepriseId): Collection
    {
        return LigneLiasse::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)
            ->orderByRaw("CASE formulaire WHEN 'actif' THEN 1 WHEN 'passif' THEN 2 WHEN 'resultat' THEN 3 WHEN 'flux' THEN 4 ELSE 5 END")
            ->orderBy('ordre')->get();
    }

    /** @param Collection<int, LigneLiasse> $lignes */
    private function modele(Collection $lignes): ModeleEtat
    {
        $modele = new ModeleEtat(['code' => 'LIASSE', 'libelle' => 'Liasse fiscale', 'type' => 'liasse', 'comptes_tresorerie' => LiasseFiscaleParDefaut::COMPTES_TRESORERIE]);
        $modele->setRelation('rubriques', $lignes->map(fn (LigneLiasse $l) => new RubriqueEtat([
            'ordre' => $l->ordre, 'code' => $l->code, 'libelle' => $l->libelle, 'niveau' => $l->niveau,
            'type' => $l->calcul, 'sens' => $l->sens, 'plages' => $l->plages, 'formule' => $l->formule,
        ]))->values());

        return $modele;
    }

    /** @return array<string, BigDecimal> */
    private function saisies(LiasseFiscale $liasse): array
    {
        return $liasse->saisies()->get()->mapWithKeys(fn ($s) => [$s->code => Montant::de((string) $s->valeur)])->all();
    }
}
