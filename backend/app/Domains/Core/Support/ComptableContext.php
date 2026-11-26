<?php

namespace App\Domains\Core\Support;

use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\Exercice;
use LogicException;

/**
 * Contexte comptable de la requête en cours (entreprise + exercice).
 * Renseigné par le middleware ResolveComptableContext à partir des en-têtes
 * X-Entreprise-Id / X-Exercice-Id. Enregistré en « scoped » dans le conteneur.
 */
final class ComptableContext
{
    private ?Entreprise $entreprise = null;

    private ?Exercice $exercice = null;

    public function definir(Entreprise $entreprise, ?Exercice $exercice): void
    {
        $this->entreprise = $entreprise;
        $this->exercice = $exercice;
    }

    public function aEntreprise(): bool
    {
        return $this->entreprise !== null;
    }

    public function estComplet(): bool
    {
        return $this->entreprise !== null && $this->exercice !== null;
    }

    public function entreprise(): Entreprise
    {
        return $this->entreprise ?? throw new LogicException('Aucune entreprise dans le contexte comptable.');
    }

    public function exercice(): Exercice
    {
        return $this->exercice ?? throw new LogicException('Aucun exercice dans le contexte comptable.');
    }

    public function entrepriseOuNull(): ?Entreprise
    {
        return $this->entreprise;
    }

    public function exerciceOuNull(): ?Exercice
    {
        return $this->exercice;
    }
}
