<?php

namespace App\Domains\Core\Http\Controllers;

use App\Domains\Core\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Notifications de l'utilisateur connecté (cloche de la barre supérieure) : les 30 dernières,
 * le nombre de non lues, marquage comme lue.
 */
class NotificationController
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->utilisateur($request);

        return response()->json(['data' => [
            'non_lues' => $user->unreadNotifications()->count(),
            'notifications' => $user->notifications()->latest()->limit(30)->get()->map(fn (DatabaseNotification $n) => [
                'id' => $n->id, 'lue' => $n->read_at !== null, 'date' => $n->created_at?->toIso8601String(),
            ] + (array) $n->data)->values(),
        ]]);
    }

    public function lire(Request $request, string $id): JsonResponse
    {
        $this->utilisateur($request)->notifications()->whereKey($id)->firstOrFail()->markAsRead();

        return $this->index($request);
    }

    public function toutLire(Request $request): JsonResponse
    {
        $this->utilisateur($request)->unreadNotifications()->update(['read_at' => now()]);

        return $this->index($request);
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
