<?php

namespace App\Domains\Integration\Http\Controllers;

use App\Domains\Accounting\Actions\EnregistrerEcriture;
use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Core\Actions\CreerDossier;
use App\Domains\Core\Http\Requests\EntrepriseRequest;
use App\Domains\Core\Http\Resources\EntrepriseResource;
use App\Domains\Core\Models\Exercice;
use App\Domains\Core\Models\User;
use App\Support\Montant;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Constitution entreprise : assistant de création d'un dossier (identité, régime, capital, premier
 * exercice) qui passe, au brouillard, l'écriture de constitution :
 *   banque (532) capital libéré + associés (455) capital non libéré / capital social (101) ;
 *   frais de constitution éventuels : compte choisi (622 par défaut) / banque (532).
 */
class ConstitutionController
{
    public function store(EntrepriseRequest $request, CreerDossier $creerDossier, EnregistrerEcriture $enregistrer): JsonResponse
    {
        $extra = Validator::make($request->all(), [
            'capital' => ['required', 'decimal:0,3', 'gt:0'],
            'date_creation' => ['required', 'date'],
            'capital_libere' => ['required', 'decimal:0,3', 'min:0', 'lte:capital'],
            'frais_constitution' => ['nullable', 'decimal:0,3', 'min:0'],
            'compte_frais' => ['nullable', 'string', 'max:10'],
        ], [
            'capital_libere.lte' => 'Le capital libéré ne peut pas dépasser le capital souscrit.',
        ])->validate();

        /** @var User $user */
        $user = $request->user();
        /** @var array{code: string, date_debut: string, date_fin: string} $exerciceDonnees */
        $exerciceDonnees = $request->validated('exercice');

        $entreprise = DB::transaction(function () use ($request, $creerDossier, $enregistrer, $user, $exerciceDonnees, $extra) {
            $entreprise = $creerDossier->executer($user->cabinet, $request->attributsEntreprise(), $exerciceDonnees, true, array_map('intval', (array) $request->validated('collaborateurs', [])));
            $exercice = Exercice::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->firstOrFail();
            if ($extra['date_creation'] < $exercice->date_debut->toDateString() || $extra['date_creation'] > $exercice->date_fin->toDateString()) {
                throw ValidationException::withMessages(['date_creation' => 'La date de création doit être comprise dans le premier exercice.']);
            }

            $compte = fn (string $numero) => Compte::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('numero', $numero)->value('id')
                ?? throw ValidationException::withMessages(['compte_frais' => "Compte {$numero} absent du plan comptable du dossier."]);
            $capital = Montant::de((string) $extra['capital']);
            $libere = Montant::de((string) $extra['capital_libere']);
            $frais = Montant::de((string) ($extra['frais_constitution'] ?? '0'));

            $lignes = [['compte_id' => $compte('101'), 'debit' => '0', 'credit' => Montant::texte($capital), 'libelle' => 'Capital social souscrit']];
            if ($libere->isPositive()) {
                $lignes[] = ['compte_id' => $compte('532'), 'debit' => Montant::texte($libere), 'credit' => '0', 'libelle' => 'Libération du capital'];
            }
            if ($capital->isGreaterThan($libere)) {
                $lignes[] = ['compte_id' => $compte('455'), 'debit' => Montant::texte($capital->minus($libere)), 'credit' => '0', 'libelle' => 'Capital souscrit non libéré'];
            }
            if ($frais->isPositive()) {
                $lignes[] = ['compte_id' => $compte((string) ($extra['compte_frais'] ?? '') ?: '622'), 'debit' => Montant::texte($frais), 'credit' => '0', 'libelle' => 'Frais de constitution'];
                $lignes[] = ['compte_id' => $compte('532'), 'debit' => '0', 'credit' => Montant::texte($frais), 'libelle' => 'Paiement des frais de constitution'];
            }

            $journal = Journal::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('code', 'OD')->value('id')
                ?? Journal::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('type', 'od')->value('id')
                ?? throw ValidationException::withMessages(['exercice' => 'Aucun journal d’opérations diverses dans le dossier.']);
            $enregistrer->executer($exercice, [
                'journal_id' => $journal, 'date' => $extra['date_creation'], 'libelle' => 'Constitution de la société', 'reference' => 'CONSTITUTION',
                'lignes' => $lignes,
            ], null, SourceEcriture::Manuelle, $user->id);

            return $entreprise;
        });

        return (new EntrepriseResource($entreprise->load(['collaborateurs', 'exercices'])))->response()->setStatusCode(201);
    }
}
