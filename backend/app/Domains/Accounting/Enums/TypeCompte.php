<?php

namespace App\Domains\Accounting\Enums;

enum TypeCompte: string
{
    case General = 'general';
    case Client = 'client';
    case Fournisseur = 'fournisseur';
    case Personnel = 'personnel';
    case Banque = 'banque';
    case Caisse = 'caisse';
    case Tva = 'tva';

    /** Les comptes de tiers sont lettrables par défaut. */
    public function estTiers(): bool
    {
        return in_array($this, [self::Client, self::Fournisseur, self::Personnel], true);
    }
}
