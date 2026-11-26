<?php

namespace App\Domains\Accounting\Jobs;

use App\Domains\Accounting\Models\Import;
use App\Domains\Accounting\Services\ImportEcritures;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Exécute un import d'écritures en file d'attente.
 * Le job n'a pas d'utilisateur connecté : toutes les requêtes filtrent explicitement par dossier.
 */
class ImporterEcrituresJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $importId) {}

    public function handle(ImportEcritures $service): void
    {
        $service->executer(Import::withoutGlobalScopes()->findOrFail($this->importId));
    }

    public function failed(?Throwable $e): void
    {
        Import::withoutGlobalScopes()->whereKey($this->importId)->update(['statut' => 'echec']);
    }
}
