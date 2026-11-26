<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Enums\SensCompte;
use App\Domains\Accounting\Enums\TypeCompte;
use App\Domains\Core\Support\Formats;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Règles communes au plan comptable d'un dossier et au modèle de plan du cabinet.
 */
trait ReglesCompte
{
    /** @return array<string, mixed> */
    protected function reglesCompte(Unique $uniqueNumero): array
    {
        return [
            'numero' => ['required', 'string', 'regex:'.Formats::NUMERO_COMPTE, $uniqueNumero],
            'libelle' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(TypeCompte::class)],
            'lettrable' => ['boolean'],
            'collectif' => ['boolean'],
            'sens' => ['nullable', Rule::enum(SensCompte::class)],
        ];
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    protected function completerCompte(array $donnees): array
    {
        $donnees['classe'] = (int) substr((string) $donnees['numero'], 0, 1);
        $type = TypeCompte::from((string) $donnees['type']);

        // Un compte collectif de tiers est toujours lettrable.
        if (($donnees['collectif'] ?? false) || $type->estTiers()) {
            $donnees['lettrable'] = $donnees['lettrable'] ?? true;
        }

        return $donnees;
    }
}
