<?php

namespace App\Domains\Dashboard\Http\Controllers;

use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Core\Models\User;
use App\Domains\Dashboard\Models\Annonce;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Annonces du cabinet : gestion (admin / expert) et affichage sur le tableau de bord.
 *
 * @extends ReferentielController<Annonce>
 */
class AnnonceController extends ReferentielController
{
    protected array $recherche = ['titre', 'contenu'];

    protected array $tris = ['debut', 'titre'];

    protected function modele(): string
    {
        return Annonce::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return [
            'titre' => ['required', 'string', 'max:255'],
            'contenu' => ['required', 'string', 'max:2000'],
            'lien' => ['nullable', 'url:https,http', 'max:255'],
            'libelle_lien' => ['nullable', 'string', 'max:60'],
            'affichage' => ['required', 'in:banniere,popup'],
            'debut' => ['required', 'date'],
            'fin' => ['nullable', 'date', 'after_or_equal:debut'],
            'actif' => ['boolean'],
        ];
    }

    /** Annonces à afficher à l'utilisateur connecté. */
    public function actives(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => Annonce::query()->visiblesPour($user)->orderByDesc('debut')->get()]);
    }

    /** « Ne plus afficher » (définitif) ou « Plus tard » (reportée de 7 jours). */
    public function masquer(Request $request, int $id): JsonResponse
    {
        $mode = $request->validate(['mode' => ['required', 'in:definitif,plus_tard']])['mode'];
        /** @var User $user */
        $user = $request->user();
        $annonce = Annonce::findOrFail($id);

        $annonce->masqueesPar()->syncWithoutDetaching([
            $user->id => ['masquee_jusqu_au' => $mode === 'plus_tard' ? now()->addDays(7) : null],
        ]);

        return response()->json(null, 204);
    }
}
