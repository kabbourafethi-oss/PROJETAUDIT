<?php

namespace App\Domains\Integration\Http\Controllers;

use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\User;
use App\Domains\Core\Support\ComptableContext;
use App\Domains\Integration\Actions\InitialiserTypesModeles;
use App\Domains\Integration\Data\IntegrationParDefaut;
use App\Domains\Integration\Models\CleIntegration;
use App\Domains\Integration\Models\ModeleIntegration;
use App\Domains\Integration\Models\PieceExterne;
use App\Domains\Integration\Models\TiersExterne;
use App\Domains\Integration\Models\TypeModeleIntegration;
use App\Domains\Integration\Services\GenerationEcritures;
use App\Domains\Integration\Services\ReceptionPieces;
use App\Support\Fichiers\LecteurTableur;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Génération écriture (Kompta) : modèles d'intégration, réception des pièces externes (fichier ou API),
 * vérification et détection, génération des écritures, tiers externes, clés d'API.
 */
class IntegrationController
{
    /** Colonnes du fichier d'import (gabarit) en plus des types de montant. */
    private const COLONNES = ['categorie', 'numero', 'date', 'type_modele', 'devise', 'tiers_identifiant', 'tiers_raison_sociale', 'tiers_nom', 'tiers_prenom', 'tiers_matricule_fiscal', 'total_paiement'];

    public function __construct(
        private readonly ComptableContext $contexte,
        private readonly ReceptionPieces $reception,
        private readonly GenerationEcritures $generation,
    ) {}

    /* ---------------------------------------------------------------- Référentiel */

    public function references(): JsonResponse
    {
        $entreprise = $this->contexte->entreprise();
        InitialiserTypesModeles::pourCabinet($entreprise->cabinet_id);

        return response()->json(['data' => [
            'types_montant' => IntegrationParDefaut::TYPES_MONTANT,
            'sens' => IntegrationParDefaut::SENS,
            'categories' => IntegrationParDefaut::CATEGORIES,
            'types_modele' => TypeModeleIntegration::query()->orderBy('famille')->orderBy('libelle')->get(),
        ]]);
    }

    /* ---------------------------------------------------------------- Modèles */

    public function modeles(): JsonResponse
    {
        $entreprise = $this->contexte->entreprise();
        InitialiserTypesModeles::pourDossier($entreprise);

        return response()->json(['data' => ModeleIntegration::duDossier($entreprise->id)->with(['type', 'journal:id,code,libelle', 'lignes.compte:id,numero,libelle'])
            ->orderBy('code')->get()]);
    }

    public function enregistrerModele(Request $request, ?int $id = null): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $entreprise = $this->contexte->entreprise();
        $d = $request->validate([
            'type_modele_id' => ['required', 'integer', Rule::exists('types_modeles_integration', 'id')->where('cabinet_id', $entreprise->cabinet_id)],
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_]{1,40}$/', Rule::unique('modeles_integration', 'code')->where('entreprise_id', $entreprise->id)->ignore($id)],
            'libelle' => ['required', 'string', 'max:100'],
            'libelle_ecriture' => ['required', 'string', 'max:150'],
            'journal_id' => ['required', 'integer', Rule::exists('journaux', 'id')->where('entreprise_id', $entreprise->id)],
            'par_defaut' => ['boolean'],
            'actif' => ['boolean'],
            'lignes' => ['required', 'array', 'min:1', 'max:40'],
            'lignes.*.type_montant' => ['required', Rule::in(array_keys(IntegrationParDefaut::TYPES_MONTANT))],
            'lignes.*.compte_id' => ['nullable', 'integer', Rule::exists('plan_comptable', 'id')->where('entreprise_id', $entreprise->id)],
            'lignes.*.operation_tresorerie_id' => ['nullable', 'integer'],
            'lignes.*.sens' => ['required', Rule::in(array_keys(IntegrationParDefaut::SENS))],
        ]);

        $modele = DB::transaction(function () use ($d, $id, $entreprise) {
            $modele = $id ? ModeleIntegration::duDossier($entreprise->id)->findOrFail($id) : new ModeleIntegration(['cabinet_id' => $entreprise->cabinet_id, 'entreprise_id' => $entreprise->id]);
            $lignes = $d['lignes'];
            unset($d['lignes']);
            $modele->fill($d)->save();
            // Un seul modèle par défaut par nature de pièce
            if ($modele->par_defaut) {
                $nature = TypeModeleIntegration::query()->whereKey($modele->type_modele_id)->value('nature');
                ModeleIntegration::duDossier($entreprise->id)->whereKeyNot($modele->id)->where('par_defaut', true)
                    ->whereHas('type', fn (Builder $q) => $q->where('nature', $nature))->update(['par_defaut' => false]);
            }
            $modele->lignes()->delete();
            foreach (array_values($lignes) as $i => $l) {
                $modele->lignes()->create(['ordre' => $i + 1] + $l);
            }

            return $modele;
        });

        return response()->json(['data' => $modele->load(['type', 'journal:id,code,libelle', 'lignes.compte:id,numero,libelle'])], $id ? 200 : 201);
    }

    public function supprimerModele(int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        ModeleIntegration::duDossier($this->contexte->entreprise()->id)->findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    /* ---------------------------------------------------------------- Pièces externes */

    /** Vérification intégration : pièces par catégorie (factures clients / fournisseurs, paiements), totaux. */
    public function pieces(Request $request): JsonResponse
    {
        $f = $request->validate([
            'categorie' => ['nullable', Rule::in(array_keys(IntegrationParDefaut::CATEGORIES))],
            'statut' => ['nullable', Rule::in(['a_integrer', 'integree', 'erreur', 'ignoree'])],
            'du' => ['nullable', 'date'], 'au' => ['nullable', 'date'], 'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $q = PieceExterne::duDossier($this->contexte->entreprise()->id)
            ->when($f['categorie'] ?? null, fn (Builder $x, $v) => $x->where('categorie', $v))
            ->when($f['statut'] ?? null, fn (Builder $x, $v) => $x->where('statut', $v))
            ->when($f['du'] ?? null, fn (Builder $x, $v) => $x->whereDate('date', '>=', $v))
            ->when($f['au'] ?? null, fn (Builder $x, $v) => $x->whereDate('date', '<=', $v))
            ->when($f['search'] ?? null, fn (Builder $x, $v) => $x->where(fn (Builder $w) => $w->where('numero', 'like', "%{$v}%")
                ->orWhereHas('tiersExterne', fn (Builder $t) => $t->where('raison_sociale', 'like', "%{$v}%")->orWhere('nom', 'like', "%{$v}%"))));

        $totaux = (clone $q)->toBase()->selectRaw('statut, COUNT(*) AS n, COALESCE(SUM(total_ttc), 0) AS ttc')->groupBy('statut')->get()
            ->mapWithKeys(fn ($t) => [$t->statut => ['nombre' => (int) $t->n, 'ttc' => Montant::texte(Montant::de((string) $t->ttc))]]);
        $page = $q->with(['tiersExterne', 'ecriture:id,numero_piece,statut,reference'])->orderByDesc('date')->orderByDesc('id')->paginate(50);

        return response()->json([
            'data' => collect($page->items())->map(fn (PieceExterne $p) => [
                'id' => $p->id, 'source' => $p->source, 'categorie' => $p->categorie, 'type_modele_code' => $p->type_modele_code, 'numero' => $p->numero,
                'date' => $p->date->toDateString(), 'tiers' => $p->tiersExterne?->designation(), 'tiers_rapproche' => $p->tiersExterne?->tiers_id !== null,
                'devise' => $p->devise, 'montants' => $p->montants, 'total_ttc' => $p->total_ttc, 'total_paiement' => $p->total_paiement,
                'solde' => Montant::texte(Montant::de($p->total_ttc)->minus(Montant::de($p->total_paiement))),
                'statut' => $p->statut, 'message' => $p->message, 'detection' => $p->detection,
                'ecriture' => $p->ecriture ? $p->ecriture->only('id', 'numero_piece', 'reference') + ['statut' => $p->ecriture->statut->value] : null,
            ]),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'totaux' => $totaux],
        ]);
    }

    /** Import d'un fichier CSV / Excel de pièces (gabarit téléchargeable). */
    public function importer(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $request->validate(['fichier' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240']]);
        $fichier = $request->file('fichier');
        $extension = strtolower((string) $fichier->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        $contenu = LecteurTableur::lire((string) $fichier->getRealPath(), $extension);
        $entetes = array_map(fn ($e) => mb_strtolower(trim((string) $e)), $contenu['entetes']);
        if (! in_array('categorie', $entetes, true) || ! in_array('numero', $entetes, true)) {
            throw ValidationException::withMessages(['fichier' => 'En-têtes attendus : '.implode(', ', [...self::COLONNES, ...array_keys(IntegrationParDefaut::TYPES_MONTANT)]).'.']);
        }

        $pieces = array_map(function (array $ligne) use ($entetes) {
            $v = array_combine($entetes, array_pad(array_slice($ligne, 0, count($entetes)), count($entetes), ''));

            return [
                'categorie' => $v['categorie'] ?? null, 'numero' => $v['numero'] ?? null, 'date' => $v['date'] ?? null,
                'type_modele' => $v['type_modele'] ?? null, 'devise' => ($v['devise'] ?? '') ?: 'TND', 'total_paiement' => $v['total_paiement'] ?? null,
                'tiers' => [
                    'identifiant' => $v['tiers_identifiant'] ?? null, 'raison_sociale' => $v['tiers_raison_sociale'] ?? null,
                    'nom' => $v['tiers_nom'] ?? null, 'prenom' => $v['tiers_prenom'] ?? null, 'matricule_fiscal' => $v['tiers_matricule_fiscal'] ?? null,
                ],
                'montants' => array_intersect_key($v, IntegrationParDefaut::TYPES_MONTANT),
            ];
        }, array_values(array_filter($contenu['lignes'], fn ($l) => implode('', $l) !== '')));

        return response()->json(['data' => $this->reception->recevoir($this->contexte->entreprise(), $pieces, 'fichier')]);
    }

    /** Gabarit CSV du fichier d'import. */
    public function gabarit(): StreamedResponse
    {
        $colonnes = [...self::COLONNES, ...array_keys(IntegrationParDefaut::TYPES_MONTANT)];
        $exemple = ['facture_fournisseur', 'FA-2026-001', '2026-03-15', 'ACHAT_MARCHANDISE', 'TND', 'FRN001', 'Fournisseur exemple', '', '', '1234567A/B/M/000', '0'];
        $montants = ['ht_19' => '1000.000', 'tva_19' => '190.000', 'timbre' => '1.000', 'ttc' => '1191.000'];

        return response()->streamDownload(function () use ($colonnes, $exemple, $montants) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, $colonnes, ';');
            fputcsv($f, [...$exemple, ...array_map(fn ($t) => $montants[$t] ?? '', array_keys(IntegrationParDefaut::TYPES_MONTANT))], ';');
            fclose($f);
        }, 'gabarit-pieces-externes.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** « Détection » : pièce déjà comptabilisée, total incohérent, tiers non rapproché, modèle introuvable. */
    public function detecter(): JsonResponse
    {
        $entreprise = $this->contexte->entreprise();
        InitialiserTypesModeles::pourDossier($entreprise);
        $pieces = PieceExterne::duDossier($entreprise->id)->whereIn('statut', ['a_integrer', 'erreur'])->with('tiersExterne')->get();
        $n = 0;
        foreach ($pieces as $p) {
            $constats = [];
            $existante = Ecriture::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('reference', $p->numero)->first(['id', 'numero_piece']);
            if ($existante) {
                $constats[] = "Déjà comptabilisée ? (écriture n° {$existante->numero_piece} de même référence)";
            }
            if (str_starts_with($p->categorie, 'facture_') && ! $this->totalCoherent($p)) {
                $constats[] = 'Total TTC différent de la somme des montants';
            }
            if ($p->tiersExterne?->tiers_id === null) {
                $constats[] = 'Tiers non rapproché (sera créé)';
            }
            if ($this->generation->modele($p) === null) {
                $constats[] = 'Aucun modèle d’intégration';
            }
            $p->update(['detection' => $constats === [] ? null : mb_substr(implode(' · ', $constats), 0, 250)]);
            $n += (int) ($constats !== []);
        }

        return response()->json(['data' => ['analysees' => $pieces->count(), 'anomalies' => $n]]);
    }

    /** Génère les écritures des pièces choisies (ou de toutes les pièces à intégrer d'une catégorie). */
    public function generer(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $d = $request->validate(['ids' => ['nullable', 'array', 'max:500'], 'ids.*' => ['integer'], 'categorie' => ['nullable', Rule::in(array_keys(IntegrationParDefaut::CATEGORIES))]]);
        InitialiserTypesModeles::pourDossier($this->contexte->entreprise());
        $pieces = PieceExterne::duDossier($this->contexte->entreprise()->id)->whereIn('statut', ['a_integrer', 'erreur'])
            ->when($d['ids'] ?? null, fn (Builder $q, $ids) => $q->whereIn('id', $ids))
            ->when($d['categorie'] ?? null, fn (Builder $q, $c) => $q->where('categorie', $c))
            ->with('tiersExterne')->orderBy('date')->limit(500)->get();

        $integrees = 0;
        $erreurs = [];
        foreach ($pieces as $p) {
            $r = $this->generation->generer($p, $request->user()?->getKey());
            if ($r->statut === 'integree') {
                $integrees++;
            } else {
                $erreurs[] = ['numero' => $r->numero, 'message' => (string) $r->message];
            }
        }

        return response()->json(['data' => ['integrees' => $integrees, 'erreurs' => $erreurs]]);
    }

    /** Ignore des pièces (ou les remet à intégrer). */
    public function ignorer(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $d = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer'], 'ignorer' => ['required', 'boolean']]);
        $n = PieceExterne::duDossier($this->contexte->entreprise()->id)->whereIn('id', $d['ids'])
            ->whereIn('statut', $d['ignorer'] ? ['a_integrer', 'erreur'] : ['ignoree'])
            ->update(['statut' => $d['ignorer'] ? 'ignoree' : 'a_integrer']);

        return response()->json(['data' => ['modifiees' => $n]]);
    }

    /* ---------------------------------------------------------------- Tiers externes */

    public function tiers(Request $request): JsonResponse
    {
        $request->validate(['search' => ['nullable', 'string', 'max:100'], 'supprimes' => ['nullable', 'boolean']]);
        $q = TiersExterne::duDossier($this->contexte->entreprise()->id)->with('tiers.compte:id,numero')
            ->when($request->boolean('supprimes'), fn (Builder $x) => $x->withTrashed())
            ->when($request->input('search'), fn (Builder $x, $v) => $x->where(fn (Builder $w) => $w->where('raison_sociale', 'like', "%{$v}%")
                ->orWhere('nom', 'like', "%{$v}%")->orWhere('identifiant', 'like', "%{$v}%")));

        return response()->json(['data' => $q->orderBy('raison_sociale')->orderBy('nom')->limit(500)->get()->map(fn (TiersExterne $t) => [
            'id' => $t->id, 'identifiant' => $t->identifiant, 'type' => $t->type, 'raison_sociale' => $t->raison_sociale, 'nom' => $t->nom, 'prenom' => $t->prenom,
            'matricule_fiscal' => $t->matricule_fiscal, 'supprime' => $t->trashed(),
            'tiers' => $t->tiers ? ['id' => $t->tiers->id, 'code' => $t->tiers->code, 'nom' => $t->tiers->nom, 'compte' => $t->tiers->compte?->numero] : null,
        ])]);
    }

    /** Rattache un tiers externe à un tiers du dossier (ou le détache). */
    public function rattacherTiers(Request $request, int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $externe = TiersExterne::duDossier($this->contexte->entreprise()->id)->findOrFail($id);
        $d = $request->validate(['tiers_id' => ['nullable', 'integer', Rule::exists('tiers', 'id')->where('entreprise_id', $externe->entreprise_id)->where('type', $externe->type)]]);
        $externe->update(['tiers_id' => $d['tiers_id'] ?? null]);

        return response()->json(['data' => $externe->refresh()]);
    }

    public function creerTiers(int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $externe = TiersExterne::duDossier($this->contexte->entreprise()->id)->findOrFail($id);
        $tiers = $externe->tiers_id ? $externe->tiers : $this->generation->creerTiers($externe);

        return response()->json(['data' => $tiers], 201);
    }

    /* ---------------------------------------------------------------- Clés d'API */

    public function cles(): JsonResponse
    {
        return response()->json(['data' => CleIntegration::duDossier($this->contexte->entreprise()->id)->orderByDesc('id')->get()]);
    }

    public function creerCle(Request $request): JsonResponse
    {
        Gate::authorize('gerer-cabinet');
        $nom = $request->validate(['nom' => ['required', 'string', 'max:100']])['nom'];
        $entreprise = $this->contexte->entreprise();
        /** @var User $user */
        $user = $request->user();
        [$cle, $jeton] = CleIntegration::generer($entreprise->cabinet_id, $entreprise->id, $nom, $user->id);

        return response()->json(['data' => $cle->toArray() + ['jeton' => $jeton]], 201);
    }

    public function revoquerCle(int $id): JsonResponse
    {
        Gate::authorize('gerer-cabinet');
        CleIntegration::duDossier($this->contexte->entreprise()->id)->findOrFail($id)->update(['revoquee_le' => now()]);

        return response()->json(null, 204);
    }

    /* ---------------------------------------------------------------- API externe */

    /** POST /api/v1/integration/pieces (clé d'API) : réception d'un lot de pièces (500 au plus). */
    public function recevoirApi(Request $request): JsonResponse
    {
        $request->validate(['pieces' => ['required', 'array', 'min:1', 'max:500']]);
        /** @var Entreprise $entreprise */
        $entreprise = $request->attributes->get('entreprise_integration');

        return response()->json(['data' => $this->reception->recevoir($entreprise, array_values((array) $request->input('pieces')), 'api')], 201);
    }

    /* ---------------------------------------------------------------- Outils */

    /** HT + TVA + taxes + timbre − retenue − escompte = TTC (à 10 millimes près). */
    private function totalCoherent(PieceExterne $p): bool
    {
        $m = fn (string $k) => Montant::de((string) ($p->montants[$k] ?? '0'));
        $somme = BigDecimal::zero();
        foreach (['ht_19', 'ht_13', 'ht_7', 'ht_0', 'tva_19', 'tva_13', 'tva_7', 'taxe_forfaitaire', 'fodec', 'timbre', 'taxe_consommation', 'taxe_sejour'] as $k) {
            $somme = $somme->plus($m($k));
        }
        $somme = $somme->minus($m('retenue'))->minus($m('escompte'));

        return $somme->minus($m('ttc'))->abs()->isLessThanOrEqualTo(BigDecimal::of(IntegrationParDefaut::TOLERANCE_EQUILIBRAGE));
    }
}
