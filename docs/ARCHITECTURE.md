# ComptaPro — Architecture (proposition v0.1, à valider)

> Étape 1 du plan : arborescence + schéma de données. Aucun code métier n'est écrit avant validation.
> Les points marqués **[À VALIDER]** sont des décisions à confirmer.

---

## 1. Arborescence

```
Projet ERP/
├── docker/                         # nginx.conf, php.ini, Dockerfile php-fpm
├── docker-compose.yml              # nginx, php-fpm, mysql, redis, minio, mailpit
├── .github/workflows/ci.yml        # pint, larastan, pest, oxlint, vitest, build
├── docs/
│   ├── ARCHITECTURE.md
│   └── SEEDS_A_VERIFIER.md         # taux/barèmes de seed à faire valider par un expert-comptable
│
├── backend/                        # Laravel
│   ├── app/
│   │   ├── Domains/
│   │   │   ├── Core/               # Cabinet, User, Entreprise, Exercice, Periode, référentiels, tenancy
│   │   │   │   ├── Models/  Enums/  Actions/  Services/  Policies/
│   │   │   │   ├── Http/Controllers/  Http/Requests/  Http/Resources/
│   │   │   │   ├── Scopes/CabinetScope.php
│   │   │   │   ├── Concerns/BelongsToCabinet.php, BelongsToDossier.php
│   │   │   │   └── Support/ComptableContext.php      # entreprise + exercice courants (singleton requête)
│   │   │   ├── Accounting/         # plan comptable, tiers, journaux, écritures, lettrage, modèles, taxes, états
│   │   │   │   ├── Models/ Enums/ Actions/ Services/ Policies/ Http/
│   │   │   │   ├── Services/Etats/  (Balance, GrandLivre, Bilan, Resultat, Flux…)
│   │   │   │   ├── Services/Lettrage/ (LettrageManuel, LettrageAuto, CodeLettrageGenerator)
│   │   │   │   └── Jobs/  (ImportEcrituresJob, GenererEtatPdfJob)
│   │   │   ├── Bank/               # comptes bancaires, formats, relevés, règles, rapprochement
│   │   │   ├── Documents/          # documents, OCR (OcrProviderInterface), envoi, portail
│   │   │   ├── Payroll/            # salariés, rubriques, moteur de calcul, bulletins, congés, états
│   │   │   ├── Tax/                # DM, déclaration employeur, liasse
│   │   │   ├── Assets/             # immobilisations, plans d'amortissement, dotations, cessions
│   │   │   ├── Integration/        # génération d'écritures externes, suivi d'erreurs, file de validation
│   │   │   ├── Control/            # contrôles de cohérence (une classe par contrôle)
│   │   │   └── Dashboard/          # agrégats + cache Redis + listeners d'invalidation
│   │   ├── Http/Middleware/ResolveComptableContext.php   # X-Entreprise-Id / X-Exercice-Id
│   │   ├── Support/Money.php       # wrapper brick/math, 3 décimales
│   │   └── Providers/
│   ├── database/
│   │   ├── migrations/             # préfixées par domaine
│   │   ├── factories/
│   │   └── seeders/  (Cabinet, Users, PlanComptableSce, TauxTaxes, ParametresPaie, Demo…)
│   ├── routes/api.php  →  routes/api/v1/{core,accounting,bank,…}.php
│   └── tests/
│       ├── Feature/{Domain}/…      # Pest
│       ├── Feature/Tenancy/        # tests de non-fuite inter-cabinets
│       └── Unit/{Domain}/…
│
└── frontend/                       # React + TS + Vite
    └── src/
        ├── app/                    # main.tsx, router.tsx, providers (Query, i18n, theme)
        ├── components/
        │   ├── ui/                 # shadcn/ui
        │   ├── layout/             # Sidebar, FloatingSubmenu, Topbar, ContextSelector, CommandPalette
        │   ├── data-table/         # TanStack Table générique (tri, filtres, vues, export)
        │   └── money/              # <Amount/>, <MoneyInput/> (3 décimales, espaces, rouge si < 0)
        ├── features/               # 1 dossier par module, miroir des Domains
        │   ├── auth/  dashboard/  config/  modeles/
        │   ├── accounting/ (saisie, import, lettrage, recherche, etats…)
        │   ├── bank/  documents/  payroll/  tax/  assets/  integration/  control/  profile/
        │   └── <feature>/{api.ts, hooks.ts, schemas.ts (zod), pages/, components/}
        ├── stores/                 # zustand : contextStore (entreprise/exercice), uiStore
        ├── lib/                    # axios (en-têtes de contexte, CSRF Sanctum), money, dates, raccourcis
        ├── i18n/{fr,ar,en}/
        └── tests/                  # vitest ; e2e/ (playwright) à la racine frontend
```

---

## 2. Schéma de données (ERD Mermaid, découpé par domaine)

Conventions : toutes les tables métier ont `id`, `cabinet_id`, `timestamps` ; les référentiels ont `deleted_at`.
Montants : `DECIMAL(15,3)`. Taux : `DECIMAL(9,6)`.

### 2.1 Core / tenancy

```mermaid
erDiagram
    CABINETS ||--o{ USERS : emploie
    CABINETS ||--o{ ENTREPRISES : gere
    ENTREPRISES ||--o{ EXERCICES : a
    EXERCICES ||--o{ PERIODES : decoupe
    EXERCICES |o--o| EXERCICES : precedent
    USERS }o--o{ ENTREPRISES : "entreprise_user"
    ENTREPRISES }o--|| FORMES_JURIDIQUES : forme
    ENTREPRISES }o--|| ACTIVITES : activite
    ENTREPRISES }o--o| CONVENTIONS_COLLECTIVES : convention
    USERS }o--o| PROFILS : profil

    CABINETS { bigint id string nom string matricule_fiscal json parametres }
    USERS { bigint id bigint cabinet_id string email string statut timestamp dernier_login string two_factor_secret }
    ENTREPRISES { bigint id bigint cabinet_id string raison_sociale string matricule_fiscal string rne string regime_fiscal bool assujetti_tva decimal capital bigint responsable_id string statut }
    EXERCICES { bigint id bigint entreprise_id string code date date_debut date date_fin string statut bigint exercice_precedent_id }
    PERIODES { bigint id bigint exercice_id tinyint mois string statut }
    PROFILS { bigint id bigint cabinet_id string nom json matrice_permissions }
```

### 2.2 Comptabilité générale

```mermaid
erDiagram
    ENTREPRISES ||--o{ PLAN_COMPTABLE : possede
    ENTREPRISES ||--o{ TIERS : possede
    ENTREPRISES ||--o{ JOURNAUX : possede
    FAMILLES_JOURNAUX ||--o{ JOURNAUX : regroupe
    JOURNAUX ||--o{ ECRITURES : contient
    EXERCICES ||--o{ ECRITURES : porte
    ECRITURES ||--|{ LIGNES_ECRITURE : detaille
    PLAN_COMPTABLE ||--o{ LIGNES_ECRITURE : impute
    TIERS |o--o{ LIGNES_ECRITURE : concerne
    LETTRAGES |o--o{ LIGNES_ECRITURE : lettre
    PLAN_COMPTABLE ||--o{ LETTRAGES : sur
    TAUX_TAXES |o--o{ LIGNES_ECRITURE : code_tva
    FLUX_TRESORERIE |o--o{ LIGNES_ECRITURE : code_flux
    DOCUMENTS |o--o| ECRITURES : justifie
    MODELES_ECRITURE ||--|{ LIGNES_MODELE_ECRITURE : genere
    TIERS }o--|| PLAN_COMPTABLE : compte_collectif

    PLAN_COMPTABLE { bigint id bigint entreprise_id string numero string libelle tinyint classe string type bool lettrable string sens bigint collectif_id bool actif }
    TIERS { bigint id bigint entreprise_id string type string code string nom string matricule_fiscal bigint compte_id }
    JOURNAUX { bigint id bigint entreprise_id string code string type bigint contrepartie_id }
    ECRITURES { bigint id bigint entreprise_id bigint exercice_id bigint journal_id int numero_piece date date string libelle string statut string source bigint document_id bigint validated_by }
    LIGNES_ECRITURE { bigint id bigint ecriture_id bigint compte_id bigint tiers_id decimal debit decimal credit date echeance bigint taux_taxe_id bigint flux_id bigint lettrage_id bigint rapprochement_id json analytique }
    LETTRAGES { bigint id bigint compte_id string code string type date date }
    TAUX_TAXES { bigint id bigint cabinet_id string code string type decimal taux bigint compte_id date effet_debut date effet_fin }
```

Les tables `modele_*` (bloc « Modèle configuration ») sont rattachées au **cabinet**. À la création d'un dossier, elles sont **copiées** vers les tables rattachées à l'entreprise (plan comptable, journaux, etc.).

### 2.3 Banque, documents, intégrations

```mermaid
erDiagram
    ENTREPRISES ||--o{ COMPTES_BANCAIRES : a
    COMPTES_BANCAIRES }o--|| PLAN_COMPTABLE : lie
    FORMATS_RELEVES ||--o{ RELEVES : parse
    COMPTES_BANCAIRES ||--o{ RELEVES : recoit
    RELEVES ||--|{ LIGNES_RELEVE : contient
    LIGNES_RELEVE |o--o| RAPPROCHEMENTS : rapproche
    RAPPROCHEMENTS ||--o{ LIGNES_ECRITURE : couvre
    REGLES_AFFECTATION |o--o{ LIGNES_RELEVE : propose
    ENTREPRISES ||--o{ DOCUMENTS : recoit
    TYPES_DOCUMENTS ||--o{ DOCUMENTS : type
    IMPORTS ||--o{ IMPORT_ERREURS : journalise

    LIGNES_RELEVE { bigint id bigint releve_id date date string libelle decimal debit decimal credit string statut string hash_doublon }
    DOCUMENTS { bigint id bigint entreprise_id string chemin string statut string envoye_par json donnees_ocr bigint ecriture_id }
    REGLES_AFFECTATION { bigint id bigint entreprise_id string motif string mode bigint compte_id bigint tiers_id bigint journal_id }
```

### 2.4 Paie

```mermaid
erDiagram
    ENTREPRISES ||--o{ SALARIES : emploie
    PARAMETRES_PAIE }o--|| CABINETS : "par date effet"
    RUBRIQUES_PAIE ||--o{ LIGNES_BULLETIN : calcule
    MODELES_BULLETIN }o--o{ RUBRIQUES_PAIE : ordonne
    PERIODES_PAIE ||--o{ BULLETINS : produit
    SALARIES ||--o{ BULLETINS : recoit
    BULLETINS ||--|{ LIGNES_BULLETIN : detaille
    SALARIES ||--o{ CONGES : acquiert
    SALARIES ||--o{ POINTAGES : pointe
    CONVENTIONS_COLLECTIVES ||--o{ GRILLES_SALARIALES : definit

    RUBRIQUES_PAIE { bigint id string code string type string formule bool soumis_cnss bool imposable bigint compte_id int ordre }
    PARAMETRES_PAIE { bigint id string cle json valeur date effet_debut date effet_fin }
```

### 2.5 Fiscal, immobilisations, transverses

```mermaid
erDiagram
    ENTREPRISES ||--o{ DECLARATIONS_MENSUELLES : depose
    DECLARATIONS_MENSUELLES ||--|{ LIGNES_DM : detaille
    EXERCICES ||--o| LIASSES_FISCALES : produit
    EXERCICES ||--o| DECLARATIONS_EMPLOYEUR : produit
    FAMILLES_IMMOBILISATION ||--o{ IMMOBILISATIONS : classe
    IMMOBILISATIONS ||--o{ DOTATIONS : amortit
    DOTATIONS |o--o| ECRITURES : genere
    CONTROLES ||--o{ RESULTATS_CONTROLE : produit
    ENTREPRISES ||--o{ TACHES : concerne
```

### 2.6 Index principaux
- `ecritures (entreprise_id, exercice_id, date)`, `ecritures (journal_id, exercice_id, numero_piece)` UNIQUE
- `lignes_ecriture (compte_id, lettrage_id)`, `lignes_ecriture (ecriture_id)`
- `documents (entreprise_id, statut)`, `lignes_releve (releve_id, statut)`, `lignes_releve (hash_doublon)`
- `plan_comptable (entreprise_id, numero)` UNIQUE

---

## 3. Décisions transverses

| Sujet | Choix |
|---|---|
| Tenancy | base unique, `CabinetScope` global + Policies + middleware de contexte |
| Montants | `DECIMAL(15,3)` + `brick/math` ; jamais de float, ni en PHP ni en JS (montants en string côté API) |
| Paramètres fiscaux/sociaux | tables avec `effet_debut/effet_fin`, aucune constante dans le code |
| Immutabilité | écriture `validee` → plus d'update/delete (Policy + observer) ; correction par contrepassation |
| Audit | spatie/activitylog sur tous les modèles métier |
| États lourds | job en file d'attente + notification « prêt à télécharger » |
| API | `/api/v1`, Resources paginées, erreurs 422 normalisées |
