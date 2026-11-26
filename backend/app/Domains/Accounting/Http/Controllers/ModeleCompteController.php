<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Models\ModeleCompte;
use App\Domains\Core\Http\Controllers\ReferentielController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** @extends ReferentielController<ModeleCompte> */
class ModeleCompteController extends ReferentielController
{
    use ReglesCompte;

    protected array $recherche = ['numero', 'libelle'];

    protected array $tris = ['numero', 'libelle', 'classe'];

    protected array $filtres = ['classe', 'type'];

    protected function modele(): string
    {
        return ModeleCompte::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        return $this->reglesCompte($this->unique('modeles_comptes', 'numero', $existant));
    }

    protected function preparer(array $donnees, ?Model $existant): array
    {
        return $this->completerCompte($donnees);
    }
}
