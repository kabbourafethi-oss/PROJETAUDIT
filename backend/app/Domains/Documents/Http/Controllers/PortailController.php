<?php

namespace App\Domains\Documents\Http\Controllers;

use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\User;
use App\Domains\Documents\Actions\DeposerDocuments;
use App\Domains\Documents\Enums\StatutDocument;
use App\Domains\Documents\Models\Document;
use App\Domains\Documents\Models\TypeDocument;
use App\Domains\Documents\Notifications\DocumentsEnvoyes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Portail client : un client dépose les pièces de ses dossiers (dossiers qui lui sont affectés)
 * et suit leur traitement (envoyé, en traitement, comptabilisé, rejeté avec motif).
 * Le client ne voit que les documents qu'il a lui-même envoyés.
 * Le cabinet (utilisateurs ayant accès au dossier) est notifié de chaque envoi.
 */
class PortailController
{
    /** Dossiers du client, avec le nombre de pièces par statut. */
    public function dossiers(Request $request): JsonResponse
    {
        $user = $this->utilisateur($request);
        $dossiers = $this->dossiersDe($user)->orderBy('raison_sociale')->get(['id', 'code', 'raison_sociale']);
        $compteurs = Document::withoutGlobalScopes()->where('envoye_par', $user->id)->whereIn('entreprise_id', $dossiers->pluck('id'))
            ->selectRaw('entreprise_id, statut, COUNT(*) AS n')->groupBy('entreprise_id', 'statut')->toBase()->get()->groupBy('entreprise_id');

        return response()->json(['data' => $dossiers->map(fn (Entreprise $e) => $e->only('id', 'code', 'raison_sociale') + [
            'pieces' => ($compteurs->get($e->id) ?? collect())->mapWithKeys(fn ($c) => [$c->statut => (int) $c->n]),
        ])->values()]);
    }

    /** Types de documents proposés au dépôt. */
    public function types(Request $request): JsonResponse
    {
        return response()->json(['data' => TypeDocument::withoutGlobalScopes()->where('cabinet_id', $this->utilisateur($request)->cabinet_id)
            ->where('actif', true)->with('famille:id,libelle')->orderBy('libelle')->get(['id', 'code', 'libelle', 'famille_document_id'])]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->utilisateur($request);
        $f = $request->validate([
            'entreprise_id' => ['required', 'integer'],
            'annee' => ['nullable', 'integer', 'between:2000,2100'],
            'mois' => ['nullable', 'integer', 'between:1,12'],
            'statut' => ['nullable', Rule::enum(StatutDocument::class)],
        ]);
        $entreprise = $this->dossier($user, (int) $f['entreprise_id']);

        $documents = $this->mesDocuments($user)->where('entreprise_id', $entreprise->id)
            ->when($f['annee'] ?? null, fn (Builder $q, $a) => $q->where('annee', $a))
            ->when($f['mois'] ?? null, fn (Builder $q, $m) => $q->where('mois', $m))
            ->when($f['statut'] ?? null, fn (Builder $q, $s) => $q->where('statut', $s))
            ->with('type:id,libelle')->orderByDesc('envoye_le')->orderByDesc('id')->limit(500)->get();

        return response()->json(['data' => $documents->map(fn (Document $d) => $this->resume($d))->values()]);
    }

    public function store(Request $request, DeposerDocuments $deposer): JsonResponse
    {
        $user = $this->utilisateur($request);
        $donnees = $request->validate([
            'entreprise_id' => ['required', 'integer'],
            'annee' => ['required', 'integer', 'between:2000,2100'],
            'mois' => ['required', 'integer', 'between:1,12'],
            'type_document_id' => ['required', 'integer', Rule::exists('types_documents', 'id')->where('cabinet_id', $user->cabinet_id)->where('actif', true)],
            'description' => ['nullable', 'string', 'max:255'],
            'fichiers' => ['required', 'array', 'min:1', 'max:50'],
            'fichiers.*' => ['file', 'mimes:'.implode(',', (array) config('documents.types_acceptes')), 'max:'.(int) config('documents.taille_max_ko')],
        ]);
        $entreprise = $this->dossier($user, (int) $donnees['entreprise_id']);

        $resultat = $deposer->executer(
            $entreprise, $request->file('fichiers'), (int) $donnees['annee'], (int) $donnees['mois'],
            (int) $donnees['type_document_id'], $user->id, StatutDocument::Envoye, $donnees['description'] ?? null,
        );

        if ($resultat['documents'] !== []) {
            Notification::send(
                $this->cabinetDuDossier($entreprise),
                new DocumentsEnvoyes($entreprise->id, $entreprise->raison_sociale, $user->name, array_map(fn (Document $d) => $d->numero, $resultat['documents'])),
            );
        }

        return response()->json(['data' => [
            'documents' => array_map(fn (Document $d) => $this->resume($d->load('type:id,libelle')), $resultat['documents']),
            'doublons' => $resultat['doublons'],
        ]], 201);
    }

    public function fichier(Request $request, int $id): BinaryFileResponse
    {
        $d = $this->mesDocuments($this->utilisateur($request))->findOrFail($id);
        $chemin = Storage::disk((string) config('documents.disque'))->path($d->chemin);
        abort_unless(is_file($chemin), 404, 'Fichier introuvable.');

        return response()->file($chemin, ['Content-Type' => $d->mime, 'Content-Disposition' => 'inline; filename="'.addcslashes($d->nom_fichier, '"\\').'"']);
    }

    /** Le client peut retirer une pièce tant que le cabinet ne l'a pas prise en charge. */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $d = $this->mesDocuments($this->utilisateur($request))->findOrFail($id);
        if ($d->statut !== StatutDocument::Envoye || $d->ecritures()->exists()) {
            throw ValidationException::withMessages(['document' => 'Cette pièce est déjà prise en charge par le cabinet : elle ne peut plus être retirée.']);
        }
        Storage::disk((string) config('documents.disque'))->delete($d->chemin);
        $d->delete();

        return response()->json(null, 204);
    }

    /* ---------------------------------------------------------------- */

    /** @return array<string, mixed> */
    private function resume(Document $d): array
    {
        return [
            'id' => $d->id, 'numero' => $d->numero, 'annee' => $d->annee, 'mois' => $d->mois, 'nom_fichier' => $d->nom_fichier,
            'mime' => $d->mime, 'taille' => $d->taille, 'description' => $d->description, 'type' => $d->type?->libelle,
            'statut' => $d->statut->value, 'statut_libelle' => $d->statut->libelle(), 'motif_rejet' => $d->motif_rejet,
            'envoye_le' => $d->envoye_le?->toIso8601String(),
            'retirable' => $d->statut === StatutDocument::Envoye,
        ];
    }

    /** @return Builder<Document> */
    private function mesDocuments(User $user): Builder
    {
        return Document::withoutGlobalScopes()->where('cabinet_id', $user->cabinet_id)->where('envoye_par', $user->id);
    }

    /** @return Builder<Entreprise> */
    private function dossiersDe(User $user): Builder
    {
        return Entreprise::withoutGlobalScopes()->where('cabinet_id', $user->cabinet_id)->accessiblesPar($user);
    }

    private function dossier(User $user, int $id): Entreprise
    {
        $entreprise = $this->dossiersDe($user)->find($id);
        if ($entreprise === null) {
            throw ValidationException::withMessages(['entreprise_id' => 'Ce dossier ne vous est pas ouvert.']);
        }

        return $entreprise;
    }

    /**
     * Utilisateurs du cabinet qui traitent le dossier : administrateurs et experts-comptables,
     * collaborateurs et assistants paie affectés au dossier (jamais les clients).
     *
     * @return Collection<int, User>
     */
    private function cabinetDuDossier(Entreprise $entreprise)
    {
        return User::query()->where('cabinet_id', $entreprise->cabinet_id)
            ->where(fn (Builder $q) => $q
                ->role([RoleCabinet::AdminCabinet->value, RoleCabinet::ExpertComptable->value])
                ->orWhere(fn (Builder $x) => $x->role([RoleCabinet::Collaborateur->value, RoleCabinet::AssistantPaie->value])
                    ->whereHas('entreprisesAffectees', fn (Builder $e) => $e->whereKey($entreprise->id))))
            ->get();
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
