<?php

namespace App\Domains\Documents\Actions;

use App\Domains\Core\Models\Entreprise;
use App\Domains\Documents\Enums\StatutDocument;
use App\Domains\Documents\Jobs\AnalyserDocument;
use App\Domains\Documents\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Dépôt de documents dans un dossier (envoi simple ou multiple) : stockage privé, numéro de pièce
 * « AAAA-MM-0001 » par mois, détection des doublons (même contenu déjà déposé), lecture OCR.
 */
final class DeposerDocuments
{
    /**
     * @param  list<UploadedFile>  $fichiers
     * @return array{documents: list<Document>, doublons: list<array{fichier: string, numero: string}>}
     */
    public function executer(Entreprise $entreprise, array $fichiers, int $annee, int $mois, ?int $typeId, ?int $auteurId, StatutDocument $statut = StatutDocument::Envoye, ?string $description = null): array
    {
        $disque = Storage::disk((string) config('documents.disque'));
        $documents = [];
        $doublons = [];

        foreach ($fichiers as $fichier) {
            $empreinte = (string) hash_file('sha256', $fichier->getRealPath());
            $existant = Document::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('empreinte', $empreinte)->first();
            if ($existant !== null) {
                $doublons[] = ['fichier' => $fichier->getClientOriginalName(), 'numero' => $existant->numero];

                continue;
            }

            $extension = strtolower($fichier->getClientOriginalExtension() ?: ($fichier->guessExtension() ?? 'bin'));
            $chemin = $disque->putFileAs(
                sprintf('documents/%d/%d/%04d/%02d', $entreprise->cabinet_id, $entreprise->id, $annee, $mois),
                $fichier,
                Str::uuid().'.'.$extension,
            );

            $document = DB::transaction(function () use ($entreprise, $fichier, $annee, $mois, $typeId, $auteurId, $statut, $description, $empreinte, $chemin) {
                $prefixe = sprintf('%04d-%02d-', $annee, $mois);
                $dernier = Document::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('numero', 'like', $prefixe.'%')->lockForUpdate()->max('numero');
                $suivant = $dernier ? ((int) substr((string) $dernier, -4)) + 1 : 1;

                return Document::withoutGlobalScopes()->create([
                    'cabinet_id' => $entreprise->cabinet_id, 'entreprise_id' => $entreprise->id, 'type_document_id' => $typeId,
                    'numero' => $prefixe.sprintf('%04d', $suivant), 'annee' => $annee, 'mois' => $mois,
                    'nom_fichier' => mb_substr($fichier->getClientOriginalName(), 0, 255), 'chemin' => (string) $chemin,
                    'mime' => (string) ($fichier->getMimeType() ?? 'application/octet-stream'), 'taille' => (int) $fichier->getSize(),
                    'empreinte' => $empreinte, 'description' => $description, 'statut' => $statut,
                    'envoye_par' => $auteurId, 'envoye_le' => now(),
                ]);
            });

            AnalyserDocument::dispatch($document->id);
            $documents[] = $document->refresh();
        }

        return ['documents' => $documents, 'doublons' => $doublons];
    }
}
