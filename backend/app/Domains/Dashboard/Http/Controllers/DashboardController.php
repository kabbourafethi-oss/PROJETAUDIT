<?php

namespace App\Domains\Dashboard\Http\Controllers;

use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\User;
use App\Domains\Core\Support\ComptableContext;
use App\Domains\Dashboard\Services\CacheDashboard;
use App\Domains\Dashboard\Services\Indicateurs;
use App\Domains\Dashboard\Services\ParametresCabinet;
use App\Domains\Documents\Models\Document;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Tableau de bord : indicateurs agrégés sur « tous les dossiers » accessibles ou sur le dossier en cours.
 * Les résultats sont mis en cache 5 minutes et invalidés par les événements métier.
 */
class DashboardController
{
    /** Statuts d'un document reçu mais pas encore comptabilisé (ni rejeté). */
    private const A_TRAITER = ['envoye', 'en_traitement', 'a_comptabiliser'];

    public function __construct(
        private readonly ComptableContext $contexte,
        private readonly Indicateurs $indicateurs,
    ) {}

    public function kpis(Request $request): JsonResponse
    {
        [$user, $dossiers, $cle] = $this->perimetre($request);

        $donnees = CacheDashboard::memoriser($user->cabinet_id, "kpis:{$cle}", function () use ($dossiers) {
            $lettrage = $this->indicateurs->lettrage($dossiers);

            return [
                'lignes_a_lettrer' => ['total' => $lettrage['total'], 'dossiers' => $lettrage['dossiers_concernes']],
            ];
        });

        // Pièces à traiter (documents reçus non encore comptabilisés) : hors cache, elles changent à chaque envoi
        $pieces = Document::withoutGlobalScopes()->whereIn('entreprise_id', $dossiers)->whereIn('statut', self::A_TRAITER)
            ->selectRaw('COUNT(*) AS total, COUNT(DISTINCT entreprise_id) AS dossiers')->first();
        $donnees['pieces_a_traiter'] = ['disponible' => true, 'total' => (int) ($pieces->total ?? 0), 'dossiers' => (int) ($pieces->dossiers ?? 0)];

        $exercice = $this->contexte->exerciceOuNull();
        $donnees['resultat'] = $exercice
            ? ['exercice' => $exercice->code, 'montant' => CacheDashboard::memoriser($user->cabinet_id, "resultat:{$exercice->id}", fn () => $this->indicateurs->resultat($exercice))]
            : null;

        return response()->json(['data' => $donnees]);
    }

    /**
     * « Documents envoyés par client » (comme Kompta) : par dossier, pièces envoyées par les comptes
     * clients sur la période (exercice en cours ou mois), dont celles encore à traiter.
     */
    public function documentsClients(Request $request): JsonResponse
    {
        $request->validate(['periode' => ['nullable', 'in:exercice,mois']]);
        [$user, $dossiers] = $this->perimetre($request);
        $clients = User::role(RoleCabinet::Client->value)->where('cabinet_id', $user->cabinet_id)->pluck('id');

        $q = Document::withoutGlobalScopes()->whereIn('entreprise_id', $dossiers)->whereIn('envoye_par', $clients);
        if ($request->input('periode') === 'mois') {
            $q->where('annee', now()->year)->where('mois', now()->month);
        } else {
            $q->where('envoye_le', '>=', now()->startOfYear());
        }
        $lignes = $q->selectRaw('entreprise_id, COUNT(*) AS envoyes, SUM(CASE WHEN statut IN (?, ?, ?) THEN 1 ELSE 0 END) AS a_traiter, MAX(envoye_le) AS dernier', self::A_TRAITER)
            ->groupBy('entreprise_id')->toBase()->get();
        $dossiersEnvoi = Entreprise::withoutGlobalScopes()->whereIn('id', $lignes->pluck('entreprise_id'))->get(['id', 'code', 'raison_sociale'])->keyBy('id');

        return response()->json(['data' => $lignes->map(fn ($l) => [
            'entreprise_id' => (int) $l->entreprise_id, 'entreprise' => $dossiersEnvoi->get($l->entreprise_id)->raison_sociale ?? '',
            'code' => $dossiersEnvoi->get($l->entreprise_id)->code ?? '',
            'envoyes' => (int) $l->envoyes, 'a_traiter' => (int) $l->a_traiter, 'dernier_envoi' => $l->dernier,
        ])->sortByDesc('a_traiter')->values()]);
    }

    public function releves(Request $request): JsonResponse
    {
        [$user, $dossiers, $cle] = $this->perimetre($request);

        return response()->json(['data' => CacheDashboard::memoriser($user->cabinet_id, "releves:{$cle}", fn () => $this->indicateurs->releves($dossiers, $user->cabinet))]);
    }

    public function lettrage(Request $request): JsonResponse
    {
        [$user, $dossiers, $cle] = $this->perimetre($request);

        return response()->json(['data' => CacheDashboard::memoriser($user->cabinet_id, "lettrage:{$cle}", fn () => $this->indicateurs->lettrage($dossiers))]);
    }

    public function caResultat(Request $request): JsonResponse
    {
        $exercice = $this->contexte->exerciceOuNull();
        if ($exercice === null) {
            return response()->json(['data' => null]);
        }
        $exercice->loadMissing('precedent');

        return response()->json(['data' => CacheDashboard::memoriser($this->utilisateur($request)->cabinet_id, "ca:{$exercice->id}", fn () => $this->indicateurs->caResultat($exercice))]);
    }

    public function echeancier(Request $request): JsonResponse
    {
        [$user, $dossiers] = $this->perimetre($request);

        return response()->json(['data' => [
            'dossiers' => count($dossiers),
            'echeances' => $this->indicateurs->echeancier($user->cabinet),
        ]]);
    }

    /** Disposition des widgets (position, taille, masqués), propre à chaque utilisateur. */
    public function disposition(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->utilisateur($request)->preferences['dashboard'] ?? null]);
    }

    public function enregistrerDisposition(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'disposition' => ['present', 'array', 'max:20'],
            'disposition.*.i' => ['required', 'string', 'max:30'],
            'disposition.*.x' => ['required', 'integer', 'between:0,12'],
            'disposition.*.y' => ['required', 'integer', 'between:0,200'],
            'disposition.*.w' => ['required', 'integer', 'between:1,12'],
            'disposition.*.h' => ['required', 'integer', 'between:1,30'],
            'masques' => ['present', 'array', 'max:20'],
            'masques.*' => ['string', 'max:30'],
        ]);

        $user = $this->utilisateur($request);
        $user->forceFill(['preferences' => array_merge($user->preferences ?? [], ['dashboard' => $donnees])])->save();

        return response()->json(['data' => $donnees]);
    }

    /** Paramètres du tableau de bord au niveau du cabinet (seuil d'alerte des relevés…). */
    public function parametres(Request $request): JsonResponse
    {
        $cabinet = $this->utilisateur($request)->cabinet;

        return response()->json(['data' => [
            'seuil_alerte_releve_jours' => ParametresCabinet::seuilReleve($cabinet),
            'echeances' => ParametresCabinet::echeances($cabinet),
        ]]);
    }

    public function enregistrerParametres(Request $request): JsonResponse
    {
        Gate::authorize('gerer-cabinet');
        $donnees = $request->validate([
            'seuil_alerte_releve_jours' => ['required', 'integer', 'between:1,365'],
            'echeances' => ['sometimes', 'array', 'max:30'],
            'echeances.*.code' => ['required', 'string', 'max:20'],
            'echeances.*.libelle' => ['required', 'string', 'max:255'],
            'echeances.*.jour' => ['required', 'integer', 'between:1,31'],
            'echeances.*.mois' => ['nullable', 'array'],
            'echeances.*.mois.*' => ['integer', 'between:1,12'],
        ]);

        $cabinet = $this->utilisateur($request)->cabinet;
        $cabinet->update(['parametres' => array_merge($cabinet->parametres ?? [], $donnees)]);
        CacheDashboard::invalider($cabinet->id);

        return $this->parametres($request);
    }

    /**
     * Dossiers du périmètre : tous les dossiers actifs accessibles (« all ») ou le dossier en cours (« current »).
     *
     * @return array{0: User, 1: list<int>, 2: string}
     */
    private function perimetre(Request $request): array
    {
        $request->validate(['scope' => ['nullable', 'in:all,current']]);
        $user = $this->utilisateur($request);

        if ($request->input('scope', 'all') === 'current') {
            $entreprise = $this->contexte->entrepriseOuNull()
                ?? throw ValidationException::withMessages(['scope' => 'Ouvrez un dossier pour afficher le tableau de bord du dossier en cours.']);

            return [$user, [$entreprise->id], "d{$entreprise->id}"];
        }

        $ids = Entreprise::query()->accessiblesPar($user)->where('statut', 'actif')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        // La clé dépend des dossiers visibles (un collaborateur ne partage pas le cache de l'admin)
        return [$user, $ids, 'all:'.md5(implode(',', $ids))];
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
