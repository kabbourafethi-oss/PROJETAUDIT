<?php

namespace App\Domains\Documents\Actions;

use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Documents\Enums\StatutDocument;
use App\Domains\Documents\Models\Document;

/**
 * Tient le statut d'un document à jour avec les écritures qui le citent :
 * au moins une écriture → « comptabilisé » ; plus aucune → retour à « à comptabiliser ».
 * Un document rejeté n'est pas modifié.
 */
final class SynchroniserStatutDocument
{
    /** Écoute les écritures : enregistrement (lien créé ou déplacé) et suppression. */
    public static function enregistrer(): void
    {
        Ecriture::saved(function (Ecriture $e) {
            if ($e->wasChanged('document_id') || $e->wasRecentlyCreated) {
                self::pour($e->getOriginal('document_id'));
                self::pour($e->document_id);
            }
        });
        Ecriture::deleted(fn (Ecriture $e) => self::pour($e->document_id));
    }

    public static function pour(mixed $documentId): void
    {
        if ($documentId === null) {
            return;
        }
        $document = Document::withoutGlobalScopes()->find((int) $documentId);
        if ($document === null || $document->statut === StatutDocument::Rejete) {
            return;
        }
        $lie = Ecriture::withoutGlobalScopes()->where('document_id', $document->id)->exists();
        if ($lie && $document->statut !== StatutDocument::Comptabilise) {
            $document->update(['statut' => StatutDocument::Comptabilise]);
        } elseif (! $lie && $document->statut === StatutDocument::Comptabilise) {
            $document->update(['statut' => StatutDocument::AComptabiliser]);
        }
    }

    /**
     * Statut d'écriture d'un document (Kompta) : non généré, à valider (au moins une écriture au
     * brouillard), généré (toutes validées).
     *
     * @param  iterable<Ecriture>  $ecritures
     */
    public static function statutEcriture(iterable $ecritures): string
    {
        $statuts = collect($ecritures)->map(fn (Ecriture $e) => $e->statut->value);
        if ($statuts->isEmpty()) {
            return 'non_genere';
        }

        return $statuts->contains('brouillard') ? 'a_valider' : 'genere';
    }
}
