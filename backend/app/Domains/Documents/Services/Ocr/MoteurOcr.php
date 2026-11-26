<?php

namespace App\Domains\Documents\Services\Ocr;

/**
 * Moteur de lecture du texte d'un fichier. Les moteurs livrés sont locaux : aucun document
 * ne quitte le serveur. Un moteur externe pourra être ajouté en implémentant cette interface.
 */
interface MoteurOcr
{
    public function nom(): string;

    /** Le moteur sait-il lire ce type de fichier (et est-il installé) ? */
    public function accepte(string $mime): bool;

    /** Texte du fichier, ou null s'il n'en contient pas (PDF scanné sans couche texte…). */
    public function lire(string $cheminAbsolu): ?string;
}
