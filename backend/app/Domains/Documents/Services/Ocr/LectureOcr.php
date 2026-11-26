<?php

namespace App\Domains\Documents\Services\Ocr;

/**
 * Choisit le moteur local adapté au fichier : pdftotext pour les PDF numériques,
 * Tesseract pour les images (s'il est installé).
 */
final class LectureOcr
{
    /** @var list<MoteurOcr> */
    private array $moteurs;

    /** @param list<MoteurOcr>|null $moteurs */
    public function __construct(?array $moteurs = null)
    {
        $this->moteurs = $moteurs ?? [
            new PdfTexte(config('documents.ocr.pdftotext')),
            new Tesseract(config('documents.ocr.tesseract'), (string) config('documents.ocr.langues', 'fra')),
        ];
    }

    /**
     * @return array{texte: ?string, moteur: ?string, message: ?string}
     */
    public function lire(string $cheminAbsolu, string $mime): array
    {
        $candidats = array_values(array_filter($this->moteurs, fn (MoteurOcr $m) => $m->accepte($mime)));
        if ($candidats === []) {
            return ['texte' => null, 'moteur' => null, 'message' => str_starts_with($mime, 'image/')
                ? 'Lecture des images indisponible : installez Tesseract et renseignez DOCUMENTS_TESSERACT.'
                : 'Aucun moteur de lecture pour ce type de fichier.'];
        }
        foreach ($candidats as $moteur) {
            $texte = $moteur->lire($cheminAbsolu);
            if ($texte !== null) {
                return ['texte' => $texte, 'moteur' => $moteur->nom(), 'message' => null];
            }
        }

        return ['texte' => null, 'moteur' => $candidats[0]->nom(), 'message' => $mime === 'application/pdf'
            ? 'PDF sans couche texte (document scanné) : la lecture demande Tesseract.'
            : 'Aucun texte lu dans le fichier.'];
    }
}
