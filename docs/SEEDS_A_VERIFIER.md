# Valeurs de départ à faire vérifier par un expert-comptable

Ces valeurs sont créées automatiquement pour chaque nouveau cabinet
(`backend/app/Domains/Core/Data/ReferentielsParDefaut.php`). Elles sont **toutes modifiables
depuis l'interface** : rien n'est codé en dur dans les calculs.

Merci de cocher chaque ligne une fois vérifiée, ou d'indiquer la valeur correcte.

## 1. Plan comptable (modèle du cabinet)

Plan SCE (loi 96-112) **simplifié** : environ 100 comptes, à 3, 4 ou 5 chiffres.

| Point à vérifier | Valeur retenue | OK ? |
|---|---|---|
| Compte de résultat de l'exercice (affectation des à-nouveaux) | `128` | ☐ |
| Résultats reportés | `121` | ☐ |
| TVA déductible sur immobilisations / sur autres biens et services | `43661` / `43662` | ☐ |
| TVA collectée | `43667` | ☐ |
| Crédit de TVA à reporter | `43668` | ☐ |
| FODEC, droit de consommation | `4367` | ☐ |
| TFP, FOPROLOS, TCL, timbre | `437` | ☐ |
| Retenues à la source | `432` | ☐ |
| CNSS | `453` | ☐ |
| Banques / caisse | `532` / `541` | ☐ |
| Comptes collectifs (tiers obligatoire) | `401`, `404`, `411` | ☐ |
| Libellés et regroupements des classes 6 et 7 | voir fichier source | ☐ |

> Le cahier des charges mentionne « 445x » pour la TVA collectée (numérotation du PCG français).
> Le plan retenu suit la numérotation tunisienne 4366x. **À trancher.**

## 2. Taux de taxes (dates d'effet incluses)

| Code | Libellé | Valeur | Compte | Début d'effet | OK ? |
|---|---|---|---|---|---|
| TVA19 | TVA taux normal | 19 % | 43667 | 01/01/2018 | ☐ |
| TVA13 | TVA taux intermédiaire | 13 % | 43667 | 01/01/2018 | ☐ |
| TVA7 | TVA taux réduit | 7 % | 43667 | 01/01/2018 | ☐ |
| TVA0 | Exonéré | 0 % | — | 01/01/2018 | ☐ |
| FODEC | FODEC | 1 % | 4367 | 01/01/2018 | ☐ |
| TIMBRE | Droit de timbre sur factures | 1,000 DT | 437 | 01/01/2022 | ☐ |
| RS_HON | Retenue à la source – honoraires | 10 % | 432 | 01/01/2021 | ☐ |
| RS_LOY | Retenue à la source – loyers | 10 % | 432 | 01/01/2021 | ☐ |
| RS_MAR | Retenue à la source – marchés | 1,5 % | 432 | 01/01/2021 | ☐ |

> Les taux de retenue à la source ont été modifiés par plusieurs lois de finances. Il faut
> confirmer les taux et les dates d'effet en vigueur, puis ajouter les autres catégories de RS nécessaires.

## 3. Calcul des modèles d'écriture (à partir du TTC)

Implémenté dans `backend/app/Domains/Accounting/Services/GenerateurModele.php`.

| Étape | Formule retenue | OK ? |
|---|---|---|
| Base | TTC − timbre | ☐ |
| HT | base ÷ ((1 + FODEC) × (1 + TVA)) | ☐ |
| FODEC | HT × taux FODEC | ☐ |
| TVA | (HT + FODEC) × taux TVA, donc FODEC inclus dans l'assiette de TVA | ☐ |
| Arrondis | assiette au millime comme Kompta (l'art. 44-I prévoit le dinar supérieur : option « sup » disponible sur l'opérande ASSIETTE_CALC) ; IRPP et CSS mensuels au millime | ☐ |
| Retenue à la source | TTC × taux RS (assiette = TTC) | ☐ |
| Net à payer au fournisseur | TTC − RS | ☐ |

## 4. Échéancier fiscal du tableau de bord

Défini dans `backend/app/Domains/Dashboard/Services/ParametresCabinet.php`. Ces valeurs sont modifiables par le cabinet (`PUT /api/v1/dashboard/parametres`).

| Échéance | Date retenue | OK ? |
|---|---|---|
| Déclaration mensuelle (TVA, RS, TFP, FOPROLOS) | le 28 de chaque mois (personnes morales ; 15 pour les personnes physiques ?) | ☐ |
| Déclaration trimestrielle CNSS | le 15 janvier, avril, juillet et octobre | ☐ |
| Acomptes provisionnels | le 28 juin, septembre et décembre | ☐ |
| Déclaration d'employeur | le 28 février | ☐ |
| Déclaration annuelle de l'IS | le 25 mars | ☐ |

Le seuil d'alerte « sans relevé » est de 45 jours par défaut ; il se règle depuis le tableau de bord (icône ⚙).

## 5. Modèles d'états financiers SCE

Définis dans `backend/app/Domains/Core/Data/ModelesEtatsSce.php` et modifiables dans *Modèle configuration → Modèle bilan / état de résultat / flux*.

| Point à vérifier | Choix retenu | OK ? |
|---|---|---|
| Intitulés et ordre des rubriques (bilan, résultat, flux) | modèles SCE simplifiés | ☐ |
| Comptes de tiers à double sens (41, 40, 42 à 48) | classés à l'actif ou au passif selon le solde **du compte** (pas tiers par tiers) | ☐ |
| Reprises sur amortissements et provisions (78) | « Autres gains ordinaires » | ☐ |
| Produits divers ordinaires (73) | « Autres gains ordinaires » | ☐ |
| Subventions d'exploitation (74), production stockée (71), transferts de charges (79) | « Autres produits d'exploitation » | ☐ |
| Frais bancaires (627) | « Autres charges d'exploitation » | ☐ |
| Trésorerie (états des flux) | comptes 53, 54, 58 ; les comptes 50 à 52 sont classés en financement | ☐ |
| Compte de report du résultat dans les à-nouveaux | 128 | ☐ |
| Gabarit officiel du dépôt RNE | classeur générique (une feuille par état) — **à confirmer** | ☐ |

## 6. Immobilisations et amortissements

Fichiers : `backend/app/Domains/Assets/Services/PlanAmortissement.php`, `ParametresImmobilisations.php` et `ReferentielsParDefaut::famillesImmobilisation()`.

| Point à vérifier | Choix retenu | OK ? |
|---|---|---|
| Prorata linéaire la première année | **au jour** (jours d'utilisation ÷ jours de l'exercice) | ☐ |
| Prorata dégressif la première année | **au mois**, mois de mise en service inclus | ☐ |
| Coefficients dégressifs | 1,5 (3 à 4 ans), 2 (5 à 6 ans), 2,5 (plus de 6 ans) ; pas de dégressif en dessous de 3 ans | ☐ |
| Bascule dégressif → linéaire | dès que l'annuité linéaire sur la durée restante ≥ l'annuité dégressive | ☐ |
| Durées des familles par défaut | logiciels 3 ans, constructions 20, matériel industriel 10, transport 5, informatique 3, mobilier 10 | ☐ |
| Plus-value / moins-value de cession | comptes 731 / 634 (paramétrables) | ☐ |
| Amortissements soldés à la cession | cumul **théorique** du plan jusqu'à la date de cession | ☐ |

## 7. Règles de gestion

| Règle | Valeur retenue | OK ? |
|---|---|---|
| Durée maximale d'un exercice (premier exercice allongé) | 24 mois | ☐ |
| Format du matricule fiscal accepté | `1234567/A/M/000` ou `1234567X/A/M/000` | ☐ |
| Formes juridiques proposées | SARL, SUARL, SA, SNC, SCS, personne physique | ☐ |

## 8. Paie (phase 8a)

Fichiers : `backend/app/Domains/Payroll/Data/ParametragePaieParDefaut.php` (copié dans chaque dossier) et le moteur `Services/MoteurPaie.php`. Tout est modifiable dans *Paie → Paramétrage paie / Gestion Opérandes / Gestion Rubriques* ; une nouvelle loi de finances se saisit comme **nouvelle version datée** de l'opérande concerné.

| Point à vérifier | Valeur retenue | OK ? |
|---|---|---|
| CNSS régime général (salarial / patronal) | 9,18 % / 16,57 % jusqu'au 31/12/2024 ; **9,68 % / 17,07 % depuis le 01/01/2025** (paramétrage Kompta, opérande TAUX-CNSS-SAL-25) | ☐ |
| CNSS Karama / avant CIVP / CAVIS | 0 % / 1,5 % — 9,68 % / 1 % — 3 % / 6 % (taux sociaux de Kompta) | ☐ |
| Accident de travail (patronal, par dossier) | 0,4 % par défaut | ☐ |
| TFP (patronal) | 1 % (2 % selon l'activité) | ☐ |
| FOPROLOS (patronal) | 1 % | ☐ |
| Assiette CNSS, TFP, FOPROLOS, AT | salaire brut (gains soumis) | ☐ |
| Barème IRPP annuel | depuis 2025 : 0–5 000 : 0 % · 5–10 000 : 15 % · 10–20 000 : 25 % · 20–30 000 : 30 % · 30–40 000 : 33 % · 40–50 000 : 36 % · 50–70 000 : 38 % · > 70 000 : 40 % ; 2018-2024 : 0 % · 26 % · 28 % · 32 % · 35 % (tranches 5 000 / 20 000 / 30 000 / 50 000) | ☐ |
| Contribution sociale de solidarité | si l'assiette annuelle dépasse 5 000 DT : **0,5 % de toute l'assiette** depuis 2023, 1 % de 2018 à 2022 (paramétrage Kompta : TEST_CSS, CSS-2023, CSS ancien régime) | ☐ |
| Frais professionnels | 10 % du revenu après retenues sociales, plafond 2 000 DT par an (code IRPP, art. 26-I) | ☐ |
| Déductions familiales (art. 40) | chef de famille 300 ; 100 par enfant pour les 4 premiers, portés à 1 000 pour un étudiant sans bourse de moins de 25 ans ; 2 000 par enfant infirme quel que soit le rang ; parents à charge non pris en compte à la source (art. 53-III) | ☐ |
| Mode « IRPP mensuel » | imposable du mois × 12 → barème → ÷ 12 | ☐ |
| Mode « IRPP ajusté » | (imposable des mois validés + imposable du mois × mois restants) → barème ; IRPP du mois = (IRPP annuel − IRPP déjà retenu) ÷ mois restants | ☐ |
| Arrondis | assiette annuelle arrondie au **dinar supérieur** (art. 44-I) ; chaque rubrique au millime ; IRPP et CSS mensuels au millime après division par 12 (art. 53-I) | ☐ |
| Heures supplémentaires | taux horaire = salaire de base ÷ 173,33 h ; majorations 125 % et 175 % | ☐ |
| Retenue pour absence | salaire de base ÷ 26 jours × jours d'absence | ☐ |
| Indemnité de transport | non soumise (ni CNSS ni IRPP) | ☐ |

### Paie — phase 8b

| Point à vérifier | Valeur retenue | OK ? |
|---|---|---|
| Congés payés acquis | 1 jour par mois de présence commencé (paramètre « jours de congé par mois ») | ☐ |
| Jours ouvrés (congés, absences) | semaine de 6 jours, dimanche chômé (paramètre 5 ou 6 jours) ; jours fériés non déduits (**à ajouter**) | ☐ |
| Absences retenues sur salaire | « absence non payée » et « congé sans solde » validés ; maladie et absence autorisée payées | ☐ |
| Intégration comptable | gains → 640 ; charges patronales CNSS et AT → 647 / 453 ; TFP et FOPROLOS → 661 / 437 ; CNSS salariale → 453 ; IRPP et CSS → 432 ; avances → 421 ; net → 425 ; journal PAI, dernier jour du mois | ☐ |
| Déclaration CNSS | salaire brut par mois et par salarié ; **format de télédéclaration CNSS à fournir** (export Excel en attendant) | ☐ |
| Certificat de retenue IRPP / attestation de salaire | présentation libre, à rapprocher du **formulaire officiel** | ☐ |
| Conventions collectives | 10 conventions proposées, **grilles de salaires à saisir** | ☐ |

## 9. Déclaration mensuelle (phase 9a)

Fichier : `backend/app/Domains/Tax/Data/RubriquesDmParDefaut.php`, modifiable dans *Déclaration mensuelle → Configuration DM*.

| Point à vérifier | Valeur retenue | OK ? |
|---|---|---|
| Codes et taux des retenues | repris de Kompta : F1_1 salaires, F1_3 CSS, F1_4.1 / F1_4.2 loyers et commissions, F1_6 honoraires 5 %, F1_17.1 achats ≥ 1 000 DT 1 %, F1_17.2 0,5 %, F1_17.4 1,5 % | ☐ |
| Salaires et CSS (F1_1, F1_3), TFP, FOPROLOS | repris des bulletins validés du mois ; assiette = salaire brut | ☐ |
| TVA | collectée (43667) − déductible (43661, 43662) − crédit du mois précédent ; un solde négatif est reporté | ☐ |
| Rattachement des lignes de retenue (compte 432 commun) | taux de taxe de la ligne, sinon rubrique par défaut (F1_6), modifiable dans le Suivi DM | ☐ |
| Écritures prises en compte | écritures **validées** du mois, hors paie et hors écritures de liquidation DM | ☐ |
| Échéance et liquidation | écriture datée du 28 du mois suivant, journal OD, paiement par 532, crédit de TVA en 43668 | ☐ |
| Formulaire officiel et télédéclaration | **format du fichier de dépôt à fournir** (le PDF est un document de travail) | ☐ |

## 9b. Liasse fiscale et déclaration employeur

**Liasse fiscale** (`app/Domains/Tax/Data/LiasseFiscaleParDefaut.php`)

- Structure reprise de Kompta : codes F6001… à F6005…, libellés, types et rattachements. 481 lignes :
  - actif : 68 postes × brut / amortissements / net ;
  - passif : 53 lignes ;
  - résultat : 89 ;
  - flux, modèle autorisé : 27 ;
  - résultat fiscal : 108.
- Non repris pour l'instant :
  - le flux « modèle de référence » (F60040001…117), dont les codes recouvrent ceux du modèle autorisé ;
  - les lignes « N−1 » du passif (F60020054…106). ComptaPro les remplace par la colonne N−1 calculée sur l'exercice précédent.
- **À vérifier, ligne par ligne :**
  - les **plages de comptes** de chaque ligne COMPTE ;
  - les **formules** des rubriques, notamment :
    - F60020006, F60020008 et F60020053 ;
    - F60030076 et F60030085 ;
    - les totaux du résultat fiscal F60050045, F60050055, F60050061, F60050068, F60050080, F60050092, F60050098, F60050101 et F60050107.
- Lignes de comptes laissées vides, à paramétrer : F60030044, F60030048 à F60030052, F60030067, F60030068, F60030071, F60030074, F60030075, F60030079, F60030086 et F60030087.
- Flux (méthode indirecte) : la variation de chaque compte de bilan hors trésorerie (53, 54, 58) n'est comptée qu'une fois. Les ajustements de plus-values (F60040008) et de transferts de charges (F60040009) sont des saisies.
- Contrôles de cohérence :
  - actif net = passif ;
  - résultat du bilan = résultat net ;
  - variation de trésorerie = clôture − ouverture ;
  - résultat fiscal repris = résultat après modifications comptables + impôt ;
  - comptes à solde non nul non couverts.
- **Format e-liasse (XML) : non implémenté, en attente de la spécification officielle.**

**Déclaration employeur** (`app/Domains/Tax/Actions/GererDeclarationEmployeur.php`, nomenclature `app/Domains/Tax/Data/CodesDeclarationEmployeur.php`)

- Nomenclature reprise de Kompta (« nouveau cahier des charges ») :
  - codes de nature **A121 à A622** : l'annexe est donnée par le 2ᵉ caractère (A1xx = annexe I … A6xx = annexe VI), avec un taux par défaut personne physique / personne morale ;
  - récapitulatif **decemp01 à decemp49** avec le taux légal.
  - Les codes A7xx de la configuration Kompta (ancien récapitulatif) ne sont pas repris.
  - ⚠ Le taux de decemp29 vaut 10 % dans Kompta, alors qu'on attendrait 1 % : **à vérifier**.
- Rattachement des rubriques DM aux codes (`rubriques_dm.code_de`), **à vérifier** :
  - F1_1 → A121 ;
  - F1_3 → A123 ;
  - F1_4_1 et F1_4_2 → A213-0 ;
  - F1_6 → A214-1 (Kompta : honoraires au régime réel, 3 %, alors que la rubrique DM est à 5 %) ;
  - F1_17_1 → A513 ;
  - F1_17_2 et F1_17_4 → A514.
- Le récapitulatif de ComptaPro est établi par code A…. Le passage des codes A… aux lignes decemp n'est pas connu : il n'est pas fait.
- Annexe I (code A121, nature « salarié ») :
  - montant brut = cumul du « imposable » des bulletins validés ;
  - retenue = IRPP ;
  - RS CSS = rubrique de paie CSS ;
  - net servi = net à payer ;
  - situation familiale : chef de famille ou autre ; enfants et poste repris de la fiche salarié.
- Autres annexes :
  - montant brut = retenue × 100 ÷ taux de la rubrique ;
  - bénéficiaire = tiers de la ligne de retenue, sinon premier tiers de l'écriture ;
  - nature = personne morale si le tiers a un matricule fiscal, sinon personne physique (**à vérifier**).
- Contrôle par code avec les DM clôturées ; la CSS de l'annexe I est comparée sous A123.
- **Fichier « graver » de dépôt : non implémenté. Il faut le cahier des charges de la DGI** (Kompta signale un « nouveau cahier de charge »).

## 10a. Documents comptables

Fichiers :
- classeur : `backend/app/Domains/Documents/Data/DocumentsParDefaut.php`, modifiable dans *Comptabilité générale → Types de documents → Configuration classeur* ;
- lecture : `backend/app/Domains/Documents/Services/AnalyseurPiece.php` ;
- proposition d'écriture : `backend/app/Domains/Documents/Services/PropositionEcriture.php`.

| Point à vérifier | Valeur retenue | OK ? |
|---|---|---|
| Familles du classeur et journal proposé | Achat (ACH), Vente (VTE), Banque (BQ1), Caisse (CAI), Opération diverse (OD), Autres (aucun), repris de Kompta | ☐ |
| Types de documents | les 18 types de Kompta ; proposition d'écriture pour : facture d'achat, avoir d'achat, facture de vente, avoir de vente | ☐ |
| Écriture d'achat proposée | charge (dernier compte de classe 6 utilisé avec le fournisseur, sinon 607) = TTC − TVA, timbre compris ; TVA déductible 43662 ; fournisseur (compte du tiers, sinon 401) au crédit du TTC | ☐ |
| Écriture de vente proposée | client (compte du tiers, sinon 411) au débit du TTC ; produit (dernier compte de classe 7 utilisé, sinon 707) ; TVA collectée 43667 ; timbre 437 | ☐ |
| Reconnaissance du tiers | matricule fiscal lu sur la pièce, comparé à celui des tiers du dossier | ☐ |
| Lecture OCR | **locale uniquement** : pdftotext pour les PDF numériques, Tesseract pour les images s'il est installé (`DOCUMENTS_TESSERACT`). Les PDF scannés sans couche texte demandent Tesseract | ☐ |
| Numérotation des pièces | `AAAA-MM-0001` par dossier et par mois de dépôt ; un fichier déjà déposé (même contenu) est refusé comme doublon | ☐ |

## 10b. Portail client

| Point à vérifier | Valeur retenue | OK ? |
|---|---|---|
| Périmètre d'un compte client | portail de dépôt et de suivi des pièces, notifications, authentification ; **toute autre route de l'API est refusée (403)** : comptabilité, paie, déclarations, référentiels, tableau de bord | ☐ |
| Dossiers visibles par un client | ceux qui lui sont affectés (*Profile → Gestion profile*) | ☐ |
| Pièces visibles par un client | seulement celles qu'il a envoyées lui-même | ☐ |
| Retrait d'une pièce par le client | possible tant qu'elle est « envoyée », impossible dès que le cabinet l'a prise en charge | ☐ |
| Destinataires de la notification « pièces reçues » | administrateurs et experts-comptables du cabinet, et collaborateurs ou assistants paie affectés au dossier | ☐ |
| Notification de rejet | envoyée à l'expéditeur de la pièce, avec le motif | ☐ |
| Compte de démonstration | `client@comptapro.test`, affecté au premier dossier (seeder `DemoPortailSeeder`, environnement local uniquement) | ☐ |

## 11a. Contrôle général

Fichier : `backend/app/Domains/Control/Services/ControleGeneral.php`.

| Contrôle | Règle retenue | Gravité | OK ? |
|---|---|---|---|
| Équilibre général | total débit = total crédit de l'exercice | erreur | ☐ |
| Écritures déséquilibrées | écart d'au moins 1 millime | erreur | ☐ |
| Numérotation | numéros manquants par journal (et par mois en numérotation mensuelle) | alerte | ☐ |
| Brouillard ancien | écritures au brouillard datées de plus de **30 jours** | alerte | ☐ |
| Comptes d'attente | comptes 47 non soldés (sauf 476 / 477, écarts de conversion) | alerte | ☐ |
| Caisse créditrice | comptes 54 à solde créditeur | erreur | ☐ |
| Soldes de tiers anormaux | clients créditeurs, fournisseurs débiteurs | alerte | ☐ |
| Lettrage en retard | lignes non lettrées de plus de **90 jours** sur les comptes lettrables | alerte | ☐ |
| Relevés bancaires | lignes de l'exercice non rapprochées | alerte | ☐ |
| TVA / DM | TVA collectée du mois (43667, écritures validées) = ligne TVA_COL de la DM clôturée | alerte | ☐ |
| Paie | mois de bulletins validés sans écriture d'intégration | alerte | ☐ |
| Immobilisations | biens en service sans dotation sur l'exercice (sauf biens entièrement amortis) | alerte | ☐ |
| Documents | documents reçus il y a plus de **30 jours** et non comptabilisés | alerte | ☐ |

## 11b. Génération d'écritures (intégration externe) et constitution

Fichiers :
- paramétrage : `backend/app/Domains/Integration/Data/IntegrationParDefaut.php` ;
- génération : `backend/app/Domains/Integration/Services/GenerationEcritures.php`.

| Point à vérifier | Valeur retenue | OK ? |
|---|---|---|
| Types de modèle | les 31 types de Kompta (Achat marchandises… RS sur vente), avec un compte proposé : 607, 622, 613, 615, 626, 601, 602, 606, 611, 228, 213, 616, 707, 706, 704, 701, 532, 541, 432 | ☐ |
| Comptes absents du plan par défaut | 616 (assurances), 704 (travaux), 213 (logiciels) : lignes « à paramétrer » dans le dossier | ☐ |
| Lignes d'achat | HT → compte du type (débit) ; TVA → 43662 ; retenue → 432 (crédit) ; timbre → 662 ; FODEC et taxes → compte du type ; TTC → fournisseur (crédit) | ☐ |
| Lignes de vente | HT → compte du type (crédit) ; TVA → 43667 ; FODEC et taxe consommation → 4367 ; timbre et taxe séjour → 437 ; TTC → client (débit) ; **retenue subie et escompte : compte à paramétrer** | ☐ |
| Équilibrage des arrondis | écart jusqu'à **10 millimes** : crédit 731 (positif) ou débit 634 (négatif) ; au-delà, la pièce est en erreur | ☐ |
| Modèles par défaut | Achat marchandises, Vente marchandises, Avoir achat, Avoir vente, Encaissement banque, Décaissement banque, RS sur achat, RS sur vente | ☐ |
| Tiers externes | rapprochés par le matricule fiscal ; sinon créés sur 401 / 411 à la génération | ☐ |
| API | jeton par dossier (empreinte SHA-256 seule conservée), 500 pièces par envoi, 60 envois par minute | ☐ |
| Écriture de constitution | 532 capital libéré + 455 capital non libéré / 101 capital ; frais : 622 (modifiable) / 532 | ☐ |

## 12a. Tâches et notifications

| Point à vérifier | Valeur retenue | OK ? |
|---|---|---|
| Tâches créées depuis le contrôle général | une par anomalie ; erreur → priorité haute, alerte → normale ; assignée au responsable du dossier (sinon à l'auteur) ; échéance **à 7 jours** ; pas de doublon tant qu'elle est ouverte | ☐ |
| Rappels d'échéance | commande `taches:rappels`, planifiée **chaque jour à 8 h** (le planificateur Laravel doit tourner : `php artisan schedule:run` chaque minute) ; un rappel par tâche et par jour | ☐ |
| Notifications par défaut | pièces reçues : application ; pièce rejetée : application + e-mail ; tâche assignée : application + e-mail ; échéance et commentaire : application | ☐ |
| E-mails | envoyés par la configuration `MAIL_*` du serveur (en local : journal `MAIL_MAILER=log`) | ☐ |

## 12b. Traductions

Fichiers : `frontend/src/i18n/ar.json` et `frontend/src/i18n/en.json`.

| Point à vérifier | Valeur retenue | OK ? |
|---|---|---|
| Terminologie comptable arabe du menu | ex. « المحاسبة العامة », « ميزان المراجعة », « الملف الجبائي » (liasse), « تصريح المؤجر », « بطاقة الخلاص » ; **à faire relire par un professionnel tunisien** | ☐ |
| Terminologie anglaise | ex. « Tax package » (liasse), « Employer return », « Matching » (lettrage) | ☐ |
| Périmètre traduit | habillage (connexion, barre supérieure, menu, recherche) ; **les écrans métier restent en français** | ☐ |
