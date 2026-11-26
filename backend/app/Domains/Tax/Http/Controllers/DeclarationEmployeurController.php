<?php

namespace App\Domains\Tax\Http\Controllers;

use App\Domains\Core\Support\ComptableContext;
use App\Domains\Tax\Actions\GererDeclarationEmployeur;
use App\Domains\Tax\Data\CodesDeclarationEmployeur;
use App\Domains\Tax\Models\DeclarationEmployeur;
use App\Domains\Tax\Models\LigneDeclarationEmployeur;
use App\Support\Export\Exporteur;
use App\Support\Export\Tableau;
use App\Support\Montant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Déclaration employeur : génération depuis la paie et les retenues, lignes manuelles,
 * récapitulatif, contrôle avec les DM, clôture, dépôt et exports.
 */
class DeclarationEmployeurController
{
    public function __construct(
        private readonly ComptableContext $contexte,
        private readonly GererDeclarationEmployeur $gestion,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $annee = $this->annee($request);
        $d = DeclarationEmployeur::duDossier($this->contexte->entreprise()->id)->where('annee', $annee)->first();

        return response()->json(['data' => $d === null ? ['annee' => $annee, 'declaration' => null] + $this->references() : $this->detail($d)]);
    }

    public function generer(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        try {
            $d = $this->gestion->generer($this->contexte->entreprise(), $this->annee($request));
        } catch (LogicException $e) {
            throw ValidationException::withMessages(['declaration' => $e->getMessage()]);
        }

        return response()->json(['data' => $this->detail($d)]);
    }

    public function action(int $id, string $action): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $d = $this->trouver($id);
        match ($action) {
            'cloturer' => $this->gestion->cloturer($d),
            'rouvrir' => $this->gestion->rouvrir($d),
            default => abort(404),
        };

        return response()->json(['data' => $this->detail($d->refresh())]);
    }

    public function deposer(Request $request, int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $d = $this->trouver($id);
        $d->update($request->validate(['deposee_le' => ['nullable', 'date'], 'reference_depot' => ['nullable', 'string', 'max:50']]));

        return response()->json(['data' => $this->detail($d)]);
    }

    /** Ajoute (ou modifie) une ligne manuelle. */
    public function enregistrerLigne(Request $request, int $id, ?int $ligne = null): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $d = $this->modifiable($id);
        $donnees = $request->validate([
            'code' => ['required', Rule::in(array_keys(CodesDeclarationEmployeur::CODES))],
            'nature_personne' => ['required', Rule::in(array_keys(CodesDeclarationEmployeur::NATURES))],
            'type_identifiant' => ['nullable', Rule::in(array_keys(CodesDeclarationEmployeur::TYPES_IDENTIFIANT))],
            'identifiant' => ['nullable', 'string', 'max:30'],
            'beneficiaire' => ['required', 'string', 'max:255'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'situation_familiale' => ['nullable', 'string', 'max:20'],
            'enfants' => ['nullable', 'integer', 'min:0', 'max:30'],
            'emploi' => ['nullable', 'string', 'max:255'],
            'taux' => ['nullable', 'numeric', 'between:0,100'],
            'assiette' => ['required', 'numeric', 'min:0'],
            'retenue' => ['required', 'numeric', 'min:0'],
            'css' => ['nullable', 'numeric', 'min:0'],
            'net_servi' => ['nullable', 'numeric'],
        ]);
        $donnees['css'] = Montant::texte(Montant::de((string) ($donnees['css'] ?? 0)));
        $donnees['net_servi'] ??= Montant::texte(Montant::de((string) $donnees['assiette'])->minus(Montant::de((string) $donnees['retenue']))->minus(Montant::de($donnees['css'])));
        $donnees['manuelle'] = true;
        $donnees['annexe'] = CodesDeclarationEmployeur::annexe($donnees['code']);

        if ($ligne !== null) {
            $d->lignes()->where('manuelle', true)->findOrFail($ligne)->update($donnees);
        } else {
            $d->lignes()->create($donnees);
        }
        $this->gestion->numeroter($d);

        return response()->json(['data' => $this->detail($d)]);
    }

    public function supprimerLigne(int $id, int $ligne): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $d = $this->modifiable($id);
        $d->lignes()->where('manuelle', true)->findOrFail($ligne)->delete();
        $this->gestion->numeroter($d);

        return response()->json(['data' => $this->detail($d)]);
    }

    public function export(Request $request, int $id, Exporteur $exporteur): Response
    {
        $request->validate(['format' => ['required', Rule::in(['xlsx', 'pdf'])], 'annexe' => ['nullable', 'integer']]);
        $d = $this->trouver($id);
        $raison = $this->contexte->entreprise()->raison_sociale;

        if ($annexe = $request->integer('annexe')) {
            $lignes = $d->lignes()->where('annexe', $annexe)->get()->map(fn (LigneDeclarationEmployeur $l) => [
                'ordre' => $l->ordre, 'code' => $l->code, 'nature' => CodesDeclarationEmployeur::NATURES[$l->nature_personne] ?? $l->nature_personne, 'identifiant' => $l->identifiant, 'beneficiaire' => $l->beneficiaire, 'adresse' => $l->adresse,
                'taux' => $l->taux === null ? null : rtrim(rtrim((string) $l->taux, '0'), '.'),
                'assiette' => $l->assiette, 'retenue' => $l->retenue, 'css' => $l->css, 'net_servi' => $l->net_servi,
            ])->all();
            $colonnes = [
                ['cle' => 'ordre', 'libelle' => 'Ordre'], ['cle' => 'code', 'libelle' => 'Code'], ['cle' => 'nature', 'libelle' => 'Nature'], ['cle' => 'identifiant', 'libelle' => 'Identifiant'], ['cle' => 'beneficiaire', 'libelle' => 'Bénéficiaire'],
                ['cle' => 'adresse', 'libelle' => 'Adresse'], ['cle' => 'taux', 'libelle' => 'Taux %'],
                ['cle' => 'assiette', 'libelle' => $annexe === 1 ? 'Revenu imposable' : 'Montant brut', 'type' => 'montant'],
                ['cle' => 'retenue', 'libelle' => 'Retenue', 'type' => 'montant'],
                ...($annexe === 1 ? [['cle' => 'css', 'libelle' => 'CSS', 'type' => 'montant']] : []),
                ['cle' => 'net_servi', 'libelle' => 'Net servi', 'type' => 'montant'],
            ];
            $titre = CodesDeclarationEmployeur::ANNEXES[$annexe] ?? "Annexe {$annexe}";
        } else {
            $lignes = array_map(fn ($r) => ['annexe' => $r['annexe']] + $r, $this->gestion->recapitulatif($d));
            $colonnes = [
                ['cle' => 'annexe', 'libelle' => 'Annexe'], ['cle' => 'code', 'libelle' => 'Code'], ['cle' => 'libelle', 'libelle' => 'Libellé'], ['cle' => 'taux', 'libelle' => 'Taux %'],
                ['cle' => 'beneficiaires', 'libelle' => 'Bénéficiaires'], ['cle' => 'assiette', 'libelle' => 'Assiette', 'type' => 'montant'],
                ['cle' => 'retenue', 'libelle' => 'Retenue', 'type' => 'montant'], ['cle' => 'css', 'libelle' => 'CSS', 'type' => 'montant'],
                ['cle' => 'net_servi', 'libelle' => 'Net servi', 'type' => 'montant'],
            ];
            $titre = 'Déclaration employeur — récapitulatif';
        }

        return $exporteur->telecharger(new Tableau($titre, "{$raison} — année {$d->annee}", $colonnes, $lignes, null, true), (string) $request->input('format'));
    }

    /** @return array<string, mixed> */
    private function detail(DeclarationEmployeur $d): array
    {
        return [
            'annee' => $d->annee,
            'declaration' => $d->only('id', 'annee', 'statut', 'cloturee_le', 'deposee_le', 'reference_depot', 'updated_at'),
            'lignes' => $d->lignes()->get(),
            'recapitulatif' => $this->gestion->recapitulatif($d),
            'controles' => $this->gestion->controles($d),
        ] + $this->references();
    }

    /**
     * Nomenclature : annexes, codes de nature (libellé, taux PP / PM), natures et types d'identifiant.
     *
     * @return array<string, mixed>
     */
    private function references(): array
    {
        return [
            'annexes' => CodesDeclarationEmployeur::ANNEXES,
            'codes' => collect(CodesDeclarationEmployeur::CODES)->map(fn ($c, $code) => [
                'code' => $code, 'annexe' => CodesDeclarationEmployeur::annexe($code), 'libelle' => $c[0], 'taux_pp' => $c[1], 'taux_pm' => $c[2],
            ])->values()->all(),
            'natures' => CodesDeclarationEmployeur::NATURES,
            'types_identifiant' => CodesDeclarationEmployeur::TYPES_IDENTIFIANT,
        ];
    }

    private function trouver(int $id): DeclarationEmployeur
    {
        return DeclarationEmployeur::duDossier($this->contexte->entreprise()->id)->findOrFail($id);
    }

    private function modifiable(int $id): DeclarationEmployeur
    {
        $d = $this->trouver($id);
        if ($d->statut === 'cloturee') {
            throw ValidationException::withMessages(['declaration' => 'La déclaration est clôturée : rouvrez-la pour la modifier.']);
        }

        return $d;
    }

    private function annee(Request $request): int
    {
        return (int) $request->validate(['annee' => ['required', 'integer', 'between:2000,2100']])['annee'];
    }
}
