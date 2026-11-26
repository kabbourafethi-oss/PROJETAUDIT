<?php

namespace App\Domains\Documents\Http\Controllers;

use App\Domains\Core\Models\User;
use App\Domains\Core\Support\ComptableContext;
use App\Domains\Documents\Actions\DeposerDocuments;
use App\Domains\Documents\Actions\SynchroniserStatutDocument;
use App\Domains\Documents\Enums\StatutDocument;
use App\Domains\Documents\Jobs\AnalyserDocument;
use App\Domains\Documents\Models\Document;
use App\Domains\Documents\Models\FamilleDocument;
use App\Domains\Documents\Models\TypeDocument;
use App\Domains\Documents\Notifications\DocumentRejete;
use App\Domains\Documents\Services\PropositionEcriture;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Documents comptables d'un dossier : envoi (simple ou multiple), validation des documents
 * (liste filtrée, statuts, rejet), fichier, lecture OCR, proposition d'écriture, archive du mois ;
 * classeur du cabinet (familles et types).
 */
class DocumentController
{
    public function __construct(private readonly ComptableContext $contexte) {}

    /* ---------------------------------------------------------------- Classeur */

    /** Liste des familles (choix de la famille d'un type). */
    public function familles(): JsonResponse
    {
        return response()->json(['data' => FamilleDocument::query()->orderBy('ordre')->get()]);
    }

    /** Familles du classeur avec leurs types, et les types sans famille. */
    public function classeur(): JsonResponse
    {
        return response()->json(['data' => [
            'familles' => FamilleDocument::query()->with('types')->orderBy('ordre')->get(),
            'sans_famille' => TypeDocument::query()->whereNull('famille_document_id')->orderBy('libelle')->get(),
            'statuts' => collect(StatutDocument::cases())->mapWithKeys(fn (StatutDocument $s) => [$s->value => $s->libelle()]),
        ]]);
    }

    /** Enregistre le classeur : familles (création, libellé, journal, ordre) et rattachement des types. */
    public function enregistrerClasseur(Request $request): JsonResponse
    {
        Gate::authorize('gerer-cabinet');
        $donnees = $request->validate([
            'familles' => ['present', 'array', 'max:50'],
            'familles.*.id' => ['nullable', 'integer'],
            'familles.*.code' => ['required', 'string', 'regex:/^[A-Z0-9_]{1,20}$/', 'distinct'],
            'familles.*.libelle' => ['required', 'string', 'max:100'],
            'familles.*.journal_code' => ['nullable', 'string', 'max:10'],
            'familles.*.types' => ['present', 'array'],
            'familles.*.types.*' => ['integer'],
        ]);

        DB::transaction(function () use ($donnees) {
            $conservees = [];
            foreach (array_values($donnees['familles']) as $ordre => $f) {
                $famille = isset($f['id']) ? FamilleDocument::query()->findOrFail($f['id']) : new FamilleDocument;
                $famille->fill(['code' => $f['code'], 'libelle' => $f['libelle'], 'journal_code' => $f['journal_code'] ?? null, 'ordre' => $ordre + 1])->save();
                $conservees[] = $famille->id;
                TypeDocument::query()->whereIn('id', $f['types'])->update(['famille_document_id' => $famille->id]);
                TypeDocument::query()->where('famille_document_id', $famille->id)->whereNotIn('id', $f['types'])->update(['famille_document_id' => null]);
            }
            FamilleDocument::query()->whereNotIn('id', $conservees)->delete();
        });

        return $this->classeur();
    }

    /* ---------------------------------------------------------------- Documents */

    /**
     * Validation des documents : période (exercice, mois ou dates), famille, contenu (texte lu),
     * colonnes filtrables comme dans Kompta.
     */
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'periode' => ['nullable', Rule::in(['exercice', 'mensuelle', 'periode'])],
            'annee' => ['nullable', 'integer', 'between:2000,2100'],
            'mois' => ['nullable', 'integer', 'between:1,12'],
            'du' => ['nullable', 'date'], 'au' => ['nullable', 'date'],
            'famille_id' => ['nullable', 'integer'],
            'contenu' => ['nullable', 'string', 'max:100'],
            'numero' => ['nullable', 'string', 'max:30'], 'nom_fichier' => ['nullable', 'string', 'max:100'],
            'statut' => ['nullable', Rule::enum(StatutDocument::class)],
            'type_document_id' => ['nullable', 'integer'],
            'statut_ocr' => ['nullable', Rule::in(['non_analyse', 'en_cours', 'termine', 'echec'])],
            'statut_ecriture' => ['nullable', Rule::in(['non_genere', 'a_valider', 'genere'])],
            'envoye_par' => ['nullable', 'string', 'max:100'], 'description' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $q = $this->requete()->with(['type.famille', 'expediteur:id,name', 'ecritures:id,document_id,statut,numero_piece,journal_id,reference']);
        $exercice = $this->contexte->exerciceOuNull();
        match ($f['periode'] ?? 'mensuelle') {
            'exercice' => $exercice
                ? $q->whereRaw('(annee * 100 + mois) BETWEEN ? AND ?', [(int) $exercice->date_debut->format('Ym'), (int) $exercice->date_fin->format('Ym')])
                : $q->where('annee', $f['annee'] ?? now()->year),
            'periode' => $q->when($f['du'] ?? null, fn (Builder $x, $d) => $x->whereDate('envoye_le', '>=', $d))->when($f['au'] ?? null, fn (Builder $x, $d) => $x->whereDate('envoye_le', '<=', $d)),
            default => $q->where('annee', $f['annee'] ?? now()->year)->when($f['mois'] ?? null, fn (Builder $x, $m) => $x->where('mois', $m)),
        };
        $q->when($f['famille_id'] ?? null, fn (Builder $x, $id) => $x->whereHas('type', fn (Builder $t) => $t->where('famille_document_id', $id)))
            ->when($f['contenu'] ?? null, fn (Builder $x, $c) => $x->where('texte_ocr', 'like', '%'.$c.'%'))
            ->when($f['numero'] ?? null, fn (Builder $x, $v) => $x->where('numero', 'like', '%'.$v.'%'))
            ->when($f['nom_fichier'] ?? null, fn (Builder $x, $v) => $x->where('nom_fichier', 'like', '%'.$v.'%'))
            ->when($f['description'] ?? null, fn (Builder $x, $v) => $x->where('description', 'like', '%'.$v.'%'))
            ->when($f['statut'] ?? null, fn (Builder $x, $v) => $x->where('statut', $v))
            ->when($f['type_document_id'] ?? null, fn (Builder $x, $v) => $x->where('type_document_id', $v))
            ->when($f['statut_ocr'] ?? null, fn (Builder $x, $v) => $x->where('statut_ocr', $v))
            ->when($f['envoye_par'] ?? null, fn (Builder $x, $v) => $x->whereHas('expediteur', fn (Builder $u) => $u->where('name', 'like', '%'.$v.'%')))
            ->when($f['statut_ecriture'] ?? null, fn (Builder $x, $v) => match ($v) {
                'non_genere' => $x->whereDoesntHave('ecritures'),
                'a_valider' => $x->whereHas('ecritures', fn (Builder $e) => $e->where('statut', 'brouillard')),
                default => $x->whereHas('ecritures')->whereDoesntHave('ecritures', fn (Builder $e) => $e->where('statut', 'brouillard')),
            });

        $page = $q->orderByDesc('annee')->orderByDesc('mois')->orderByDesc('numero')->paginate($f['per_page'] ?? 50);

        return response()->json([
            'data' => collect($page->items())->map(fn (Document $d) => $this->resume($d))->all(),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage()],
        ]);
    }

    /** Envoi de documents (simple ou multiple). */
    public function store(Request $request, DeposerDocuments $deposer): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $donnees = $request->validate([
            'annee' => ['required', 'integer', 'between:2000,2100'],
            'mois' => ['required', 'integer', 'between:1,12'],
            'type_document_id' => ['required', 'integer', Rule::exists('types_documents', 'id')->where('cabinet_id', $this->utilisateur($request)->cabinet_id)],
            'description' => ['nullable', 'string', 'max:255'],
            'fichiers' => ['required', 'array', 'min:1', 'max:50'],
            'fichiers.*' => ['file', 'mimes:'.implode(',', (array) config('documents.types_acceptes')), 'max:'.(int) config('documents.taille_max_ko')],
        ]);

        $resultat = $deposer->executer(
            $this->contexte->entreprise(), $request->file('fichiers'), (int) $donnees['annee'], (int) $donnees['mois'],
            (int) $donnees['type_document_id'], $this->utilisateur($request)->id, StatutDocument::Envoye, $donnees['description'] ?? null,
        );

        return response()->json(['data' => [
            'documents' => array_map(fn (Document $d) => $this->resume($d->load(['type.famille', 'expediteur:id,name', 'ecritures:id,document_id,statut'])), $resultat['documents']),
            'doublons' => $resultat['doublons'],
        ]], 201);
    }

    public function show(int $id): JsonResponse
    {
        $d = $this->trouver($id)->load(['type.famille', 'expediteur:id,name', 'ecritures:id,document_id,statut,numero_piece,journal_id,reference']);

        return response()->json(['data' => $this->resume($d) + ['texte_ocr' => $d->texte_ocr]]);
    }

    /** Type, date de pièce, description, statut (dont rejet motivé). */
    public function update(Request $request, int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $d = $this->trouver($id);
        $donnees = $request->validate([
            'type_document_id' => ['sometimes', 'nullable', 'integer', Rule::exists('types_documents', 'id')->where('cabinet_id', $d->cabinet_id)],
            'date_piece' => ['sometimes', 'nullable', 'date'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'statut' => ['sometimes', Rule::in(array_map(fn (StatutDocument $s) => $s->value, StatutDocument::manuels()))],
            'motif_rejet' => ['nullable', 'string', 'max:255', 'required_if:statut,rejete'],
        ]);
        if (($donnees['statut'] ?? null) === StatutDocument::Rejete->value && $d->ecritures()->exists()) {
            throw ValidationException::withMessages(['statut' => 'Ce document justifie des écritures : détachez-les avant de le rejeter.']);
        }
        if (isset($donnees['statut']) && $donnees['statut'] !== StatutDocument::Rejete->value) {
            $donnees['motif_rejet'] = null;
        }
        $rejetNouveau = ($donnees['statut'] ?? null) === StatutDocument::Rejete->value && $d->statut !== StatutDocument::Rejete;
        $d->update($donnees);
        SynchroniserStatutDocument::pour($d->id);

        // L'expéditeur (client ou collaborateur) est prévenu du rejet et de son motif
        if ($rejetNouveau && $d->envoye_par !== null && $d->envoye_par !== $request->user()?->getKey()) {
            $d->loadMissing('expediteur')->expediteur?->notify(new DocumentRejete($d->entreprise_id, $d->numero, $d->nom_fichier, (string) $d->motif_rejet));
        }

        return $this->show($d->id);
    }

    public function destroy(int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $d = $this->trouver($id);
        if ($d->ecritures()->exists()) {
            throw ValidationException::withMessages(['document' => 'Ce document justifie des écritures : il ne peut pas être supprimé.']);
        }
        Storage::disk((string) config('documents.disque'))->delete($d->chemin);
        $d->delete();

        return response()->json(null, 204);
    }

    /** Fichier du document, affiché dans le navigateur (ou téléchargé). */
    public function fichier(Request $request, int $id): BinaryFileResponse
    {
        $d = $this->trouver($id);
        $chemin = Storage::disk((string) config('documents.disque'))->path($d->chemin);
        abort_unless(is_file($chemin), 404, 'Fichier introuvable.');

        return response()->file($chemin, [
            'Content-Type' => $d->mime,
            'Content-Disposition' => ($request->boolean('telecharger') ? 'attachment' : 'inline').'; filename="'.addcslashes($d->nom_fichier, '"\\').'"',
        ]);
    }

    /** Relance la lecture OCR d'un document. */
    public function analyser(int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $d = $this->trouver($id);
        AnalyserDocument::dispatchSync($d->id);

        return $this->show($d->id);
    }

    /** « Récupérer données OCR » : lit les documents non analysés (ou en échec) d'un mois. */
    public function analyserPeriode(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $f = $request->validate(['annee' => ['required', 'integer'], 'mois' => ['nullable', 'integer', 'between:1,12']]);
        $ids = $this->requete()->where('annee', $f['annee'])->when($f['mois'] ?? null, fn (Builder $q, $m) => $q->where('mois', $m))
            ->whereIn('statut_ocr', ['non_analyse', 'echec'])->limit(200)->pluck('id');
        foreach ($ids as $docId) {
            AnalyserDocument::dispatchSync((int) $docId);
        }

        return response()->json(['data' => ['analyses' => $ids->count()]]);
    }

    /** Proposition d'écriture pour le traitement du document. */
    public function proposition(int $id, PropositionEcriture $proposition): JsonResponse
    {
        $d = $this->trouver($id);
        if ($d->statut === StatutDocument::Envoye && Gate::allows('ecrire-dossier')) {
            $d->update(['statut' => StatutDocument::EnTraitement]);
        }

        return response()->json(['data' => $proposition->pour($d)]);
    }

    /** « Télécharger TOUS les documents par mois » : archive ZIP du mois. */
    public function archive(Request $request): StreamedResponse
    {
        $f = $request->validate(['annee' => ['required', 'integer'], 'mois' => ['required', 'integer', 'between:1,12']]);
        $documents = $this->requete()->where('annee', $f['annee'])->where('mois', $f['mois'])->orderBy('numero')->get();
        if ($documents->isEmpty()) {
            throw ValidationException::withMessages(['mois' => 'Aucun document pour ce mois.']);
        }
        $disque = Storage::disk((string) config('documents.disque'));
        $zip = tempnam(sys_get_temp_dir(), 'docs');
        $archive = new ZipArchive;
        $archive->open((string) $zip, ZipArchive::OVERWRITE);
        foreach ($documents as $d) {
            if (is_file($disque->path($d->chemin))) {
                $archive->addFile($disque->path($d->chemin), $d->numero.' - '.preg_replace('/[\\\\\/:*?"<>|]/', '_', $d->nom_fichier));
            }
        }
        $archive->close();

        return response()->streamDownload(function () use ($zip) {
            readfile((string) $zip);
            @unlink((string) $zip);
        }, sprintf('documents-%04d-%02d.zip', $f['annee'], $f['mois']), ['Content-Type' => 'application/zip']);
    }

    /* ---------------------------------------------------------------- Outils */

    /** @return array<string, mixed> */
    private function resume(Document $d): array
    {
        return [
            'id' => $d->id, 'numero' => $d->numero, 'annee' => $d->annee, 'mois' => $d->mois, 'nom_fichier' => $d->nom_fichier,
            'mime' => $d->mime, 'taille' => $d->taille, 'date_piece' => $d->date_piece?->toDateString(), 'description' => $d->description,
            'statut' => $d->statut->value, 'statut_libelle' => $d->statut->libelle(), 'motif_rejet' => $d->motif_rejet,
            'statut_ocr' => $d->statut_ocr, 'moteur_ocr' => $d->moteur_ocr, 'message_ocr' => $d->message_ocr, 'donnees_ocr' => $d->donnees_ocr,
            'statut_ecriture' => SynchroniserStatutDocument::statutEcriture($d->ecritures),
            'ecritures' => $d->ecritures->map(fn ($e) => ['id' => $e->id, 'statut' => $e->statut->value, 'reference' => $e->reference])->values(),
            'type' => $d->type ? ['id' => $d->type->id, 'code' => $d->type->code, 'libelle' => $d->type->libelle, 'famille' => $d->type->famille?->libelle] : null,
            'envoye_par' => $d->expediteur?->name, 'envoye_le' => $d->envoye_le?->toIso8601String(),
        ];
    }

    /** @return Builder<Document> */
    private function requete(): Builder
    {
        return Document::query()->where('entreprise_id', $this->contexte->entreprise()->id);
    }

    private function trouver(int $id): Document
    {
        return $this->requete()->findOrFail($id);
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
