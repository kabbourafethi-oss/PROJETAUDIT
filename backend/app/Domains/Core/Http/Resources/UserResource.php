<?php

namespace App\Domains\Core\Http\Resources;

use App\Domains\Core\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'statut' => $this->statut->value,
            'cabinet' => [
                'id' => $this->cabinet->id,
                'nom' => $this->cabinet->nom,
            ],
            'roles' => $this->getRoleNames()->values(),
            'permissions' => $this->getAllPermissions()->pluck('name')->values(),
            'voit_tous_les_dossiers' => $this->voitTousLesDossiers(),
        ];
    }
}
