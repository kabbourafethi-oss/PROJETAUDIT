<?php

namespace App\Domains\Tax\Http\Controllers;

use App\Domains\Core\Models\User;
use App\Domains\Core\Support\ComptableContext;
use App\Domains\Tax\Actions\GererDeclarationMensuelle;
use App\Domains\Tax\Models\AffectationDm;
use App\Domains\Tax\Models\DeclarationMensuelle;
use App\Domains\Tax\Models\LigneDeclarationMensuelle;
use App\Domains\Tax\Models\ParametresDm;
use App\Domains\Tax\Models\RubriqueDm;
use App\Domains\Tax\Services\CalculDm;
use App\Domains\Tax\Services\LignesDm;
use App\Support\Export\Exporteur;
use App\Support\Export\Tableau;
use App\Support\Montant;
use Barryvdh\DomPDF\Facade\Pdf;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Déclaration mensuelle : vue de l'année (Calcul DM), détail d'un mois, cycle de vie, saisie,
 * dépôt, Suivi DM (lignes et affectations), récapitulatif annuel, modèle d'intégration.
 */
class DeclarationMensuelleController
{
    private const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    public function __construct(
        private readonly ComptableContext $contexte,
        private readonly GererDeclarationMensuelle $gestion,
    ) {}

    /** Les 12 mois de l'année avec la dernière version de leur DM. */
    public function annee(Request $request): JsonResponse
    {
        $annee = $this->annee_($request);
        $toutes = DeclarationMensuelle::duDossier($this->entreprise())->where('annee', $annee)->orderBy('version')->get()->groupBy('mois');

        return response()->json(['data' => collect(range(1, 12))->map(function (int $m) use ($toutes) {
            $d = $toutes->get($m)?->last();

            return ['mois' => $m, 'versions' => $toutes->get($m)?->count() ?? 0, 'declaration' => $d ? $this->resume($d) : null];
        })]);
    }

    public function show(int $id): JsonResponse
    {
        $d = $this->trouver($id)->load('lignes');

        return response()->json(['data' => $this->resume($d) + [
            'lignes' => $d->lignes,
            'versions' => DeclarationMensuelle::duDossier($this->entreprise())->where('annee', $d->annee)->where('mois', $d->mois)
                ->orderBy('version')->get(['id', 'version', 'type', 'statut', 'total_a_payer']),
            'types_montant' => RubriqueDm::duDossier($this->entreprise())->pluck('type_montant', 'code'),
        ]]);
    }

    public function calculer(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        ['annee' => $a, 'mois' => $m] = $this->periode($request);

        return $this->show($this->gestion->calculer($this->contexte->entreprise(), $a, $m)->id);
    }

    public function action(Request $request, int $id, string $action): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $d = $this->trouver($id);
        $resultat = match ($action) {
            'recalculer' => $this->gestion->calculer($this->contexte->entreprise(), $d->annee, $d->mois),
            'cloturer' => $this->gestion->cloturer($d),
            'rouvrir' => $this->gestion->rouvrir($d),
            'rectifier' => $this->gestion->rectifier($d),
            default => throw ValidationException::withMessages(['action' => 'Action inconnue.']),
        };

        return $this->show($resultat->id);
    }

    public function ignorer(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        ['annee' => $a, 'mois' => $m] = $this->periode($request);

        return $this->show($this->gestion->ignorer($this->contexte->entreprise(), $a, $m)->id);
    }

    public function integrer(Request $request, int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        /** @var User $user */
        $user = $request->user();
        $ecriture = $this->gestion->integrer($this->trouver($id), $user->id);

        return response()->json(['data' => ['ecriture_id' => $ecriture->id, 'numero_piece' => $ecriture->numero_piece]], 201);
    }

    /** Saisie de l'assiette / du montant d'une ligne (rubriques « fixe »), sur une DM au brouillon. */
    public function saisir(Request $request, int $id, int $ligneId, CalculDm $calcul): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $d = $this->trouver($id);
        if ($d->estFigee()) {
            throw ValidationException::withMessages(['ligne' => 'La DM est figée.']);
        }
        $ligne = LigneDeclarationMensuelle::where('declaration_id', $d->id)->findOrFail($ligneId);
        $type = RubriqueDm::find($ligne->rubrique_dm_id)?->type_montant;
        $v = $request->validate(['assiette' => ['nullable', 'regex:/^\d+([.,]\d{1,3})?$/'], 'montant' => ['nullable', 'regex:/^\d+([.,]\d{1,3})?$/']]);
        if ($type !== 'fixe' && isset($v['montant'])) {
            throw ValidationException::withMessages(['montant' => 'Le montant de cette rubrique est calculé : seule l’assiette d’une rubrique « fixe » se saisit.']);
        }
        $calcul->saisir($ligne, isset($v['assiette']) ? str_replace(',', '.', $v['assiette']) : null, isset($v['montant']) ? str_replace(',', '.', $v['montant']) : null);
        $calcul->recalculer($d);

        return $this->show($d->id);
    }

    /** Enregistre le dépôt (date et référence de l'accusé). */
    public function deposer(Request $request, int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $d = $this->trouver($id);
        if ($d->statut !== 'cloturee') {
            throw ValidationException::withMessages(['deposee_le' => 'Seule une DM clôturée peut être déposée.']);
        }
        $d->update($request->validate(['deposee_le' => ['required', 'date'], 'reference_depot' => ['nullable', 'string', 'max:50']]));

        return $this->show($d->id);
    }

    /** Suivi DM : lignes d'écriture du mois sur les comptes DM, avec leur rubrique. */
    public function suivi(Request $request, CalculDm $calcul, LignesDm $lignesDm): JsonResponse
    {
        ['annee' => $a, 'mois' => $m] = $this->periode($request);
        $rubriques = $calcul->rubriques($this->entreprise(), $a, $m);
        $lignes = $lignesDm->pour($this->entreprise(), $a, $m, $rubriques);

        return response()->json(['data' => [
            'lignes' => $lignes->values(),
            'rubriques' => $rubriques->where('type_montant', 'compte')->map(fn (RubriqueDm $r) => $r->only('id', 'code', 'libelle', 'comptes'))->values(),
        ]]);
    }

    /** Affecte une ligne d'écriture à une rubrique (null : exclure ; « auto » : revenir à l'affectation automatique). */
    public function affecter(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $v = $request->validate([
            'ligne_ecriture_id' => ['required', 'integer'],
            'rubrique_dm_id' => ['nullable', Rule::when($request->input('rubrique_dm_id') !== 'auto', ['integer', Rule::exists('rubriques_dm', 'id')->where('entreprise_id', $this->entreprise())])],
        ]);
        $ligne = DB::table('lignes_ecriture as l')->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->where('e.entreprise_id', $this->entreprise())->where('l.id', $v['ligne_ecriture_id'])->first(['l.id', 'e.date']);
        if ($ligne === null) {
            throw ValidationException::withMessages(['ligne_ecriture_id' => 'Ligne introuvable dans ce dossier.']);
        }
        $date = Carbon::parse($ligne->date);
        if ($this->gestion->derniere($this->entreprise(), $date->year, $date->month)?->estFigee()) {
            throw ValidationException::withMessages(['ligne_ecriture_id' => 'La DM de ce mois est figée.']);
        }

        if (($v['rubrique_dm_id'] ?? null) === 'auto') {
            AffectationDm::where('ligne_ecriture_id', $ligne->id)->delete();
        } else {
            AffectationDm::updateOrCreate(['ligne_ecriture_id' => $ligne->id], ['entreprise_id' => $this->entreprise(), 'rubrique_dm_id' => $v['rubrique_dm_id'] ?? null]);
        }

        return response()->json(['data' => ['ok' => true]]);
    }

    /** Récapitulatif annuel : montant par rubrique et par mois (dernières versions clôturées). */
    public function recapitulatif(Request $request, Exporteur $exporteur): Response
    {
        $annee = $this->annee_($request);
        $declarations = DeclarationMensuelle::duDossier($this->entreprise())->where('annee', $annee)->where('statut', 'cloturee')
            ->with('lignes')->orderBy('version')->get()->groupBy('mois')->map->last();

        $rubriques = [];
        foreach ($declarations as $mois => $d) {
            foreach ($d->lignes as $l) {
                $rubriques[$l->code] ??= ['code' => $l->code, 'libelle' => $l->libelle, 'ordre' => $l->ordre, 'total' => BigDecimal::zero()];
                $rubriques[$l->code]['m'.$mois] = Montant::texte(Montant::de($l->montant));
                $rubriques[$l->code]['total'] = $rubriques[$l->code]['total']->plus(Montant::de($l->montant));
            }
        }
        $lignes = collect($rubriques)->sortBy('ordre')->map(fn ($r) => ['total' => Montant::texte($r['total'])] + $r)->values()->all();
        $totalPaye = $declarations->reduce(fn (BigDecimal $a, $d) => $a->plus(Montant::de($d->total_a_payer)), BigDecimal::zero());

        if (! in_array($request->input('format'), ['xlsx', 'pdf'], true)) {
            return response()->json(['data' => ['lignes' => $lignes, 'total_paye' => Montant::texte($totalPaye), 'mois_clotures' => $declarations->keys()->values()]]);
        }

        $colonnes = [['cle' => 'code', 'libelle' => 'Code'], ['cle' => 'libelle', 'libelle' => 'Rubrique']];
        foreach (range(1, 12) as $m) {
            $colonnes[] = ['cle' => 'm'.$m, 'libelle' => ucfirst(mb_substr(self::MOIS[$m - 1], 0, 4)), 'type' => 'montant'];
        }
        $colonnes[] = ['cle' => 'total', 'libelle' => 'Total', 'type' => 'montant'];

        return $exporteur->telecharger(new Tableau('Récapitulatif des déclarations mensuelles', $this->contexte->entreprise()->raison_sociale." — {$annee}", $colonnes, $lignes, null, true), (string) $request->input('format'));
    }

    /** DM d'un mois en PDF. */
    public function pdf(int $id): Response
    {
        $d = $this->trouver($id)->load('lignes');
        $entreprise = $this->contexte->entreprise();

        return Pdf::loadView('exports.declaration-mensuelle', ['d' => $d, 'entreprise' => $entreprise, 'mois' => self::MOIS])
            ->setPaper('a4')->download(sprintf('DM-%04d-%02d%s.pdf', $d->annee, $d->mois, $d->version ? '-R'.$d->version : ''));
    }

    public function parametres(): JsonResponse
    {
        return response()->json(['data' => $this->params()]);
    }

    public function majParametres(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $p = $this->params();
        $p->update($request->validate([
            'journal_code' => ['required', 'string', Rule::exists('journaux', 'code')->where('entreprise_id', $this->entreprise())],
            'compte_paiement' => ['required', 'string', Rule::exists('plan_comptable', 'numero')->where('entreprise_id', $this->entreprise())],
            'compte_credit_tva' => ['required', 'string', Rule::exists('plan_comptable', 'numero')->where('entreprise_id', $this->entreprise())],
            'jour_echeance' => ['required', 'integer', 'min:1', 'max:31'],
        ]));

        return response()->json(['data' => $p->refresh()]);
    }

    /** @return array<string, mixed> */
    private function resume(DeclarationMensuelle $d): array
    {
        return $d->only('id', 'annee', 'mois', 'type', 'version', 'statut', 'total_retenues', 'tva_due', 'credit_tva_anterieur', 'credit_tva_reporte',
            'total_taxes', 'total_a_payer', 'lignes_brouillard', 'lignes_non_affectees', 'ecriture_id', 'reference_depot') + [
                'deposee_le' => $d->deposee_le?->toDateString(),
                'cloturee_le' => $d->cloturee_le?->toIso8601String(),
            ];
    }

    private function params(): ParametresDm
    {
        $e = $this->contexte->entreprise();

        return ParametresDm::withoutGlobalScopes()->firstOrCreate(['entreprise_id' => $e->id], ['cabinet_id' => $e->cabinet_id]);
    }

    /** @return array{annee: int, mois: int} */
    private function periode(Request $request): array
    {
        $p = $request->validate(['annee' => ['required', 'integer', 'min:2000', 'max:2100'], 'mois' => ['required', 'integer', 'min:1', 'max:12']]);

        return ['annee' => (int) $p['annee'], 'mois' => (int) $p['mois']];
    }

    private function annee_(Request $request): int
    {
        return (int) $request->validate(['annee' => ['required', 'integer', 'min:2000', 'max:2100']])['annee'];
    }

    private function trouver(int $id): DeclarationMensuelle
    {
        return DeclarationMensuelle::duDossier($this->entreprise())->findOrFail($id);
    }

    private function entreprise(): int
    {
        return $this->contexte->entreprise()->id;
    }
}
