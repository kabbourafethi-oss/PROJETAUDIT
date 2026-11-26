<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Accounting\Models\LigneEcriture;
use App\Domains\Accounting\Models\Tiers;
use App\Domains\Core\Http\Controllers\ReferentielController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Plan comptable du dossier en cours.
 *
 * @extends ReferentielController<Compte>
 */
class CompteController extends ReferentielController
{
    use ReglesCompte;

    protected string $droitEcriture = 'ecrire-dossier';

    protected bool $parDossier = true;

    protected array $recherche = ['numero', 'libelle'];

    protected array $tris = ['numero', 'libelle', 'classe'];

    protected array $filtres = ['classe', 'type', 'collectif', 'lettrable', 'actif'];

    protected function modele(): string
    {
        return Compte::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return $this->reglesCompte($this->unique('plan_comptable', 'numero', $existant)) + [
            'actif' => ['boolean'],
        ];
    }

    protected function preparer(array $donnees, ?Model $existant): array
    {
        return $this->completerCompte($donnees);
    }

    protected function suppressionInterdite(Model $modele): ?string
    {
        if (LigneEcriture::where('compte_id', $modele->getKey())->exists()) {
            return 'Ce compte est mouvementé. Désactivez-le plutôt que de le supprimer.';
        }
        if (Tiers::where('compte_id', $modele->getKey())->exists()) {
            return 'Ce compte est rattaché à des tiers. Désactivez-le plutôt que de le supprimer.';
        }
        if (Journal::where('contrepartie_id', $modele->getKey())->exists()) {
            return "Ce compte est la contrepartie d'un journal.";
        }

        return null;
    }
}
