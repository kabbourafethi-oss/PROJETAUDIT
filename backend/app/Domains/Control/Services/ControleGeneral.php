<?php

namespace App\Domains\Control\Services;

use App\Domains\Core\Models\Exercice;
use App\Support\Montant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Contrôle général d'un exercice : contrôles de cohérence de la comptabilité et des modules
 * (banque, paie, immobilisations, déclarations, documents).
 *
 * Chaque contrôle renvoie un statut (ok | alerte | erreur), un message et, au besoin, le détail
 * des anomalies (au plus 20 lignes) avec un lien vers l'écran qui permet de les corriger.
 * Un contrôle qui échoue techniquement est signalé en erreur sans interrompre les autres.
 */
final class ControleGeneral
{
    private const MAX_DETAILS = 20;

    /** @var array<string, array{0: string, 1: string}> code → [libellé, catégorie] */
    public const CONTROLES = [
        'equilibre' => ['Équilibre général débit / crédit', 'Comptabilité'],
        'ecritures_desequilibrees' => ['Écritures déséquilibrées', 'Comptabilité'],
        'trous_numerotation' => ['Continuité de la numérotation des pièces', 'Comptabilité'],
        'brouillard_ancien' => ['Écritures au brouillard depuis plus de 30 jours', 'Comptabilité'],
        'comptes_attente' => ['Comptes d’attente (47) non soldés', 'Comptabilité'],
        'caisse_creditrice' => ['Caisse créditrice', 'Trésorerie'],
        'tiers_soldes_anormaux' => ['Clients créditeurs et fournisseurs débiteurs', 'Tiers'],
        'lettrage_en_retard' => ['Lignes non lettrées depuis plus de 90 jours', 'Tiers'],
        'releves_non_rapproches' => ['Lignes de relevés bancaires non rapprochées', 'Trésorerie'],
        'tva_dm' => ['TVA collectée : comptabilité et déclarations mensuelles', 'Déclarations'],
        'paie_non_integree' => ['Paie validée non intégrée en comptabilité', 'Paie'],
        'dotations_manquantes' => ['Immobilisations sans dotation sur l’exercice', 'Immobilisations'],
        'documents_en_attente' => ['Documents reçus non traités depuis plus de 30 jours', 'Documents'],
    ];

    /**
     * @return list<array{code: string, libelle: string, categorie: string, statut: string, message: string, details: list<array<string, mixed>>, lien: ?string}>
     */
    public function executer(Exercice $exercice): array
    {
        $resultats = [];
        foreach (self::CONTROLES as $code => [$libelle, $categorie]) {
            try {
                $r = $this->{lcfirst(str_replace('_', '', ucwords($code, '_')))}($exercice);
            } catch (Throwable $e) {
                $r = ['erreur', 'Contrôle impossible : '.mb_substr($e->getMessage(), 0, 200), [], null];
            }
            [$statut, $message, $details, $lien] = $r + [2 => [], 3 => null];
            $resultats[] = [
                'code' => $code, 'libelle' => $libelle, 'categorie' => $categorie, 'statut' => $statut, 'message' => $message,
                'details' => array_slice($details, 0, self::MAX_DETAILS), 'lien' => $lien,
            ];
        }

        return $resultats;
    }

    /* ---------------------------------------------------------------- Comptabilité */

    /** @return array{0: string, 1: string, 2?: list<array<string, mixed>>, 3?: ?string} */
    private function equilibre(Exercice $x): array
    {
        $t = $this->lignes($x)->selectRaw('COALESCE(SUM(l.debit), 0) AS d, COALESCE(SUM(l.credit), 0) AS c')->first();
        $ecart = Montant::de((string) $t->d)->minus(Montant::de((string) $t->c));

        return $ecart->isZero()
            ? ['ok', 'Total des débits = total des crédits ('.Montant::texte(Montant::de((string) $t->d)).').']
            : ['erreur', 'Écart débit − crédit de '.Montant::texte($ecart).'.', [], '/comptabilite/etats/balance'];
    }

    /** @return array{0: string, 1: string, 2?: list<array<string, mixed>>, 3?: ?string} */
    private function ecrituresDesequilibrees(Exercice $x): array
    {
        $rows = $this->lignes($x)->join('journaux as j', 'j.id', '=', 'e.journal_id')
            ->groupBy('e.id', 'j.code', 'e.numero_piece', 'e.date', 'e.reference')
            // Écart d'au moins un millime : la base peut sommer les décimales en virgule flottante
            ->havingRaw('ABS(SUM(l.debit) - SUM(l.credit)) >= 0.0005')
            ->selectRaw('e.id, j.code AS journal, e.numero_piece, e.date, e.reference, SUM(l.debit) - SUM(l.credit) AS ecart')->get();

        return $rows->isEmpty()
            ? ['ok', 'Toutes les écritures sont équilibrées.']
            : ['erreur', $rows->count().' écriture(s) déséquilibrée(s).', $rows->map(fn ($r) => [
                'libelle' => "{$r->journal} n° {$r->numero_piece} du ".Carbon::parse($r->date)->format('d/m/Y').($r->reference ? " ({$r->reference})" : ''),
                'montant' => Montant::texte(Montant::de((string) $r->ecart)), 'lien' => "/comptabilite/saisie?ecriture={$r->id}",
            ])->all(), '/comptabilite/saisie'];
    }

    /** @return array{0: string, 1: string, 2?: list<array<string, mixed>>, 3?: ?string} */
    private function trousNumerotation(Exercice $x): array
    {
        $rows = DB::table('ecritures as e')->join('journaux as j', 'j.id', '=', 'e.journal_id')->where('e.exercice_id', $x->id)
            ->groupBy('e.journal_id', 'j.code', 'e.mois_numerotation')
            ->selectRaw('j.code AS journal, e.mois_numerotation AS mois, COUNT(*) AS n, MAX(e.numero_piece) AS maxi')->get()
            ->filter(fn ($r) => (int) $r->maxi > (int) $r->n);

        return $rows->isEmpty()
            ? ['ok', 'Aucun numéro de pièce manquant.']
            : ['alerte', $rows->count().' séquence(s) de numérotation incomplète(s) (pièces supprimées).', $rows->map(fn ($r) => [
                'libelle' => "Journal {$r->journal}".((int) $r->mois > 0 ? ' — mois '.$r->mois : ''),
                'valeur' => ((int) $r->maxi - (int) $r->n).' numéro(s) manquant(s) sur '.$r->maxi,
            ])->values()->all(), '/comptabilite/etats/journaux'];
    }

    /** @return array{0: string, 1: string, 2?: list<array<string, mixed>>, 3?: ?string} */
    private function brouillardAncien(Exercice $x): array
    {
        $rows = DB::table('ecritures as e')->join('journaux as j', 'j.id', '=', 'e.journal_id')->where('e.exercice_id', $x->id)
            ->where('e.statut', 'brouillard')->whereDate('e.date', '<', now()->subDays(30)->toDateString())
            ->orderBy('e.date')->get(['e.id', 'j.code AS journal', 'e.numero_piece', 'e.date', 'e.libelle']);

        return $rows->isEmpty()
            ? ['ok', 'Aucune écriture ancienne au brouillard.']
            : ['alerte', $rows->count().' écriture(s) au brouillard datée(s) de plus de 30 jours : à valider.', $rows->map(fn ($r) => [
                'libelle' => "{$r->journal} n° {$r->numero_piece} du ".Carbon::parse($r->date)->format('d/m/Y')." — {$r->libelle}",
                'lien' => "/comptabilite/saisie?ecriture={$r->id}",
            ])->all(), '/generation/validation'];
    }

    /** @return array{0: string, 1: string, 2?: list<array<string, mixed>>, 3?: ?string} */
    private function comptesAttente(Exercice $x): array
    {
        $rows = $this->soldes($x, fn ($q) => $q->where('c.numero', 'like', '47%')->where('c.numero', 'not like', '476%')->where('c.numero', 'not like', '477%'))
            ->filter(fn ($r) => ! Montant::de((string) $r->solde)->isZero());

        return $rows->isEmpty()
            ? ['ok', 'Les comptes d’attente sont soldés.']
            : ['alerte', $rows->count().' compte(s) d’attente non soldé(s).', $this->detailsComptes($rows), '/comptabilite/etats/interrogation'];
    }

    /** @return array{0: string, 1: string, 2?: list<array<string, mixed>>, 3?: ?string} */
    private function caisseCreditrice(Exercice $x): array
    {
        $rows = $this->soldes($x, fn ($q) => $q->where('c.numero', 'like', '54%'))->filter(fn ($r) => Montant::de((string) $r->solde)->isNegative());

        return $rows->isEmpty()
            ? ['ok', 'Aucune caisse créditrice.']
            : ['erreur', 'Solde créditeur en caisse : une caisse ne peut pas être négative.', $this->detailsComptes($rows), '/comptabilite/etats/interrogation'];
    }

    /* ---------------------------------------------------------------- Tiers */

    /** @return array{0: string, 1: string, 2?: list<array<string, mixed>>, 3?: ?string} */
    private function tiersSoldesAnormaux(Exercice $x): array
    {
        $rows = $this->lignes($x)->join('tiers as t', 't.id', '=', 'l.tiers_id')->whereIn('t.type', ['client', 'fournisseur'])
            ->groupBy('t.id', 't.nom', 't.type')->selectRaw('t.nom, t.type, SUM(l.debit) - SUM(l.credit) AS solde')->get()
            ->filter(function ($r) {
                $s = Montant::de((string) $r->solde);

                return $r->type === 'client' ? $s->isNegative() : $s->isPositive();
            });

        return $rows->isEmpty()
            ? ['ok', 'Aucun solde de tiers anormal.']
            : ['alerte', $rows->count().' tiers au solde inhabituel (avances, doublons ou erreurs d’imputation).', $rows->map(fn ($r) => [
                'libelle' => ($r->type === 'client' ? 'Client créditeur : ' : 'Fournisseur débiteur : ').$r->nom,
                'montant' => Montant::texte(Montant::de((string) $r->solde)),
            ])->values()->all(), '/comptabilite/lettrage'];
    }

    /** @return array{0: string, 1: string, 2?: list<array<string, mixed>>, 3?: ?string} */
    private function lettrageEnRetard(Exercice $x): array
    {
        $rows = $this->lignes($x)->join('plan_comptable as c', 'c.id', '=', 'l.compte_id')->where('c.lettrable', true)->whereNull('l.lettrage_id')
            ->whereDate('e.date', '<', now()->subDays(90)->toDateString())
            ->groupBy('c.numero', 'c.libelle')->selectRaw('c.numero, c.libelle, COUNT(*) AS n, SUM(l.debit) - SUM(l.credit) AS solde')->orderBy('c.numero')->get();

        return $rows->isEmpty()
            ? ['ok', 'Aucune ligne ancienne à lettrer.']
            : ['alerte', $rows->sum('n').' ligne(s) de plus de 90 jours non lettrée(s).', $rows->map(fn ($r) => [
                'libelle' => "{$r->numero} — {$r->libelle}", 'valeur' => $r->n.' ligne(s)', 'montant' => Montant::texte(Montant::de((string) $r->solde)),
            ])->all(), '/comptabilite/lettrage'];
    }

    /* ---------------------------------------------------------------- Banque, déclarations, paie, immobilisations, documents */

    /** @return array{0: string, 1: string, 2?: list<array<string, mixed>>, 3?: ?string} */
    private function relevesNonRapproches(Exercice $x): array
    {
        $rows = DB::table('lignes_releve as l')->join('releves as r', 'r.id', '=', 'l.releve_id')->join('comptes_bancaires as b', 'b.id', '=', 'l.compte_bancaire_id')
            ->where('r.entreprise_id', $x->entreprise_id)->where('l.statut', 'a_traiter')
            ->whereBetween('l.date', [$x->date_debut->toDateString(), $x->date_fin->toDateString()])
            ->groupBy('b.id', 'b.libelle')->selectRaw('b.libelle, COUNT(*) AS n, MIN(l.date) AS premiere')->get();

        return $rows->isEmpty()
            ? ['ok', 'Toutes les lignes de relevés sont rapprochées.']
            : ['alerte', $rows->sum('n').' ligne(s) de relevés à rapprocher.', $rows->map(fn ($r) => [
                'libelle' => (string) $r->libelle, 'valeur' => $r->n.' ligne(s) depuis le '.Carbon::parse($r->premiere)->format('d/m/Y'),
            ])->all(), '/comptabilite/rapprochement'];
    }

    /** @return array{0: string, 1: string, 2?: list<array<string, mixed>>, 3?: ?string} */
    private function tvaDm(Exercice $x): array
    {
        $cloturees = DB::table('declarations_mensuelles')->where('entreprise_id', $x->entreprise_id)->where('statut', 'cloturee')
            ->whereRaw('(annee * 100 + mois) BETWEEN ? AND ?', [(int) $x->date_debut->format('Ym'), (int) $x->date_fin->format('Ym')])
            ->orderBy('version')->get(['id', 'annee', 'mois', 'ecriture_id']);
        if ($cloturees->isEmpty()) {
            return ['ok', 'Aucune déclaration mensuelle clôturée à rapprocher.'];
        }
        // Dernière version clôturée de chaque mois
        $dms = $cloturees->groupBy(fn ($d) => $d->annee * 100 + $d->mois)->map->last();
        $integrations = DB::table('declarations_mensuelles')->where('entreprise_id', $x->entreprise_id)->whereNotNull('ecriture_id')->pluck('ecriture_id');

        $ecarts = [];
        foreach ($dms as $dm) {
            $declare = Montant::de((string) (DB::table('lignes_declaration_mensuelle')->where('declaration_id', $dm->id)->where('code', 'TVA_COL')->value('montant') ?? '0'));
            $debut = Carbon::create($dm->annee, $dm->mois, 1);
            $compta = $this->lignes($x)->join('plan_comptable as c', 'c.id', '=', 'l.compte_id')->where('c.numero', 'like', '43667%')
                ->where('e.statut', 'validee')->whereNotIn('e.id', $integrations)->where('e.source', '!=', 'a_nouveaux')
                ->whereBetween('e.date', [$debut->toDateString(), $debut->copy()->endOfMonth()->toDateString()])
                ->selectRaw('COALESCE(SUM(l.credit), 0) - COALESCE(SUM(l.debit), 0) AS m')->value('m');
            $ecart = Montant::de((string) $compta)->minus($declare);
            if (! $ecart->isZero()) {
                $ecarts[] = ['libelle' => sprintf('%02d/%04d', $dm->mois, $dm->annee), 'valeur' => 'Comptabilité '.Montant::texte(Montant::de((string) $compta)).' — DM '.Montant::texte($declare), 'montant' => Montant::texte($ecart)];
            }
        }

        return $ecarts === []
            ? ['ok', 'La TVA collectée des '.$dms->count().' DM clôturée(s) concorde avec la comptabilité.']
            : ['alerte', count($ecarts).' mois dont la TVA collectée diffère de la DM clôturée (écritures modifiées après clôture ?).', $ecarts, '/dm/suivi'];
    }

    /** @return array{0: string, 1: string, 2?: list<array<string, mixed>>, 3?: ?string} */
    private function paieNonIntegree(Exercice $x): array
    {
        $rows = DB::table('bulletins_paie as b')->where('b.entreprise_id', $x->entreprise_id)->where('b.statut', 'valide')
            ->whereRaw('(b.annee * 100 + b.mois) BETWEEN ? AND ?', [(int) $x->date_debut->format('Ym'), (int) $x->date_fin->format('Ym')])
            ->whereNotExists(fn ($q) => $q->from('integrations_paie as i')->whereColumn('i.entreprise_id', 'b.entreprise_id')
                ->whereColumn('i.annee', 'b.annee')->whereColumn('i.mois', 'b.mois')->whereNotNull('i.ecriture_id'))
            ->groupBy('b.annee', 'b.mois')->selectRaw('b.annee, b.mois, COUNT(*) AS n')->orderBy('b.annee')->orderBy('b.mois')->get();

        return $rows->isEmpty()
            ? ['ok', 'Toute la paie validée est intégrée.']
            : ['alerte', $rows->count().' mois de paie validée sans écriture d’intégration.', $rows->map(fn ($r) => [
                'libelle' => sprintf('%02d/%04d', $r->mois, $r->annee), 'valeur' => $r->n.' bulletin(s)',
            ])->all(), '/paie/modele-integration'];
    }

    /** @return array{0: string, 1: string, 2?: list<array<string, mixed>>, 3?: ?string} */
    private function dotationsManquantes(Exercice $x): array
    {
        $rows = DB::table('immobilisations as i')->where('i.entreprise_id', $x->entreprise_id)->whereNull('i.deleted_at')
            ->whereDate('i.date_mise_en_service', '<=', $x->date_fin->toDateString())
            ->where(fn ($q) => $q->whereNull('i.date_cession')->orWhereDate('i.date_cession', '>=', $x->date_debut->toDateString()))
            ->whereNotExists(fn ($q) => $q->from('dotations as d')->whereColumn('d.immobilisation_id', 'i.id')->where('d.exercice_id', $x->id))
            ->get(['i.code', 'i.libelle', 'i.date_mise_en_service', 'i.duree_annees'])
            // Les biens entièrement amortis avant l'exercice n'ont plus de dotation
            ->filter(fn ($i) => Carbon::parse($i->date_mise_en_service)->addYears((int) $i->duree_annees)->gt($x->date_debut));

        return $rows->isEmpty()
            ? ['ok', 'Toutes les immobilisations amortissables ont une dotation sur l’exercice.']
            : ['alerte', $rows->count().' immobilisation(s) sans dotation sur l’exercice.', $rows->map(fn ($i) => [
                'libelle' => "{$i->code} — {$i->libelle}", 'valeur' => 'En service depuis le '.Carbon::parse($i->date_mise_en_service)->format('d/m/Y'),
            ])->values()->all(), '/immobilisations/dotations'];
    }

    /** @return array{0: string, 1: string, 2?: list<array<string, mixed>>, 3?: ?string} */
    private function documentsEnAttente(Exercice $x): array
    {
        $rows = DB::table('documents')->where('entreprise_id', $x->entreprise_id)->whereIn('statut', ['envoye', 'en_traitement', 'a_comptabiliser'])
            ->where('envoye_le', '<', now()->subDays(30))->orderBy('envoye_le')->get(['numero', 'nom_fichier', 'envoye_le']);

        return $rows->isEmpty()
            ? ['ok', 'Aucun document en attente depuis plus de 30 jours.']
            : ['alerte', $rows->count().' document(s) reçu(s) il y a plus de 30 jours et non comptabilisé(s).', $rows->map(fn ($d) => [
                'libelle' => "{$d->numero} — {$d->nom_fichier}", 'valeur' => 'Reçu le '.Carbon::parse($d->envoye_le)->format('d/m/Y'),
            ])->all(), '/comptabilite/traitement-document'];
    }

    /* ---------------------------------------------------------------- Outils */

    private function lignes(Exercice $x): Builder
    {
        return DB::table('lignes_ecriture as l')->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')->where('e.exercice_id', $x->id);
    }

    /**
     * Solde (D − C) par compte, sur l'exercice (à-nouveaux compris).
     *
     * @param  callable(Builder): mixed  $filtre
     * @return Collection<int, \stdClass>
     */
    private function soldes(Exercice $x, callable $filtre)
    {
        $q = $this->lignes($x)->join('plan_comptable as c', 'c.id', '=', 'l.compte_id');
        $filtre($q);

        return $q->groupBy('c.numero', 'c.libelle')->selectRaw('c.numero, c.libelle, SUM(l.debit) - SUM(l.credit) AS solde')->orderBy('c.numero')->get();
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @return list<array<string, mixed>>
     */
    private function detailsComptes($rows): array
    {
        return $rows->map(function ($r) {
            $s = Montant::de((string) $r->solde);

            return ['libelle' => "{$r->numero} — {$r->libelle}", 'montant' => Montant::texte($s->abs()).($s->isNegative() ? ' C' : ' D')];
        })->values()->all();
    }
}
