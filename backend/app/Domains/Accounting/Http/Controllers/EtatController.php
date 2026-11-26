<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Services\Etats\Balance;
use App\Domains\Accounting\Services\Etats\FiltresEtat;
use App\Domains\Accounting\Services\Etats\GrandLivre;
use App\Domains\Accounting\Services\Etats\Journaux;
use App\Domains\Core\Support\ComptableContext;
use App\Support\Export\Exporteur;
use App\Support\Export\Tableau;
use App\Support\Montant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * États comptables : JSON pour l'écran, ou export (?format=xlsx|pdf).
 */
class EtatController
{
    public function __construct(
        private readonly ComptableContext $contexte,
        private readonly Exporteur $exporteur,
    ) {}

    /**
     * Totaux et solde d'un compte sur l'exercice en cours (brouillard compris), éventuellement
     * pour un tiers : affichés au pied de la saisie (« Mvt compte »).
     */
    public function soldeCompte(Request $request, int $id): Response
    {
        $request->validate(['tiers_id' => ['nullable', 'integer']]);
        $compte = Compte::query()->where('entreprise_id', $this->contexte->entreprise()->id)->findOrFail($id);

        $totaux = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->where('e.exercice_id', $this->contexte->exercice()->id)
            ->where('l.compte_id', $compte->id)
            ->when($request->filled('tiers_id'), fn ($q) => $q->where('l.tiers_id', $request->integer('tiers_id')))
            ->selectRaw('COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit')
            ->first();

        $debit = Montant::de((string) ($totaux->debit ?? '0'));
        $credit = Montant::de((string) ($totaux->credit ?? '0'));

        return response()->json(['data' => [
            'compte' => $compte->only('id', 'numero', 'libelle'),
            'debit' => Montant::texte($debit),
            'credit' => Montant::texte($credit),
            'solde' => Montant::texte($debit->minus($credit)),
        ]]);
    }

    public function balance(Request $request, Balance $balance): Response
    {
        $request->validate(['type' => ['nullable', 'in:generale,auxiliaire'], 'colonnes' => ['nullable', 'in:4,6,8']]);
        $f = FiltresEtat::depuisRequete($request, $this->contexte->exercice());
        $auxiliaire = $request->input('type') === 'auxiliaire';
        $resultat = $balance->calculer($f, $auxiliaire);

        if ($this->format($request) === 'json') {
            return response()->json(['data' => $resultat]);
        }

        $colonnes = (int) $request->input('colonnes', 6);
        $cols = [['cle' => 'numero', 'libelle' => $auxiliaire ? 'Tiers' : 'Compte'], ['cle' => 'libelle', 'libelle' => 'Libellé']];
        $m = fn (string $cle, string $libelle) => ['cle' => $cle, 'libelle' => $libelle, 'type' => 'montant'];
        if ($colonnes === 8) {
            $cols = [...$cols, $m('ouv_d', 'Ouverture débit'), $m('ouv_c', 'Ouverture crédit')];
        }
        $cols = [...$cols, $m('mvt_d', 'Mouvements débit'), $m('mvt_c', 'Mouvements crédit')];
        if ($colonnes >= 6) {
            $cols = [...$cols, $m('cum_d', 'Cumul débit'), $m('cum_c', 'Cumul crédit')];
        }
        $cols = [...$cols, $m('solde_d', 'Solde débiteur'), $m('solde_c', 'Solde créditeur')];

        return $this->exporteur->telecharger(new Tableau(
            $auxiliaire ? 'Balance auxiliaire' : 'Balance générale',
            $this->sousTitre($f),
            $cols,
            $resultat['lignes'],
            ['numero' => 'TOTAL', 'libelle' => ''] + $resultat['totaux'],
            $colonnes >= 6,
        ), $this->format($request));
    }

    public function grandLivre(Request $request, GrandLivre $grandLivre): Response
    {
        $request->validate(['type' => ['nullable', 'in:general,auxiliaire']]);
        $f = FiltresEtat::depuisRequete($request, $this->contexte->exercice());
        $auxiliaire = $request->input('type') === 'auxiliaire';
        $comptes = $grandLivre->calculer($f, null, null, $auxiliaire);

        if ($this->format($request) === 'json') {
            return response()->json(['data' => $comptes]);
        }

        return $this->exporteur->telecharger(new Tableau(
            $auxiliaire ? 'Grand livre auxiliaire' : 'Grand livre général',
            $this->sousTitre($f),
            $this->colonnesMouvements(),
            $this->aplatir($comptes),
            null,
            true,
        ), $this->format($request));
    }

    /** Interrogation d'un compte : mouvements, solde progressif, lettrage. */
    public function interrogation(Request $request, GrandLivre $grandLivre): Response
    {
        $request->validate(['compte_id' => ['required', 'integer'], 'tiers_id' => ['nullable', 'integer']]);
        $compte = Compte::duDossier($this->contexte->entreprise()->id)->findOrFail($request->integer('compte_id'));
        $f = FiltresEtat::depuisRequete($request, $this->contexte->exercice());
        $resultat = $grandLivre->calculer($f, $compte->id, $request->filled('tiers_id') ? $request->integer('tiers_id') : null);
        $bloc = $resultat[0] ?? ['id' => $compte->id, 'numero' => $compte->numero, 'libelle' => $compte->libelle, 'report' => '0.000', 'lignes' => [], 'total_debit' => '0.000', 'total_credit' => '0.000', 'solde' => '0.000'];

        if ($this->format($request) === 'json') {
            return response()->json(['data' => $bloc]);
        }

        return $this->exporteur->telecharger(new Tableau(
            "Compte {$compte->numero} — {$compte->libelle}",
            $this->sousTitre($f),
            $this->colonnesMouvements(),
            $this->aplatir([$bloc]),
            null,
            true,
        ), $this->format($request));
    }

    public function journaux(Request $request, Journaux $journaux): Response
    {
        $f = FiltresEtat::depuisRequete($request, $this->contexte->exercice());
        $resultat = $journaux->centralisateur($f);

        if ($this->format($request) === 'json') {
            return response()->json(['data' => $resultat]);
        }

        return $this->exporteur->telecharger(new Tableau(
            'Journal centralisateur',
            $this->sousTitre($f),
            [
                ['cle' => 'journal', 'libelle' => 'Journal'],
                ['cle' => 'libelle', 'libelle' => 'Libellé'],
                ['cle' => 'mois', 'libelle' => 'Mois'],
                ['cle' => 'pieces', 'libelle' => 'Pièces'],
                ['cle' => 'debit', 'libelle' => 'Débit', 'type' => 'montant'],
                ['cle' => 'credit', 'libelle' => 'Crédit', 'type' => 'montant'],
            ],
            $resultat['lignes'],
            ['journal' => 'TOTAL'] + $resultat['totaux'],
        ), $this->format($request));
    }

    private function format(Request $request): string
    {
        $request->validate(['format' => ['nullable', 'in:json,xlsx,pdf']]);

        return $request->input('format', 'json');
    }

    private function sousTitre(FiltresEtat $f): string
    {
        $e = $this->contexte->entreprise();

        return sprintf('%s — exercice %s — du %s au %s%s', $e->raison_sociale, $f->exercice->code,
            $f->du->format('d/m/Y'), $f->au->format('d/m/Y'), $f->inclureBrouillard ? ' (brouillard inclus)' : '');
    }

    /** @return list<array{cle: string, libelle: string, type?: 'texte'|'montant'|'date'}> */
    private function colonnesMouvements(): array
    {
        return [
            ['cle' => 'date', 'libelle' => 'Date'],
            ['cle' => 'journal', 'libelle' => 'Jnl'],
            ['cle' => 'numero_piece', 'libelle' => 'Pièce'],
            ['cle' => 'libelle', 'libelle' => 'Libellé'],
            ['cle' => 'tiers', 'libelle' => 'Tiers'],
            ['cle' => 'debit', 'libelle' => 'Débit', 'type' => 'montant'],
            ['cle' => 'credit', 'libelle' => 'Crédit', 'type' => 'montant'],
            ['cle' => 'solde', 'libelle' => 'Solde', 'type' => 'montant'],
        ];
    }

    /**
     * Comptes du grand livre → lignes à plat (titre, report, mouvements, total).
     *
     * @param  list<array<string, mixed>>  $comptes
     * @return list<array<string, mixed>>
     */
    private function aplatir(array $comptes): array
    {
        $lignes = [];
        foreach ($comptes as $c) {
            $lignes[] = ['_style' => 'titre', 'date' => "{$c['numero']} — {$c['libelle']}"];
            $lignes[] = ['libelle' => 'Report à nouveau', 'solde' => $c['report']];
            foreach ($c['lignes'] as $l) {
                $lignes[] = $l;
            }
            $lignes[] = ['_style' => 'total', 'libelle' => "Total {$c['numero']}", 'debit' => $c['total_debit'], 'credit' => $c['total_credit'], 'solde' => $c['solde']];
        }

        return $lignes;
    }
}
