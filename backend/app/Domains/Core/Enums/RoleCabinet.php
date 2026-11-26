<?php

namespace App\Domains\Core\Enums;

/**
 * Rôles standards de la plateforme (spatie/laravel-permission).
 */
enum RoleCabinet: string
{
    case AdminCabinet = 'admin_cabinet';
    case ExpertComptable = 'expert_comptable';
    case Collaborateur = 'collaborateur';
    case AssistantPaie = 'assistant_paie';
    case Client = 'client';
    case LectureSeule = 'lecture_seule';

    public function libelle(): string
    {
        return match ($this) {
            self::AdminCabinet => 'Administrateur cabinet',
            self::ExpertComptable => 'Expert-comptable',
            self::Collaborateur => 'Collaborateur',
            self::AssistantPaie => 'Assistant paie',
            self::Client => 'Client',
            self::LectureSeule => 'Lecture seule',
        };
    }

    /** Rôles qui voient tous les dossiers du cabinet, sans affectation. */
    public function voitTousLesDossiers(): bool
    {
        return in_array($this, [self::AdminCabinet, self::ExpertComptable], true);
    }
}
