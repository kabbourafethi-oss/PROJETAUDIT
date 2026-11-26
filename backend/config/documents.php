<?php

/*
 * Documents comptables (phase 10) : stockage et lecture OCR locale.
 * Aucun document n'est envoyé à un service externe.
 */
return [
    // Disque privé (storage/app/private) : les fichiers ne sont servis que par l'API, après contrôle d'accès.
    'disque' => env('DOCUMENTS_DISQUE', 'local'),

    'taille_max_ko' => (int) env('DOCUMENTS_TAILLE_MAX_KO', 20480),

    'types_acceptes' => ['pdf', 'jpg', 'jpeg', 'png', 'tif', 'tiff'],

    'ocr' => [
        // Chemin de pdftotext (poppler-utils) : texte des PDF numériques. Vide = désactivé.
        'pdftotext' => env('DOCUMENTS_PDFTOTEXT', 'pdftotext'),
        // Chemin de Tesseract : texte des images scannées. Vide = désactivé.
        'tesseract' => env('DOCUMENTS_TESSERACT'),
        'langues' => env('DOCUMENTS_TESSERACT_LANGUES', 'fra'),
    ],
];
