<?php

namespace App\Domains\Assets\Http\Controllers;

use App\Domains\Assets\Actions\CederImmobilisation;
use App\Domains\Assets\Models\FamilleImmobilisation;
use App\Domains\Assets\Models\Immobilisation;
use App\Domains\Assets\Services\ComptabilisationDotations;
use App\Domains\Assets\Services\ParametresImmobilisations;
use App\Domains\Assets\Services\PlanAmortissement;
use App\Domains\Assets\Services\TableauImmobilisations;
use App\Domains\Core\Models\User;
use App\Domains\Core\Support\ComptableContext;
use App\Support\Export\Exporteur;
use App\Support\Export\Tableau;
use App\Support\Montant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fiches d'immobilisation du dossier : CRUD, plan d'amortissement, cession,
 * comptabilisation des dotations et tableau des immobilisations.
 */
class ImmobilisationController
{
    public function __construct(
        private readonly ComptableContext $contexte,
        private readonly PlanAmortissement $plan,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['search' => ['nullable', 'string', 'max:100'], 'famille_id' => ['nullable', 'integer'], 'statut' => ['nullable', 'in:en_service,cedee']]);
        $exercice = $this->contexte->exerciceOuNull();

        $immos = Immobilisation::duDossier($this->contexte->entreprise()->id)->with('famille:id,code,libelle')
            ->when($request->filled('search'), fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('code', 'like', '%'.$request->string('search').'%')->orWhere('libelle', 'like', '%'.$request->string('search').'%')))
            ->when($request->filled('famille_id'), fn (Builder $q) => $q->where('famille_id', $request->integer('famille_id')))
            ->when($request->input('statut') === 'en_service', fn (Builder $q) => $q->whereNull('date_cession'))
            ->when($request->input('statut') === 'cedee', fn (Builder $q) => $q->whereNotNull('date_cession'))
            ->orderBy('code')->get();

        $fin = $exercice?->date_fin->copy() ?? Carbon::today();

        return response()->json(['data' => $immos->map(function (Immobilisation $i) use ($fin) {
            $cumul = $this->plan->cumulAu($i, $i->date_cession && $i->date_cession->lt($fin) ? $i->date_cession : $fin);

            return $i->toArray() + [
                'cumul_amortissements' => (string) $cumul,
                'vnc' => (string) Montant::de($i->valeur_origine)->minus($cumul),
            ];
        })]);
    }

    public function show(int $id): JsonResponse
    {
        $immo = $this->trouver($id)->load('famille.compteImmobilisation:id,numero,libelle', 'famille.compteAmortissement:id,numero,libelle');

        return response()->json(['data' => $immo->toArray() + ['plan' => $this->plan->calculer($immo)]]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $immo = Immobilisation::create($this->donnees($request, null) + ['entreprise_id' => $this->contexte->entreprise()->id]);

        return response()->json(['data' => $immo->load('famille')], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $immo = $this->trouver($id);
        if ($immo->dotations()->exists() || $immo->estCedee()) {
            // Les dotations déjà passées figent la base de calcul : seules les informations descriptives restent modifiables
            $immo->update($request->validate(['libelle' => ['required', 'string', 'max:255'], 'fournisseur' => ['nullable', 'string', 'max:255'], 'reference_facture' => ['nullable', 'string', 'max:50']]));
        } else {
            $immo->update($this->donnees($request, $immo));
        }

        return response()->json(['data' => $immo->refresh()->load('famille')]);
    }

    public function destroy(int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $immo = $this->trouver($id);
        if ($immo->dotations()->exists() || $immo->estCedee()) {
            throw ValidationException::withMessages(['immobilisation' => 'Des dotations ou une cession sont comptabilisées : supprimez-les avant la fiche.']);
        }
        $immo->delete();

        return response()->json(null, 204);
    }

    public function ceder(Request $request, int $id, CederImmobilisation $action): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $p = $request->validate([
            'date_cession' => ['required', 'date'],
            'prix_cession' => ['required', 'string', 'max:20'],
            'compte_contrepartie_id' => ['nullable', 'integer', Rule::exists('plan_comptable', 'id')->where('entreprise_id', $this->contexte->entreprise()->id)],
        ]);
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $action->executer($this->trouver($id), Carbon::parse($p['date_cession']), $p['prix_cession'], $p['compte_contrepartie_id'] ?? null, $user->id)]);
    }

    public function annulerCession(int $id, CederImmobilisation $action): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $action->annuler($this->trouver($id));

        return response()->json(null, 204);
    }

    /** Aperçu des dotations à comptabiliser jusqu'à une date de l'exercice en cours. */
    public function apercuDotations(Request $request, ComptabilisationDotations $service): JsonResponse
    {
        $exercice = $this->contexte->exercice();
        $date = Carbon::parse($request->validate(['jusqu_au' => ['nullable', 'date']])['jusqu_au'] ?? $exercice->date_fin->toDateString());

        return response()->json(['data' => array_map(fn ($l) => [
            'id' => $l['immobilisation']->id,
            'code' => $l['immobilisation']->code,
            'libelle' => $l['immobilisation']->libelle,
            'famille' => $l['immobilisation']->famille->libelle,
        ] + collect($l)->except('immobilisation')->all(), $service->calculer($exercice, $date))]);
    }

    public function comptabiliserDotations(Request $request, ComptabilisationDotations $service): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $exercice = $this->contexte->exercice();
        $date = Carbon::parse($request->validate(['jusqu_au' => ['required', 'date']])['jusqu_au']);
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $service->generer($exercice, $date, $user->id)]);
    }

    /** Tableau des immobilisations et des amortissements (?format=xlsx|pdf). */
    public function tableau(Request $request, TableauImmobilisations $tableau, Exporteur $exporteur): Response
    {
        $request->validate(['format' => ['nullable', 'in:json,xlsx,pdf']]);
        $exercice = $this->contexte->exercice();
        $donnees = $tableau->calculer($exercice);

        if ($request->input('format', 'json') === 'json') {
            return response()->json(['data' => $donnees + ['exercice' => $exercice->code]]);
        }

        $lignes = [];
        foreach ($donnees['familles'] as $f) {
            $lignes[] = ['_style' => 'titre', 'code' => $f['code'], 'libelle' => $f['libelle']];
            foreach ($f['lignes'] as $l) {
                $lignes[] = $l + ['mise_en_service' => Carbon::parse($l['date_mise_en_service'])->format('d/m/Y'), 'mode' => ($l['methode'] === 'degressif' ? 'Dégressif ' : 'Linéaire ').$l['duree_annees'].' ans'];
            }
            $lignes[] = ['_style' => 'total', 'libelle' => "Total {$f['libelle']}"] + $f['totaux'];
        }
        $m = fn (string $cle, string $libelle) => ['cle' => $cle, 'libelle' => $libelle, 'type' => 'montant'];

        return $exporteur->telecharger(new Tableau(
            'Tableau des immobilisations et des amortissements',
            $this->contexte->entreprise()->raison_sociale." — exercice {$exercice->code}",
            [
                ['cle' => 'code', 'libelle' => 'Code'], ['cle' => 'libelle', 'libelle' => 'Désignation'],
                ['cle' => 'mise_en_service', 'libelle' => 'Mise en service'], ['cle' => 'mode', 'libelle' => 'Mode'],
                $m('valeur_origine', "Valeur d'origine"), $m('anterieurs', 'Amort. antérieurs'), $m('dotation', "Dotation de l'exercice"),
                $m('cumul', 'Amort. cumulés'), $m('vnc', 'VNC'), $m('sorties', 'Sorties'),
            ],
            $lignes,
            ['libelle' => 'TOTAL GÉNÉRAL'] + $donnees['totaux'],
            true,
        ), (string) $request->input('format'));
    }

    /** @return array<string, mixed> */
    private function donnees(Request $request, ?Immobilisation $existante): array
    {
        $entreprise = $this->contexte->entreprise()->id;
        $d = $request->validate([
            'famille_id' => ['required', 'integer', Rule::exists('familles_immobilisation', 'id')->where('entreprise_id', $entreprise)],
            'code' => ['required', 'string', 'max:30', Rule::unique('immobilisations', 'code')->where('entreprise_id', $entreprise)->ignore($existante?->id)],
            'libelle' => ['required', 'string', 'max:255'],
            'date_acquisition' => ['required', 'date'],
            'date_mise_en_service' => ['required', 'date', 'after_or_equal:date_acquisition'],
            'valeur_origine' => ['required', 'decimal:0,3', 'gt:0'],
            'methode' => ['nullable', 'in:lineaire,degressif'],
            'duree_annees' => ['nullable', 'integer', 'between:1,50'],
            'fournisseur' => ['nullable', 'string', 'max:255'],
            'reference_facture' => ['nullable', 'string', 'max:50'],
        ]);

        // Méthode et durée par défaut : celles de la famille
        $famille = FamilleImmobilisation::findOrFail($d['famille_id']);
        $d['methode'] ??= $famille->methode;
        $d['duree_annees'] ??= $famille->duree_annees;

        if ($d['methode'] === 'degressif' && ParametresImmobilisations::coefficient($famille->cabinet()->firstOrFail(), (int) $d['duree_annees']) === null) {
            throw ValidationException::withMessages(['methode' => "L'amortissement dégressif n'est pas prévu pour une durée de {$d['duree_annees']} an(s)."]);
        }

        return $d;
    }

    private function trouver(int $id): Immobilisation
    {
        return Immobilisation::duDossier($this->contexte->entreprise()->id)->findOrFail($id);
    }
}
