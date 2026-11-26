<?php

namespace App\Domains\Control\Http\Controllers;

use App\Domains\Control\Models\JournalErreur;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Suivi des erreurs (Kompta) : erreurs et alertes des traitements automatiques des dossiers
 * accessibles à l'utilisateur ; marquage comme traitée ; effacement de l'historique traité.
 */
class JournalErreurController
{
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'entreprise_id' => ['nullable', 'integer'],
            'origine' => ['nullable', Rule::in(array_keys(JournalErreur::ORIGINES))],
            'type_message' => ['nullable', Rule::in(['erreur', 'alerte', 'info'])],
            'statut' => ['nullable', Rule::in(['nouveau', 'traite'])],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = $this->requete($request)
            ->when($f['entreprise_id'] ?? null, fn (Builder $q, $id) => $q->where('entreprise_id', $id))
            ->when($f['origine'] ?? null, fn (Builder $q, $v) => $q->where('origine', $v))
            ->when($f['type_message'] ?? null, fn (Builder $q, $v) => $q->where('type_message', $v))
            ->when($f['statut'] ?? null, fn (Builder $q, $v) => $q->where('statut', $v))
            ->when($f['search'] ?? null, fn (Builder $q, $v) => $q->where('message', 'like', "%{$v}%"))
            ->with('entreprise:id,code,raison_sociale')->orderByDesc('id')->paginate(50);

        return response()->json([
            'data' => collect($page->items())->map(fn (JournalErreur $e) => [
                'id' => $e->id, 'message' => $e->message, 'origine' => $e->origine, 'origine_libelle' => JournalErreur::ORIGINES[$e->origine] ?? $e->origine,
                'type_message' => $e->type_message, 'statut' => $e->statut, 'date' => $e->created_at?->toIso8601String(),
                'dossier' => $e->entreprise?->only('id', 'code', 'raison_sociale'), 'lien' => $e->contexte['lien'] ?? null,
            ]),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'non_traitees' => $this->requete($request)->where('statut', 'nouveau')->count()],
            'origines' => JournalErreur::ORIGINES,
        ]);
    }

    /** Marque des erreurs comme traitées (ou les rouvre). */
    public function traiter(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $d = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer'], 'statut' => ['required', Rule::in(['nouveau', 'traite'])]]);
        $n = $this->requete($request)->whereIn('id', $d['ids'])->update($d['statut'] === 'traite'
            ? ['statut' => 'traite', 'traite_par' => $request->user()?->getKey(), 'traite_le' => now()]
            : ['statut' => 'nouveau', 'traite_par' => null, 'traite_le' => null]);

        return response()->json(['data' => ['modifiees' => $n]]);
    }

    /** « Effacer l'historique » : supprime les erreurs déjà traitées. */
    public function effacer(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $n = $this->requete($request)->where('statut', 'traite')->delete();

        return response()->json(['data' => ['supprimees' => $n]]);
    }

    /** @return Builder<JournalErreur> */
    private function requete(Request $request): Builder
    {
        /** @var User $user */
        $user = $request->user();
        $dossiers = Entreprise::query()->accessiblesPar($user)->pluck('id');

        // Erreurs des dossiers accessibles ; celles sans dossier (niveau cabinet) pour les gestionnaires du cabinet
        return JournalErreur::query()->where(fn (Builder $q) => $q->whereIn('entreprise_id', $dossiers)
            ->when($user->voitTousLesDossiers(), fn (Builder $x) => $x->orWhereNull('entreprise_id')));
    }
}
