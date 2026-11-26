<?php

namespace App\Domains\Core\Http\Controllers;

use App\Domains\Core\Actions\ConnecterUtilisateur;
use App\Domains\Core\Http\Requests\LoginRequest;
use App\Domains\Core\Http\Resources\UserResource;
use App\Domains\Core\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController
{
    public function login(LoginRequest $request, ConnecterUtilisateur $action): UserResource
    {
        $user = $action->executer(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->boolean('remember'),
            (string) $request->ip(),
        );

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return new UserResource($user->load('cabinet'));
    }

    public function me(Request $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        return new UserResource($user->load('cabinet'));
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Déconnecté.']);
    }
}
