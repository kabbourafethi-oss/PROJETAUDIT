<?php

namespace App\Domains\Core\Http\Controllers;

use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Enums\StatutUtilisateur;
use App\Domains\Core\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Profile → Gestion profile : utilisateurs du cabinet, rôle, statut et dossiers affectés.
 *
 * Réservé aux administrateurs et experts-comptables (gate « gerer-cabinet »).
 * Seul un administrateur peut attribuer le rôle d'administrateur ; personne ne peut
 * se suspendre, se supprimer ni retirer son propre rôle.
 */
class UtilisateurController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('gerer-cabinet');

        $users = User::query()
            ->where('cabinet_id', $this->moi($request)->cabinet_id)
            ->with(['roles:id,name', 'entreprisesAffectees:id,code,raison_sociale'])
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $users->map(fn (User $u) => $this->transformer($u))->values(),
            'meta' => ['roles' => array_map(fn (RoleCabinet $r) => ['value' => $r->value, 'libelle' => $r->libelle()], RoleCabinet::cases())],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('gerer-cabinet');
        $moi = $this->moi($request);

        $donnees = $request->validate($this->regles($moi, null) + [
            'password' => ['required', 'string', Password::min(8)->letters()->numbers()],
        ]);
        $this->verifierRole($moi, $donnees['role']);

        $user = DB::transaction(function () use ($donnees, $moi) {
            $user = User::create([
                'cabinet_id' => $moi->cabinet_id,
                'name' => $donnees['name'],
                'email' => $donnees['email'],
                'password' => $donnees['password'],
                'statut' => $donnees['statut'] ?? StatutUtilisateur::Actif->value,
            ]);
            $user->assignRole($donnees['role']);
            $user->entreprisesAffectees()->sync($donnees['entreprises'] ?? []);

            return $user;
        });

        return response()->json(['data' => $this->transformer($user->load(['roles:id,name', 'entreprisesAffectees:id,code,raison_sociale']))], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        Gate::authorize('gerer-cabinet');
        $moi = $this->moi($request);
        $user = $this->trouver($moi, $id);

        $donnees = $request->validate($this->regles($moi, $user) + [
            'password' => ['nullable', 'string', Password::min(8)->letters()->numbers()],
        ]);
        $this->verifierRole($moi, $donnees['role'], $user);

        if ($user->id === $moi->id) {
            if (($donnees['statut'] ?? StatutUtilisateur::Actif->value) !== StatutUtilisateur::Actif->value) {
                throw ValidationException::withMessages(['statut' => 'Vous ne pouvez pas suspendre votre propre compte.']);
            }
            if (! $user->hasRole($donnees['role'])) {
                throw ValidationException::withMessages(['role' => 'Vous ne pouvez pas modifier votre propre rôle.']);
            }
        }

        DB::transaction(function () use ($user, $donnees) {
            $user->fill(['name' => $donnees['name'], 'email' => $donnees['email'], 'statut' => $donnees['statut'] ?? $user->statut->value]);
            if (! empty($donnees['password'])) {
                $user->password = $donnees['password'];
            }
            $user->save();
            $user->syncRoles([$donnees['role']]);
            $user->entreprisesAffectees()->sync($donnees['entreprises'] ?? []);
        });

        return response()->json(['data' => $this->transformer($user->refresh()->load(['roles:id,name', 'entreprisesAffectees:id,code,raison_sociale']))]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        Gate::authorize('gerer-cabinet');
        $moi = $this->moi($request);
        $user = $this->trouver($moi, $id);

        if ($user->id === $moi->id) {
            throw ValidationException::withMessages(['utilisateur' => 'Vous ne pouvez pas supprimer votre propre compte.']);
        }
        if ($user->hasRole(RoleCabinet::AdminCabinet->value) && ! $moi->hasRole(RoleCabinet::AdminCabinet->value)) {
            throw ValidationException::withMessages(['utilisateur' => 'Seul un administrateur peut supprimer un administrateur.']);
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function regles(User $moi, ?User $existant): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($existant?->id)],
            'role' => ['required', new Enum(RoleCabinet::class)],
            'statut' => ['nullable', new Enum(StatutUtilisateur::class)],
            'entreprises' => ['nullable', 'array'],
            'entreprises.*' => ['integer', Rule::exists('entreprises', 'id')->where('cabinet_id', $moi->cabinet_id)],
        ];
    }

    /** Seul un administrateur attribue (ou retire) le rôle d'administrateur. */
    private function verifierRole(User $moi, string $role, ?User $cible = null): void
    {
        $touche = $role === RoleCabinet::AdminCabinet->value || $cible?->hasRole(RoleCabinet::AdminCabinet->value);
        if ($touche && ! $moi->hasRole(RoleCabinet::AdminCabinet->value)) {
            throw ValidationException::withMessages(['role' => "Seul un administrateur peut gérer le rôle d'administrateur."]);
        }
    }

    private function trouver(User $moi, int $id): User
    {
        return User::query()->where('cabinet_id', $moi->cabinet_id)->findOrFail($id);
    }

    private function moi(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    /** @return array<string, mixed> */
    private function transformer(User $u): array
    {
        $role = $u->getRoleNames()->first();

        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'statut' => $u->statut->value,
            'role' => $role,
            'role_libelle' => $role ? RoleCabinet::tryFrom($role)?->libelle() : null,
            'voit_tous_les_dossiers' => $role !== null && (RoleCabinet::tryFrom($role)?->voitTousLesDossiers() ?? false),
            'entreprises' => $u->entreprisesAffectees->map(fn ($e) => $e->only('id', 'code', 'raison_sociale'))->values(),
            'dernier_login_at' => $u->getAttribute('dernier_login_at')?->toIso8601String(),
        ];
    }
}
