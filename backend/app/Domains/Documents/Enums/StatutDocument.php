<?php

namespace App\Domains\Documents\Enums;

/** Statuts d'un document comptable (liste de Kompta). */
enum StatutDocument: string
{
    case Brouillon = 'brouillon';
    case Envoye = 'envoye';
    case EnTraitement = 'en_traitement';
    case AComptabiliser = 'a_comptabiliser';
    case Decoupe = 'decoupe';
    case Comptabilise = 'comptabilise';
    case Traite = 'traite';
    case PartiellementTraite = 'partiellement_traite';
    case NonTraite = 'non_traite';
    case Rejete = 'rejete';

    public function libelle(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Envoye => 'Envoyé',
            self::EnTraitement => 'En traitement',
            self::AComptabiliser => 'À comptabiliser',
            self::Decoupe => 'Découpé',
            self::Comptabilise => 'Comptabilisé',
            self::Traite => 'Traité',
            self::PartiellementTraite => 'Partiellement traité',
            self::NonTraite => 'Non traité',
            self::Rejete => 'Rejeté',
        };
    }

    /**
     * Statuts qu'un utilisateur peut choisir à la main (les autres découlent des traitements).
     *
     * @return list<self>
     */
    public static function manuels(): array
    {
        return [self::EnTraitement, self::AComptabiliser, self::Traite, self::PartiellementTraite, self::NonTraite, self::Rejete, self::Envoye];
    }
}
