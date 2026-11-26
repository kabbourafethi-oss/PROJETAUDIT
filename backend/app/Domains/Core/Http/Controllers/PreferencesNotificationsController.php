<?php

namespace App\Domains\Core\Http\Controllers;

use App\Domains\Core\Http\Middleware\CloisonnementClient;
use App\Domains\Core\Models\User;
use App\Domains\Core\Notifications\PreferencesNotifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Configuration → Notifications : événements et canaux (application, e-mail) choisis par l'utilisateur.
 * Un compte client ne voit que les événements qui le concernent.
 */
class PreferencesNotificationsController
{
    public function show(Request $request): JsonResponse
    {
        $user = $this->utilisateur($request);
        $client = CloisonnementClient::estClientSeulement($user);
        $choix = PreferencesNotifications::de($user);

        return response()->json(['data' => [
            'email' => $user->email,
            'evenements' => collect(PreferencesNotifications::EVENEMENTS)->filter(fn ($e) => ! $client || $e['clients'])
                ->map(fn ($e, $code) => ['code' => $code, 'libelle' => $e['libelle'], 'description' => $e['description'], 'defaut' => ['app' => $e['app'], 'email' => $e['email']]] + $choix[$code])
                ->values(),
        ]]);
    }

    public function update(Request $request): JsonResponse
    {
        $d = $request->validate([
            'preferences' => ['required', 'array'],
            'preferences.*.app' => ['required', 'boolean'],
            'preferences.*.email' => ['required', 'boolean'],
        ]);
        PreferencesNotifications::enregistrer($this->utilisateur($request), $d['preferences']);

        return $this->show($request);
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
