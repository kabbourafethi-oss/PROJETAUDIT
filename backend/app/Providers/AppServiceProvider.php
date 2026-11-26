<?php

namespace App\Providers;

use App\Domains\Control\Listeners\SuiviErreurs;
use App\Domains\Core\Enums\RoleCabinet;
use App\Domains\Core\Models\User;
use App\Domains\Core\Support\ComptableContext;
use App\Domains\Dashboard\Listeners\InvaliderCacheDashboard;
use App\Domains\Documents\Actions\SynchroniserStatutDocument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Un contexte comptable par requête (ou par job).
        $this->app->scoped(ComptableContext::class);
    }

    public function boot(): void
    {
        // Détecte en dev les accès lazy-load (N+1) et les attributs non remplissables.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Cache des indicateurs du tableau de bord : invalidé par les événements métier
        InvaliderCacheDashboard::enregistrer();

        // Statut des documents comptables suivant les écritures qui les citent
        SynchroniserStatutDocument::enregistrer();

        // Suivi des erreurs : échecs des traitements automatiques (imports…)
        SuiviErreurs::enregistrer();

        // Droits provisoires par rôle ; remplacés par la matrice de profils (écran « Profile »).
        Gate::define('gerer-cabinet', fn (User $user) => $user->hasAnyRole([
            RoleCabinet::AdminCabinet->value,
            RoleCabinet::ExpertComptable->value,
        ]));

        Gate::define('ecrire-dossier', fn (User $user) => $user->hasAnyRole([
            RoleCabinet::AdminCabinet->value,
            RoleCabinet::ExpertComptable->value,
            RoleCabinet::Collaborateur->value,
            RoleCabinet::AssistantPaie->value,
        ]));
    }
}
