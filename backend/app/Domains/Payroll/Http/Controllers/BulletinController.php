<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Core\Models\User;
use App\Domains\Core\Support\ComptableContext;
use App\Domains\Payroll\Actions\CalculerBulletin;
use App\Domains\Payroll\Actions\ValiderBulletins;
use App\Domains\Payroll\Models\BulletinPaie;
use App\Domains\Payroll\Models\OperandePaie;
use App\Domains\Payroll\Models\Salarie;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Calcul de la paie d'un mois : liste des salariés et de leurs bulletins, saisie des éléments
 * variables, calcul, validation, fiche de paie PDF.
 */
class BulletinController
{
    public function __construct(private readonly ComptableContext $contexte) {}

    /** Salariés présents sur le mois, avec leur bulletin éventuel et les éléments saisissables. */
    public function index(Request $request): JsonResponse
    {
        ['annee' => $annee, 'mois' => $mois] = $this->periode($request);
        $fin = Carbon::create($annee, $mois, 1)->endOfMonth();

        $salaries = Salarie::duDossier($this->entreprise())
            ->whereDate('date_embauche', '<=', $fin->toDateString())
            ->where(fn ($q) => $q->whereNull('date_sortie')->orWhereDate('date_sortie', '>=', $fin->copy()->startOfMonth()->toDateString()))
            ->orderBy('matricule')->get();

        $bulletins = BulletinPaie::duDossier($this->entreprise())->where('annee', $annee)->where('mois', $mois)->get()->keyBy('salarie_id');

        return response()->json([
            'data' => $salaries->map(fn (Salarie $s) => [
                'salarie' => $s->only('id', 'matricule', 'nom', 'prenom', 'fonction', 'type_paie', 'salaire_base', 'actif'),
                'bulletin' => ($b = $bulletins->get($s->id)) ? $this->resume($b) : null,
            ])->values(),
            // Éléments variables proposés à la saisie (opérandes de type « saisie »)
            'elements' => OperandePaie::duDossier($this->entreprise())->where('type', 'saisie')->orderBy('code')->get(['code', 'libelle', 'definition'])
                ->map(fn (OperandePaie $o) => ['code' => $o->code, 'libelle' => $o->libelle, 'defaut' => $o->definition['defaut'] ?? '0'])->values(),
        ]);
    }

    /** Calcule les bulletins du mois (tous les salariés présents, ou ceux demandés). */
    public function calculer(Request $request, CalculerBulletin $action): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        ['annee' => $annee, 'mois' => $mois] = $this->periode($request);
        $d = $request->validate([
            'salarie_ids' => ['nullable', 'array'],
            'salarie_ids.*' => ['integer'],
            'elements' => ['nullable', 'array'],          // { salarie_id: { CODE: valeur } }
            'elements.*' => ['array'],
            'elements.*.*' => ['nullable', 'regex:/^-?\d+([.,]\d+)?$/'],
        ]);

        $fin = Carbon::create($annee, $mois, 1)->endOfMonth();
        $salaries = Salarie::duDossier($this->entreprise())
            ->when($d['salarie_ids'] ?? null, fn ($q, $ids) => $q->whereIn('id', $ids))
            ->whereDate('date_embauche', '<=', $fin->toDateString())
            ->where(fn ($q) => $q->whereNull('date_sortie')->orWhereDate('date_sortie', '>=', $fin->copy()->startOfMonth()->toDateString()))
            ->get();

        $calcules = 0;
        $erreurs = [];
        foreach ($salaries as $s) {
            $existant = BulletinPaie::where('salarie_id', $s->id)->where('annee', $annee)->where('mois', $mois)->value('statut');
            if ($existant === 'valide') {
                continue;
            }
            try {
                $action->executer($s, $annee, $mois, isset($d['elements'][$s->id]) ? $d['elements'][$s->id] : null, $this->utilisateur($request)->id);
                $calcules++;
            } catch (ValidationException $e) {
                $erreurs[] = ['salarie_id' => $s->id, 'message' => collect($e->errors())->flatten()->first()];
            }
        }

        return response()->json(['data' => ['calcules' => $calcules, 'erreurs' => $erreurs]]);
    }

    public function show(int $id): JsonResponse
    {
        $b = $this->trouver($id)->load(['lignes', 'salarie']);

        return response()->json(['data' => $this->resume($b) + [
            'salarie' => $b->salarie?->only('id', 'matricule', 'nom', 'prenom', 'fonction', 'qualification', 'cin', 'matricule_cnss', 'date_embauche', 'regime', 'chef_famille', 'enfants_charge', 'salaire_base'),
            'elements' => $b->elements ?? (object) [],
            'lignes' => $b->lignes,
            'trace' => $b->trace ?? (object) [],
        ]]);
    }

    /** Met à jour les éléments variables d'un bulletin et le recalcule. */
    public function elements(Request $request, int $id, CalculerBulletin $action): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $b = $this->trouver($id);
        $d = $request->validate(['elements' => ['present', 'array'], 'elements.*' => ['nullable', 'regex:/^-?\d+([.,]\d+)?$/']]);
        $salarie = Salarie::withTrashed()->findOrFail($b->salarie_id);

        $action->executer($salarie, $b->annee, $b->mois, $d['elements'], $this->utilisateur($request)->id);

        return $this->show($id);
    }

    public function valider(Request $request, ValiderBulletins $action): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $ids = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer']])['ids'];

        return response()->json(['data' => ['valides' => $action->executer($this->entreprise(), array_map('intval', $ids))]]);
    }

    public function destroy(int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $b = $this->trouver($id);
        if ($b->estValide()) {
            throw ValidationException::withMessages(['bulletin' => 'Un bulletin validé ne peut pas être supprimé.']);
        }
        $b->delete();

        return response()->json(null, 204);
    }

    /** Fiche de paie PDF. */
    public function pdf(int $id): Response
    {
        $b = $this->trouver($id)->load(['lignes', 'salarie']);
        $entreprise = $this->contexte->entreprise();
        $nom = sprintf('bulletin-%s-%04d-%02d.pdf', $b->salarie->matricule, $b->annee, $b->mois);

        return Pdf::loadView('exports.bulletin-paie', ['b' => $b, 'entreprise' => $entreprise])->setPaper('a4')->download($nom);
    }

    /** @return array<string, mixed> */
    private function resume(BulletinPaie $b): array
    {
        return $b->only('id', 'salarie_id', 'annee', 'mois', 'statut', 'brut', 'cot_sal', 'cot_pat', 'imposable', 'net') + [
            'irpp' => $b->montants['IRPP'] ?? '0.000',
            'css' => $b->montants['CSS'] ?? '0.000',
            'valide_le' => $b->valide_le?->toIso8601String(),
        ];
    }

    /** @return array{annee: int, mois: int} */
    private function periode(Request $request): array
    {
        $p = $request->validate(['annee' => ['required', 'integer', 'min:2000', 'max:2100'], 'mois' => ['required', 'integer', 'min:1', 'max:12']]);

        return ['annee' => (int) $p['annee'], 'mois' => (int) $p['mois']];
    }

    private function trouver(int $id): BulletinPaie
    {
        return BulletinPaie::duDossier($this->entreprise())->findOrFail($id);
    }

    private function entreprise(): int
    {
        return $this->contexte->entreprise()->id;
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
