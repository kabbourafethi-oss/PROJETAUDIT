<?php

namespace App\Domains\Documents\Services\Ocr;

use Symfony\Component\Process\Process;

/**
 * Reconnaissance de caractères des images (JPEG, PNG, TIFF) avec Tesseract, s'il est installé.
 */
final class Tesseract implements MoteurOcr
{
    public function __construct(private readonly ?string $binaire, private readonly string $langues = 'fra') {}

    public function nom(): string
    {
        return 'tesseract';
    }

    public function accepte(string $mime): bool
    {
        return in_array($mime, ['image/jpeg', 'image/png', 'image/tiff'], true) && $this->binaire !== null && $this->binaire !== '';
    }

    public function lire(string $cheminAbsolu): ?string
    {
        $process = new Process([(string) $this->binaire, $cheminAbsolu, 'stdout', '-l', $this->langues]);
        $process->setTimeout(120);
        $process->run();

        return $process->isSuccessful() && trim($process->getOutput()) !== '' ? trim($process->getOutput()) : null;
    }
}
