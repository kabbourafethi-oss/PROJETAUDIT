<?php

namespace App\Domains\Core\Http\Middleware;

use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Portail client : un utilisateur dont le seul rôle est « client » n'accède qu'au portail
 * (envoi et suivi de ses pièces), à ses notifications et à son authentification. Toute autre
 * route de l'API (comptabilité, paie, déclarations, référentiels…) lui est refusée.
 */
class CloisonnementClient
{
    /** Routes ouvertes aux clients (noms de routes, « * » en fin = préfixe). */
    private const AUTORISEES = ['auth.*', 'portail.*', 'notifications.*'];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user('sanctum');
        if ($user !== null && self::estClientSeulement($user) && ! $this->autorisee((string) $request->route()?->getName())) {
            return response()->json(['message' => 'Accès réservé au cabinet : votre compte client donne accès au portail de dépôt des pièces.'], 403);
        }

        return $next($request);
    }

    public static function estClientSeulement(User $user): bool
    {
        $roles = $user->getRoleNames();

        return $roles->isNotEmpty() && $roles->every(fn ($r) => $r === RoleCabinet::Client->value);
    }

    private function autorisee(string $nom): bool
    {
        foreach (self::AUTORISEES as $motif) {
            if ($nom === $motif || (str_ends_with($motif, '*') && str_starts_with($nom, substr($motif, 0, -1)))) {
                return true;
            }
        }

        return false;
    }
}
