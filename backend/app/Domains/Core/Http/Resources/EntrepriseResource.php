<?php

namespace App\Domains\Core\Http\Resources;

use App\Domains\Core\Models\Entreprise;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Entreprise
 */
class EntrepriseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'raison_sociale' => $this->raison_sociale,
            'nom_commercial' => $this->nom_commercial,
            'matricule_fiscal' => $this->matricule_fiscal,
            'rne' => $this->rne,
            'forme_juridique_id' => $this->forme_juridique_id,
            'activite_id' => $this->activite_id,
            'devise_id' => $this->devise_id,
            'regime_fiscal' => $this->regime_fiscal->value,
            'assujetti_tva' => $this->assujetti_tva,
            'adresse' => $this->adresse,
            'ville' => $this->ville,
            'date_creation' => $this->date_creation?->toDateString(),
            'capital' => $this->capital,
            'responsable_id' => $this->responsable_id,
            'statut' => $this->statut->value,
            'couleur' => $this->couleur,
            'forme_juridique' => $this->whenLoaded('formeJuridique', fn () => $this->formeJuridique?->only('id', 'code', 'libelle')),
            'activite' => $this->whenLoaded('activite', fn () => $this->activite?->only('id', 'code', 'libelle')),
            'collaborateurs' => $this->whenLoaded('collaborateurs', fn () => $this->collaborateurs->map->only('id', 'name')->values()),
            'exercices' => ExerciceResource::collection($this->whenLoaded('exercices')),
        ];
    }
}
