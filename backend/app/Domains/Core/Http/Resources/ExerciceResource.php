<?php

namespace App\Domains\Core\Http\Resources;

use App\Domains\Core\Models\Exercice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Exercice
 */
class ExerciceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'entreprise_id' => $this->entreprise_id,
            'code' => $this->code,
            'date_debut' => $this->date_debut->toDateString(),
            'date_fin' => $this->date_fin->toDateString(),
            'statut' => $this->statut->value,
        ];
    }
}
