<?php

namespace App\Domains\Core\Actions;

use App\Domains\Core\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Authentifie un utilisateur (session SPA Sanctum) avec limitation des tentatives.
 */
final class ConnecterUtilisateur
{
    public const MAX_TENTATIVES = 5;

    /**
     * @throws ValidationException
     */
    public function executer(string $email, string $password, bool $seSouvenir, string $ip): User
    {
        $cle = 'login:'.mb_strtolower($email).'|'.$ip;

        if (RateLimiter::tooManyAttempts($cle, self::MAX_TENTATIVES)) {
            $secondes = RateLimiter::availableIn($cle);

            throw ValidationException::withMessages([
                'email' => "Trop de tentatives. Réessayez dans {$secondes} secondes.",
            ])->status(429);
        }

        if (! Auth::guard('web')->attempt(['email' => $email, 'password' => $password], $seSouvenir)) {
            RateLimiter::hit($cle, 60);

            throw ValidationException::withMessages([
                'email' => 'Identifiants incorrects.',
            ]);
        }

        /** @var User $user */
        $user = Auth::guard('web')->user();

        if (! $user->estActif()) {
            Auth::guard('web')->logout();

            throw ValidationException::withMessages([
                'email' => 'Ce compte est suspendu. Contactez l’administrateur du cabinet.',
            ]);
        }

        RateLimiter::clear($cle);
        $user->forceFill(['dernier_login_at' => now()])->save();

        activity('auth')->causedBy($user)->log('connexion');

        return $user;
    }
}
