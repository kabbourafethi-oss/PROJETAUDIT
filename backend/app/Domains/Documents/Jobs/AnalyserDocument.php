<?php

namespace App\Domains\Documents\Jobs;

use App\Domains\Accounting\Models\Tiers;
use App\Domains\Control\Models\JournalErreur;
use App\Domains\Documents\Models\Document;
use App\Domains\Documents\Services\AnalyseurPiece;
use App\Domains\Documents\Services\Ocr\LectureOcr;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Lecture OCR d'un document puis extraction des champs de la pièce (date, numéro, montants,
 * matricule fiscal rapproché d'un tiers du dossier). La date lue renseigne la date de pièce si
 * elle est vide.
 */
class AnalyserDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $documentId) {}

    public function handle(LectureOcr $lecture, AnalyseurPiece $analyseur): void
    {
        $document = Document::withoutGlobalScopes()->find($this->documentId);
        if ($document === null) {
            return;
        }
        $document->update(['statut_ocr' => 'en_cours', 'message_ocr' => null]);

        try {
            $chemin = Storage::disk((string) config('documents.disque'))->path($document->chemin);
            $resultat = $lecture->lire($chemin, $document->mime);
            if ($resultat['texte'] === null) {
                $document->update([
                    'statut_ocr' => $resultat['moteur'] === null ? 'non_analyse' : 'echec',
                    'moteur_ocr' => $resultat['moteur'], 'message_ocr' => $resultat['message'],
                ]);
                if ($resultat['moteur'] !== null) {
                    $this->signaler($document, (string) $resultat['message'], 'alerte');
                }

                return;
            }

            $donnees = $analyseur->analyser($resultat['texte']);
            $donnees['tiers_id'] = $this->tiers($document, $donnees['matricules']);

            $document->update([
                'statut_ocr' => 'termine', 'moteur_ocr' => $resultat['moteur'], 'texte_ocr' => $resultat['texte'],
                'donnees_ocr' => $donnees, 'message_ocr' => $donnees['coherent'] || $donnees['ttc'] === null ? null : 'Montants lus incohérents (HT + TVA + timbre ≠ TTC) : à vérifier.',
                'date_piece' => $document->date_piece ?? $donnees['date'],
            ]);
        } catch (Throwable $e) {
            $document->update(['statut_ocr' => 'echec', 'message_ocr' => mb_substr('Lecture impossible : '.$e->getMessage(), 0, 250)]);
            $this->signaler($document, 'Lecture impossible : '.$e->getMessage(), 'erreur');
        }
    }

    /** Trace l'échec dans le suivi des erreurs. */
    private function signaler(Document $document, string $message, string $type): void
    {
        JournalErreur::signaler($document->cabinet_id, $document->entreprise_id, 'ocr', "Document {$document->numero} ({$document->nom_fichier}) : {$message}", $type, [
            'document_id' => $document->id, 'lien' => '/comptabilite/traitement-document',
        ]);
    }

    /**
     * Tiers du dossier dont le matricule fiscal figure sur la pièce.
     *
     * @param  list<string>  $matricules
     */
    private function tiers(Document $document, array $matricules): ?int
    {
        if ($matricules === []) {
            return null;
        }
        $cles = array_map([AnalyseurPiece::class, 'normaliserMatricule'], $matricules);
        $tiers = Tiers::withoutGlobalScopes()->where('entreprise_id', $document->entreprise_id)->whereNotNull('matricule_fiscal')->get(['id', 'matricule_fiscal']);
        foreach ($cles as $cle) {
            foreach ($tiers as $t) {
                if (AnalyseurPiece::normaliserMatricule((string) $t->matricule_fiscal) === $cle) {
                    return $t->id;
                }
            }
        }

        return null;
    }
}
