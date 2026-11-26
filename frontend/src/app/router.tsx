import type { ReactNode } from 'react'
import { createBrowserRouter, type RouteObject } from 'react-router-dom'
import { CrudPage, type CrudConfig } from '@/components/crud/CrudPage'
import { AppLayout } from '@/components/layout/AppLayout'
import { RequireContext } from '@/components/layout/RequireContext'
import { RequireAuth } from '@/features/auth/RequireAuth'
import * as banque from '@/features/banque/configs'
import { RapprochementPage } from '@/features/banque/RapprochementPage'
import { RelevesPage } from '@/features/banque/RelevesPage'
import { LettragePage } from '@/features/comptabilite/lettrage/LettragePage'
import { RemplacementComptePage } from '@/features/comptabilite/RemplacementComptePage'
import { BalancePage } from '@/features/comptabilite/etats/BalancePage'
import { GrandLivrePage } from '@/features/comptabilite/etats/GrandLivrePage'
import { InterrogationPage } from '@/features/comptabilite/etats/InterrogationPage'
import { JournauxPage } from '@/features/comptabilite/etats/JournauxPage'
import { EtatFinancierPage } from '@/features/comptabilite/etats-financiers/EtatFinancierPage'
import { GestionJournauxPage } from '@/features/comptabilite/etats-financiers/GestionJournauxPage'
import { LiassePage } from '@/features/comptabilite/etats-financiers/LiassePage'
import { ModeleEtatPage } from '@/features/comptabilite/etats-financiers/ModeleEtatPage'
import { ImportPage } from '@/features/comptabilite/ImportPage'
import { ModelesEcriturePage } from '@/features/comptabilite/ModelesEcriturePage'
import { RecherchePage } from '@/features/comptabilite/RecherchePage'
import { ErreurPage } from '@/features/common/ErreurPage'
import * as immo from '@/features/immobilisations/configs'
import { DotationsPage } from '@/features/immobilisations/DotationsPage'
import { ImmobilisationsPage } from '@/features/immobilisations/ImmobilisationsPage'
import { TableauImmobilisationsPage } from '@/features/immobilisations/TableauImmobilisationsPage'
import { ModulePage } from '@/features/common/ModulePage'
import * as paie from '@/features/paie/configs'
import { EtatsDmPage, ModeleIntegrationDmPage, RecapDmPage, SuiviDmPage } from '@/features/dm/AutresPagesDm'
import { CalculDmPage } from '@/features/dm/CalculDmPage'
import { ControleGeneralPage } from '@/features/controle/ControleGeneralPage'
import { SuiviErreursPage } from '@/features/controle/SuiviErreursPage'
import { ValidationEcrituresPage } from '@/features/controle/ValidationEcrituresPage'
import { DeclarationEmployeurPage } from '@/features/de/DeclarationEmployeurPage'
import { ConstitutionPage } from '@/features/integration/ConstitutionPage'
import { NotificationsConfigPage } from '@/features/taches/NotificationsConfigPage'
import { TachesPage } from '@/features/taches/TachesPage'
import { ModelesIntegrationPage } from '@/features/integration/ModelesIntegrationPage'
import { TiersExternesPage } from '@/features/integration/TiersExternesPage'
import { VerificationIntegrationPage } from '@/features/integration/VerificationIntegrationPage'
import { EnvoiDocumentsPage } from '@/features/documents/EnvoiDocumentsPage'
import { SaisieDocumentScannePage } from '@/features/documents/SaisieDocumentScannePage'
import { TraitementDocumentsPage } from '@/features/documents/TraitementDocumentsPage'
import { TypesDocumentsPage } from '@/features/documents/TypesDocumentsPage'
import { LiasseFiscalePage } from '@/features/liasse/LiasseFiscalePage'
import * as dm from '@/features/dm/configs'
import { CongesPage } from '@/features/paie/CongesPage'
import { ConventionsPage } from '@/features/paie/ConventionsPage'
import { DeclarationCnssPage, DocumentsSalariesPage, JournalPaiePage, OrdreVirementPage } from '@/features/paie/EtatsPaiePages'
import { FichePaiePage } from '@/features/paie/FichePaiePage'
import { ImportSalariesPage } from '@/features/paie/ImportSalariesPage'
import { IntegrationPaiePage } from '@/features/paie/IntegrationPaiePage'
import { PointagePage } from '@/features/paie/PointagePage'
import { ModelesBulletinPage } from '@/features/paie/ModelesBulletinPage'
import { OperandesPage } from '@/features/paie/OperandesPage'
import { ParametragePaiePage } from '@/features/paie/ParametragePaiePage'
import { GestionProfilePage } from '@/features/profile/GestionProfilePage'
import { DashboardPage } from '@/features/dashboard/DashboardPage'
import { EntreprisesPage } from '@/features/entreprises/EntreprisesPage'
import { ExercicesPage } from '@/features/entreprises/ExercicesPage'
import * as ref from '@/features/referentiels/configs'
import type { Ligne } from '@/lib/crud'

/** Écran de référentiel (clé = endpoint pour réinitialiser l'état entre deux écrans). */
const crud = (config: CrudConfig<Ligne & Record<string, unknown>>) => <CrudPage key={config.endpoint} config={config} />
const avecContexte = (el: ReactNode) => <RequireContext>{el}</RequireContext>

/** Écrans réalisés (les autres entrées du menu affichent ModulePage). */
const ECRANS: RouteObject[] = [
  // Modèle configuration
  { path: 'modeles/plan-comptable', element: crud(ref.modelePlanComptable) },
  { path: 'modeles/familles-journaux', element: crud(ref.modeleFamillesJournaux) },
  { path: 'modeles/journaux', element: crud(ref.modeleJournaux) },
  // Configuration
  { path: 'configuration/entreprises', element: <EntreprisesPage /> },
  { path: 'configuration/exercices', element: avecContexte(<ExercicesPage />) },
  { path: 'configuration/formes-juridiques', element: crud(ref.formesJuridiques) },
  { path: 'configuration/activites', element: crud(ref.activites) },
  { path: 'configuration/devises', element: crud(ref.devises) },
  // Comptabilité générale — configuration du dossier
  { path: 'comptabilite/plan-comptable', element: avecContexte(crud(ref.planComptable)) },
  { path: 'comptabilite/familles-journaux', element: avecContexte(crud(ref.famillesJournaux)) },
  { path: 'comptabilite/journaux', element: avecContexte(crud(ref.journaux)) },
  { path: 'comptabilite/tiers', element: avecContexte(crud(ref.tiers)) },
  { path: 'comptabilite/flux-tresorerie', element: avecContexte(crud(ref.operationsTresorerie)) },
  { path: 'comptabilite/taux-taxes', element: crud(ref.tauxTaxes) },
  { path: 'comptabilite/modeles-ecriture', element: avecContexte(<ModelesEcriturePage />) },
  // Comptabilité générale — traitements
  // Saisie chargée à la demande (AG Grid est volumineux)
  {
    path: 'comptabilite/saisie',
    lazy: async () => {
      const { SaisiePage } = await import('@/features/comptabilite/saisie/SaisiePage')
      return { element: avecContexte(<SaisiePage />) }
    },
  },
  { path: 'comptabilite/import', element: avecContexte(<ImportPage />) },
  { path: 'comptabilite/recherche', element: avecContexte(<RecherchePage />) },
  { path: 'comptabilite/lettrage', element: avecContexte(<LettragePage />) },
  { path: 'comptabilite/rapprochement', element: avecContexte(<RapprochementPage />) },
  { path: 'comptabilite/remplacement-compte', element: avecContexte(<RemplacementComptePage />) },
  // Relevé bancaire
  { path: 'releves/formats', element: crud(banque.formatsReleves) },
  { path: 'releves/comptes', element: avecContexte(crud(banque.comptesBancaires)) },
  { path: 'releves/regles', element: avecContexte(crud(banque.reglesAffectation)) },
  { path: 'releves/generation', element: avecContexte(<RelevesPage />) },
  // États financiers et clôture
  { path: 'comptabilite/gestion-journaux', element: avecContexte(<GestionJournauxPage />) },
  { path: 'comptabilite/etats/bilan', element: avecContexte(<EtatFinancierPage key="bilan" type="bilan" />) },
  { path: 'comptabilite/etats/resultat', element: avecContexte(<EtatFinancierPage key="resultat" type="resultat" />) },
  { path: 'comptabilite/etats/tresorerie', element: avecContexte(<EtatFinancierPage key="flux" type="flux" />) },
  { path: 'comptabilite/etats/financiers', element: avecContexte(<LiassePage key="globaux" mode="globaux" />) },
  { path: 'comptabilite/etats/rne', element: avecContexte(<LiassePage key="rne" mode="rne" />) },
  { path: 'modeles/bilan', element: <ModeleEtatPage key="bilan" ecran="bilan" /> },
  { path: 'modeles/etat-resultat', element: <ModeleEtatPage key="resultat" ecran="resultat" /> },
  { path: 'modeles/flux-tresorerie', element: <ModeleEtatPage key="flux" ecran="flux" /> },
  // Paie (phase 8a)
  { path: 'paie/parametrage', element: avecContexte(<ParametragePaiePage />) },
  { path: 'paie/memos', element: avecContexte(crud(paie.memos)) },
  { path: 'paie/operandes', element: avecContexte(<OperandesPage />) },
  { path: 'paie/rubriques', element: avecContexte(crud(paie.rubriques)) },
  { path: 'paie/modele-bulletin', element: avecContexte(<ModelesBulletinPage />) },
  { path: 'paie/salaries', element: avecContexte(crud(paie.salaries)) },
  { path: 'paie/etats/fiche', element: avecContexte(<FichePaiePage />) },
  // Paie (phase 8b)
  { path: 'paie/modele-integration', element: avecContexte(<IntegrationPaiePage />) },
  { path: 'paie/import-salaries', element: avecContexte(<ImportSalariesPage />) },
  { path: 'paie/conges', element: avecContexte(<CongesPage />) },
  { path: 'paie/pointage', element: avecContexte(<PointagePage />) },
  { path: 'paie/etats/journal', element: avecContexte(<JournalPaiePage />) },
  { path: 'paie/etats/cnss', element: avecContexte(<DeclarationCnssPage />) },
  { path: 'paie/etats/attestation', element: avecContexte(<DocumentsSalariesPage key="attestation" type="attestation" />) },
  { path: 'paie/etats/certificat-irpp', element: avecContexte(<DocumentsSalariesPage key="certificat" type="certificat" />) },
  { path: 'paie/etats/ordre-virement', element: avecContexte(<OrdreVirementPage />) },
  { path: 'configuration/conventions-collectives', element: <ConventionsPage /> },
  // Déclaration mensuelle (phase 9a)
  { path: 'dm/configuration', element: avecContexte(crud(dm.rubriquesDm)) },
  { path: 'dm/modele-integration', element: avecContexte(<ModeleIntegrationDmPage />) },
  { path: 'dm/calcul', element: avecContexte(<CalculDmPage />) },
  { path: 'dm/suivi', element: avecContexte(<SuiviDmPage />) },
  { path: 'dm/etats', element: avecContexte(<EtatsDmPage />) },
  { path: 'dm/recapitulatif', element: avecContexte(<RecapDmPage />) },
  // Déclaration employeur et liasse fiscale (phase 9b)
  { path: 'declaration-employeur', element: avecContexte(<DeclarationEmployeurPage />) },
  { path: 'liasse-fiscale', element: avecContexte(<LiasseFiscalePage />) },
  // Documents (phase 10a)
  { path: 'comptabilite/types-documents', element: <TypesDocumentsPage /> },
  { path: 'comptabilite/envoi-documents', element: avecContexte(<EnvoiDocumentsPage />) },
  { path: 'comptabilite/traitement-document', element: avecContexte(<TraitementDocumentsPage />) },
  { path: 'comptabilite/saisie-document', element: avecContexte(<SaisieDocumentScannePage />) },
  // Contrôle, suivi des erreurs, validation (phase 11a)
  { path: 'controle', element: avecContexte(<ControleGeneralPage />) },
  { path: 'generation/erreurs', element: <SuiviErreursPage /> },
  { path: 'generation/validation', element: avecContexte(<ValidationEcrituresPage />) },
  // Génération d'écritures externes et constitution (phase 11b)
  { path: 'generation/modeles', element: avecContexte(<ModelesIntegrationPage />) },
  { path: 'generation/tiers', element: avecContexte(<TiersExternesPage />) },
  { path: 'generation/verification', element: avecContexte(<VerificationIntegrationPage />) },
  { path: 'constitution', element: <ConstitutionPage /> },
  // Tâches et notifications (phase 12a)
  { path: 'taches', element: <TachesPage /> },
  { path: 'configuration/notifications', element: <NotificationsConfigPage /> },
  // Profile
  { path: 'profile/gestion', element: <GestionProfilePage /> },
  // Immobilisations
  { path: 'modeles/familles-immobilisation', element: crud(immo.modeleFamillesImmobilisation) },
  { path: 'immobilisations/familles', element: avecContexte(crud(immo.famillesImmobilisation)) },
  { path: 'immobilisations/fiches', element: avecContexte(<ImmobilisationsPage />) },
  { path: 'immobilisations/dotations', element: avecContexte(<DotationsPage />) },
  { path: 'immobilisations/tableau', element: avecContexte(<TableauImmobilisationsPage />) },
  // Comptabilité générale — états
  { path: 'comptabilite/etats/journaux', element: avecContexte(<JournauxPage />) },
  { path: 'comptabilite/etats/grand-livre', element: avecContexte(<GrandLivrePage />) },
  { path: 'comptabilite/etats/interrogation', element: avecContexte(<InterrogationPage />) },
  { path: 'comptabilite/etats/balance', element: avecContexte(<BalancePage />) },
]

export const router = createBrowserRouter([
  // Page de connexion chargée à part (code-splitting)
  { path: '/login', lazy: async () => ({ Component: (await import('@/features/auth/LoginPage')).LoginPage }) },
  {
    element: (
      <RequireAuth>
        <AppLayout />
      </RequireAuth>
    ),
    children: [
      {
        // Une erreur dans un écran s'affiche dans la mise en page (menu conservé)
        errorElement: <ErreurPage />,
        children: [
          { index: true, element: <DashboardPage /> },
          ...ECRANS,
          // Écrans des phases suivantes
          { path: '*', element: <ModulePage /> },
        ],
      },
    ],
  },
])
