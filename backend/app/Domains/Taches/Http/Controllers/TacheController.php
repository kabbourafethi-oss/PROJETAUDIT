<?php

namespace App\Domains\Taches\Http\Controllers;

use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\Exercice;
use App\Domains\Core\Models\User;
use App\Domains\Taches\Actions\CreerTachesControle;
use App\Domains\Taches\Models\Tache;
use App\Domains\Taches\Notifications\NotificationTache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tâches du cabinet : liste (mes tâches, toutes, créées par moi), résumé du tableau de bord,
 * création, suivi (statut, assignation), commentaires, création depuis le contrôle général.
 * Un utilisateur voit les tâches sans dossier et celles des dossiers qui lui sont accessibles.
 */
class TacheController
{
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'vue' => ['nullable', Rule::in(['mes', 'toutes', 'creees'])],
            'statut' => ['nullable', Rule::in(['a_faire', 'terminees', 'toutes'])],
            'entreprise_id' => ['nullable', 'integer'],
            'priorite' => ['nullable', Rule::in(array_keys(Tache::PRIORITES))],
            'en_retard' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $user = $this->utilisateur($request);

        $taches = $this->requete($user)
            ->when(($f['vue'] ?? 'mes') === 'mes', fn (Builder $q) => $q->where('assignee_id', $user->id))
            ->when(($f['vue'] ?? null) === 'creees', fn (Builder $q) => $q->where('cree_par', $user->id))
            ->when(($f['statut'] ?? 'a_faire') === 'a_faire', fn (Builder $q) => $q->whereIn('statut', Tache::OUVERTS))
            ->when(($f['statut'] ?? null) === 'terminees', fn (Builder $q) => $q->whereIn('statut', ['terminee', 'annulee']))
            ->when($f['entreprise_id'] ?? null, fn (Builder $q, $id) => $q->where('entreprise_id', $id))
            ->when($f['priorite'] ?? null, fn (Builder $q, $p) => $q->where('priorite', $p))
            ->when($request->boolean('en_retard'), fn (Builder $q) => $q->whereDate('echeance', '<', now()->toDateString()))
            ->when($f['search'] ?? null, fn (Builder $q, $s) => $q->where(fn (Builder $w) => $w->where('titre', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%")))
            ->with(['entreprise:id,code,raison_sociale', 'assignee:id,name', 'auteur:id,name'])->withCount('commentaires')
            ->orderByRaw("CASE priorite WHEN 'urgente' THEN 0 WHEN 'haute' THEN 1 WHEN 'normale' THEN 2 ELSE 3 END")
            ->orderByRaw('echeance IS NULL')->orderBy('echeance')->orderByDesc('id')->limit(500)->get();

        return response()->json(['data' => $taches->map(fn (Tache $t) => $this->resume($t)), 'references' => [
            'priorites' => Tache::PRIORITES, 'statuts' => Tache::STATUTS,
            'utilisateurs' => $this->assignables($user)->map(fn (User $u) => $u->only('id', 'name'))->values(),
        ]]);
    }

    /** Widget « Mes tâches » : compteurs (comme Kompta) et prochaines échéances. */
    public function resumeTableau(Request $request): JsonResponse
    {
        $user = $this->utilisateur($request);
        $base = fn () => $this->requete($user)->where('assignee_id', $user->id)->whereIn('statut', Tache::OUVERTS);
        $aujourdhui = now()->toDateString();

        return response()->json(['data' => [
            'ouvertes' => $base()->count(),
            'en_retard' => $base()->whereDate('echeance', '<', $aujourdhui)->count(),
            'aujourdhui' => $base()->whereDate('echeance', $aujourdhui)->count(),
            'cette_semaine' => $base()->whereBetween('echeance', [$aujourdhui, now()->endOfWeek()->toDateString()])->count(),
            'prochaines' => $base()->with(['entreprise:id,code,raison_sociale', 'assignee:id,name', 'auteur:id,name'])->orderByRaw('echeance IS NULL')->orderBy('echeance')->limit(6)->get()
                ->map(fn (Tache $t) => $this->resume($t))->values(),
        ]]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $t = $this->trouver($request, $id)->load(['entreprise:id,code,raison_sociale', 'assignee:id,name', 'auteur:id,name', 'commentaires.auteur:id,name']);

        return response()->json(['data' => $this->resume($t) + [
            'commentaires' => $t->commentaires->map(fn ($c) => ['id' => $c->id, 'texte' => $c->texte, 'auteur' => $c->auteur?->name, 'date' => $c->created_at?->toIso8601String()]),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->utilisateur($request);
        $d = $this->valider($request, $user, null);
        $t = Tache::withoutGlobalScopes()->create($d + ['cabinet_id' => $user->cabinet_id, 'cree_par' => $user->id, 'assignee_id' => $d['assignee_id'] ?? $user->id]);
        $this->prevenirAssignation($t, $user, null);

        return $this->show($request, $t->id)->setStatusCode(201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $this->utilisateur($request);
        $t = $this->trouver($request, $id);
        $avant = $t->assignee_id;
        $d = $this->valider($request, $user, $t);
        if (isset($d['statut'])) {
            $d['terminee_le'] = in_array($d['statut'], ['terminee', 'annulee'], true) ? ($t->terminee_le ?? now()) : null;
        }
        $t->update($d);
        $this->prevenirAssignation($t, $user, $avant);

        return $this->show($request, $t->id);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $this->utilisateur($request);
        $t = $this->trouver($request, $id);
        if ($t->cree_par !== $user->id && ! Gate::allows('gerer-cabinet')) {
            abort(403, 'Seul l’auteur de la tâche ou un gestionnaire du cabinet peut la supprimer.');
        }
        $t->delete();

        return response()->json(null, 204);
    }

    public function commenter(Request $request, int $id): JsonResponse
    {
        $user = $this->utilisateur($request);
        $t = $this->trouver($request, $id);
        $texte = $request->validate(['texte' => ['required', 'string', 'max:5000']])['texte'];
        $t->commentaires()->create(['user_id' => $user->id, 'texte' => $texte]);
        $t->touch();
        if ($t->assignee_id !== null && $t->assignee_id !== $user->id) {
            $t->assignee?->notify(NotificationTache::commentaire($t, $user->name, $texte));
        }

        return $this->show($request, $t->id);
    }

    /** Crée les tâches des anomalies du dernier contrôle général de l'exercice du contexte. */
    public function depuisControle(Request $request, CreerTachesControle $action): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $request->validate(['entreprise_id' => ['required', 'integer'], 'exercice_id' => ['required', 'integer']]);
        $user = $this->utilisateur($request);
        $entreprise = Entreprise::query()->accessiblesPar($user)->findOrFail($request->integer('entreprise_id'));
        $exercice = Exercice::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->findOrFail($request->integer('exercice_id'));
        $execution = DB::table('controles_executions')->where('entreprise_id', $entreprise->id)->where('exercice_id', $exercice->id)->orderByDesc('id')->first();
        if ($execution === null) {
            throw ValidationException::withMessages(['controle' => 'Lancez d’abord le contrôle général de l’exercice.']);
        }

        return response()->json(['data' => $action->executer($entreprise, $exercice, json_decode((string) $execution->resultats, true), $user)]);
    }

    /* ---------------------------------------------------------------- */

    /** @return array<string, mixed> */
    private function valider(Request $request, User $user, ?Tache $t): array
    {
        $r = $t === null ? 'required' : 'sometimes';
        $d = $request->validate([
            'titre' => [$r, 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'entreprise_id' => ['sometimes', 'nullable', 'integer'],
            'assignee_id' => ['sometimes', 'nullable', 'integer'],
            'echeance' => ['sometimes', 'nullable', 'date'],
            'priorite' => ['sometimes', Rule::in(array_keys(Tache::PRIORITES))],
            'statut' => ['sometimes', Rule::in(array_keys(Tache::STATUTS))],
            'lien' => ['sometimes', 'nullable', 'string', 'max:255', 'regex:/^\//'],
        ]);
        if (array_key_exists('entreprise_id', $d) && $d['entreprise_id'] !== null && ! Entreprise::query()->accessiblesPar($user)->whereKey($d['entreprise_id'])->exists()) {
            throw ValidationException::withMessages(['entreprise_id' => 'Ce dossier ne vous est pas accessible.']);
        }
        if (isset($d['assignee_id'])) {
            $entrepriseId = array_key_exists('entreprise_id', $d) ? $d['entreprise_id'] : $t?->entreprise_id;
            $assignable = $this->assignables($user)->firstWhere('id', $d['assignee_id']);
            if ($assignable === null || ($entrepriseId !== null && ! Entreprise::withoutGlobalScopes()->findOrFail($entrepriseId)->estAccessiblePar($assignable))) {
                throw ValidationException::withMessages(['assignee_id' => 'Cet utilisateur ne peut pas recevoir la tâche (pas d’accès au dossier).']);
            }
        }

        return $d;
    }

    /** Prévient le nouvel assigné (sauf s'il s'assigne lui-même). */
    private function prevenirAssignation(Tache $t, User $auteur, ?int $avant): void
    {
        if ($t->assignee_id !== null && $t->assignee_id !== $avant && $t->assignee_id !== $auteur->id) {
            $t->load('assignee', 'entreprise')->assignee?->notify(NotificationTache::assignee($t, $auteur->name));
        }
    }

    /**
     * Utilisateurs actifs du cabinet à qui l'on peut assigner une tâche (pas les comptes clients).
     *
     * @return Collection<int, User>
     */
    private function assignables(User $user)
    {
        return User::query()->where('cabinet_id', $user->cabinet_id)->where('statut', 'actif')
            ->whereHas('roles', fn (Builder $q) => $q->where('name', '!=', RoleCabinet::Client->value))->orderBy('name')->get(['id', 'name', 'cabinet_id']);
    }

    /** @return Builder<Tache> */
    private function requete(User $user): Builder
    {
        $dossiers = Entreprise::query()->accessiblesPar($user)->pluck('id');

        return Tache::query()->where(fn (Builder $q) => $q->whereNull('entreprise_id')->orWhereIn('entreprise_id', $dossiers));
    }

    private function trouver(Request $request, int $id): Tache
    {
        return $this->requete($this->utilisateur($request))->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function resume(Tache $t): array
    {
        $aujourdhui = now()->startOfDay();

        return [
            'id' => $t->id, 'titre' => $t->titre, 'description' => $t->description, 'priorite' => $t->priorite, 'statut' => $t->statut,
            'echeance' => $t->echeance?->toDateString(), 'en_retard' => $t->estOuverte() && $t->echeance !== null && $t->echeance->lt($aujourdhui),
            'origine' => $t->origine, 'lien' => $t->lien, 'dossier' => $t->entreprise?->only('id', 'code', 'raison_sociale'),
            'assignee' => $t->assignee?->only('id', 'name'), 'auteur' => $t->auteur?->only('id', 'name'),
            'commentaires_count' => $t->commentaires_count ?? null, 'terminee_le' => $t->terminee_le?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
        ];
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
