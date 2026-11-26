<?php

namespace App\Domains\Documents\Actions;

use App\Domains\Documents\Data\DocumentsParDefaut;
use App\Domains\Documents\Models\FamilleDocument;
use App\Domains\Documents\Models\TypeDocument;

/**
 * Installe le classeur par défaut d'un cabinet (idempotent : l'existant est conservé).
 */
final class InitialiserClasseur
{
    public static function pourCabinet(int $cabinetId): void
    {
        $c = ['cabinet_id' => $cabinetId];
        $familles = [];
        foreach (DocumentsParDefaut::familles() as $f) {
            $familles[$f['code']] = FamilleDocument::withoutGlobalScopes()->firstOrCreate($c + ['code' => $f['code']], $f)->id;
        }
        foreach (DocumentsParDefaut::types() as $t) {
            TypeDocument::withoutGlobalScopes()->firstOrCreate($c + ['code' => $t['code']], [
                'libelle' => $t['libelle'], 'nature' => $t['nature'], 'famille_document_id' => $familles[$t['famille']] ?? null,
            ]);
        }
    }
}
