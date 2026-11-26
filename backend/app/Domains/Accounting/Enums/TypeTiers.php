<?php

namespace App\Domains\Accounting\Enums;

enum TypeTiers: string
{
    case Client = 'client';
    case Fournisseur = 'fournisseur';
    case Autre = 'autre';

    /** Type de compte collectif attendu pour ce type de tiers (null = libre). */
    public function typeCompteAttendu(): ?TypeCompte
    {
        return match ($this) {
            self::Client => TypeCompte::Client,
            self::Fournisseur => TypeCompte::Fournisseur,
            self::Autre => null,
        };
    }
}
