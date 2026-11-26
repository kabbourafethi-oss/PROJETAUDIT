<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Core\Support\ComptableContext;
use App\Domains\Payroll\Models\ModeleBulletin;
use App\Domains\Payroll\Models\Salarie;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Modèles de bulletin (sélection de rubriques) du dossier.
 */
class ModeleBulletinController
{
    public function __construct(private readonly ComptableContext $contexte) {}

    public function index(): JsonResponse
    {
        $modeles = ModeleBulletin::duDossier($this->entreprise())
            ->with('rubriques:id,code,libelle,ordre')
            ->withCount(['rubriques'])
            ->orderBy('code')->get()
            ->map(fn (ModeleBulletin $m) => $m->only('id', 'code', 'libelle', 'rubriques_count') + [
                'rubrique_ids' => $m->rubriques->pluck('id')->all(),
                'salaries_count' => Salarie::where('modele_bulletin_id', $m->id)->count(),
            ]);

        return response()->json(['data' => $modeles]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $d = $this->valider($request, null);

        $modele = DB::transaction(function () use ($d) {
            $m = ModeleBulletin::create(['entreprise_id' => $this->entreprise(), 'code' => $d['code'], 'libelle' => $d['libelle']]);
            $m->rubriques()->sync($d['rubrique_ids']);

            return $m;
        });

        return response()->json(['data' => $modele->only('id', 'code', 'libelle')], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $modele = ModeleBulletin::duDossier($this->entreprise())->findOrFail($id);
        $d = $this->valider($request, $modele);

        DB::transaction(function () use ($modele, $d) {
            $modele->update(['code' => $d['code'], 'libelle' => $d['libelle']]);
            $modele->rubriques()->sync($d['rubrique_ids']);
        });

        return response()->json(['data' => $modele->only('id', 'code', 'libelle')]);
    }

    public function destroy(int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $modele = ModeleBulletin::duDossier($this->entreprise())->findOrFail($id);
        if (Salarie::where('modele_bulletin_id', $modele->id)->exists()) {
            throw ValidationException::withMessages(['suppression' => 'Des salariés utilisent ce modèle de bulletin.']);
        }
        $modele->delete();

        return response()->json(null, 204);
    }

    /** @return array{code: string, libelle: string, rubrique_ids: list<int>} */
    private function valider(Request $request, ?ModeleBulletin $existant): array
    {
        /** @var array{code: string, libelle: string, rubrique_ids: list<int>} $d */
        $d = $request->validate([
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_]{1,20}$/', Rule::unique('modeles_bulletin', 'code')->where('entreprise_id', $this->entreprise())->ignore($existant?->id)],
            'libelle' => ['required', 'string', 'max:255'],
            'rubrique_ids' => ['required', 'array', 'min:1'],
            'rubrique_ids.*' => ['integer', Rule::exists('rubriques_paie', 'id')->where('entreprise_id', $this->entreprise())],
        ]);

        return $d;
    }

    private function entreprise(): int
    {
        return $this->contexte->entreprise()->id;
    }
}
