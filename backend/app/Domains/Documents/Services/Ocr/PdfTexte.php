<?php

namespace App\Domains\Documents\Services\Ocr;

use Symfony\Component\Process\Process;

/**
 * Texte des PDF numériques (couche texte) avec pdftotext (poppler-utils).
 * Un PDF scanné n'a pas de couche texte : il est laissé au moteur suivant.
 */
final class PdfTexte implements MoteurOcr
{
    public function __construct(private readonly ?string $binaire) {}

    public function nom(): string
    {
        return 'pdftotext';
    }

    public function accepte(string $mime): bool
    {
        return $mime === 'application/pdf' && $this->binaire !== null && $this->binaire !== '';
    }

    public function lire(string $cheminAbsolu): ?string
    {
        $process = new Process([(string) $this->binaire, '-layout', '-enc', 'UTF-8', $cheminAbsolu, '-']);
        $process->setTimeout(60);
        $process->run();
        if (! $process->isSuccessful()) {
            return null;
        }
        $texte = trim($process->getOutput());

        return mb_strlen(preg_replace('/\s+/', '', $texte) ?? '') >= 20 ? $texte : null;
    }
}
