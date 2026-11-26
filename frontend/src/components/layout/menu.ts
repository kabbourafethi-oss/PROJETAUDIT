import {
  ArrowRightLeft,
  BookOpenCheck,
  Building2,
  Calculator,
  ClipboardCheck,
  FileSpreadsheet,
  Home,
  Landmark,
  LayoutTemplate,
  Package,
  Settings,
  ShieldCheck,
  Users,
  Wallet,
  type LucideIcon,
} from 'lucide-react'

/**
 * Structure de navigation (section 3 du cahier des charges).
 * `contexte: true` → l'écran exige une entreprise + un exercice sélectionnés.
 * `phase` → phase de réalisation prévue (écran provisoire en attendant).
 */

export type MenuItem = { label: string; path: string; contexte?: boolean; phase: number }
export type MenuSection = { titre: string; items: MenuItem[] }
export type MenuModule = {
  id: string
  label: string
  icon: LucideIcon
  path?: string
  sections?: MenuSection[]
}

const it = (label: string, path: string, phase: number, contexte = false): MenuItem => ({ label, path, phase, contexte })

export const MENU: MenuModule[] = [
  { id: 'accueil', label: 'Accueil', icon: Home, path: '/' },
  {
    id: 'modeles',
    label: 'Modèle configuration',
    icon: LayoutTemplate,
    sections: [
      {
        titre: 'Modèles du cabinet',
        items: [
          it('Modèle plan comptable', '/modeles/plan-comptable', 2),
          it('Modèle familles journaux', '/modeles/familles-journaux', 2),
          it('Modèle journaux', '/modeles/journaux', 2),
          it('Modèle flux de trésorerie', '/modeles/flux-tresorerie', 6),
          it('Modèle famille immobilisation', '/modeles/familles-immobilisation', 7),
          it('Modèle bilan', '/modeles/bilan', 6),
          it('Modèle état de résultat', '/modeles/etat-resultat', 6),
        ],
      },
    ],
  },
  {
    id: 'configuration',
    label: 'Configuration',
    icon: Settings,
    sections: [
      {
        titre: 'Configuration',
        items: [
          it('Entreprises', '/configuration/entreprises', 2),
          it('Exercices', '/configuration/exercices', 2, true),
          it('Activités', '/configuration/activites', 2),
          it('Formes juridiques', '/configuration/formes-juridiques', 2),
          it('Devises', '/configuration/devises', 2),
          it('Notifications', '/configuration/notifications', 12),
          it('Convention collective', '/configuration/conventions-collectives', 8),
        ],
      },
    ],
  },
  {
    id: 'comptabilite',
    label: 'Comptabilité générale',
    icon: BookOpenCheck,
    sections: [
      {
        titre: 'Configuration',
        items: [
          it('Plan comptable', '/comptabilite/plan-comptable', 2, true),
          it('Familles journaux', '/comptabilite/familles-journaux', 2, true),
          it('Journaux', '/comptabilite/journaux', 2, true),
          it('Tiers', '/comptabilite/tiers', 2, true),
          it('Flux de trésorerie', '/comptabilite/flux-tresorerie', 6, true),
          it("Modèles d'écriture", '/comptabilite/modeles-ecriture', 3, true),
          it('Types de documents', '/comptabilite/types-documents', 10, true),
        ],
      },
      {
        titre: 'Traitements',
        items: [
          it('Saisie des écritures', '/comptabilite/saisie', 3, true),
          it('Import des écritures', '/comptabilite/import', 3, true),
          it('Traitement de document', '/comptabilite/traitement-document', 10, true),
          it('Saisie document scanné', '/comptabilite/saisie-document', 10, true),
          it('Lettrage', '/comptabilite/lettrage', 4, true),
          it("Recherche d'écriture", '/comptabilite/recherche', 3, true),
          it('Rapprochement bancaire', '/comptabilite/rapprochement', 4, true),
          it('Remplacement de compte', '/comptabilite/remplacement-compte', 4, true),
          it('Envoi documents', '/comptabilite/envoi-documents', 10, true),
          it('Gestion des journaux', '/comptabilite/gestion-journaux', 6, true),
          it('Taux de taxes', '/comptabilite/taux-taxes', 2),
        ],
      },
      {
        titre: 'États',
        items: [
          it('Consultation journaux', '/comptabilite/etats/journaux', 3, true),
          it('Grand livre', '/comptabilite/etats/grand-livre', 3, true),
          it('Interrogation de compte', '/comptabilite/etats/interrogation', 3, true),
          it('Balance', '/comptabilite/etats/balance', 3, true),
          it('Bilan', '/comptabilite/etats/bilan', 6, true),
          it('État de résultat', '/comptabilite/etats/resultat', 6, true),
          it('État de trésorerie', '/comptabilite/etats/tresorerie', 6, true),
          it('États financiers globaux', '/comptabilite/etats/financiers', 6, true),
          it('États RNE', '/comptabilite/etats/rne', 6, true),
        ],
      },
    ],
  },
  {
    id: 'paie',
    label: 'Paie',
    icon: Wallet,
    sections: [
      {
        titre: 'Configuration',
        items: [
          it('Paramétrage paie', '/paie/parametrage', 8, true),
          it('Mémos', '/paie/memos', 8, true),
          it('Opérandes', '/paie/operandes', 8, true),
          it('Rubriques', '/paie/rubriques', 8, true),
          it('Modèle de bulletin', '/paie/modele-bulletin', 8, true),
          it('Modèle intégration paie', '/paie/modele-integration', 8, true),
        ],
      },
      {
        titre: 'Salariés',
        items: [
          it('Gestion des salariés', '/paie/salaries', 8, true),
          it('Import des salariés', '/paie/import-salaries', 8, true),
        ],
      },
      {
        titre: 'Gestion',
        items: [it('Congés', '/paie/conges', 8, true), it('Pointage', '/paie/pointage', 8, true)],
      },
      {
        titre: 'États',
        items: [
          it('Fiche de paie', '/paie/etats/fiche', 8, true),
          it('Journal de paie', '/paie/etats/journal', 8, true),
          it('Déclaration CNSS', '/paie/etats/cnss', 8, true),
          it('Attestation de salaire', '/paie/etats/attestation', 8, true),
          it('Certificat IRPP', '/paie/etats/certificat-irpp', 8, true),
          it('Ordre de virement', '/paie/etats/ordre-virement', 8, true),
        ],
      },
    ],
  },
  {
    id: 'declaration-employeur',
    label: 'Déclaration employeur',
    icon: Users,
    sections: [{ titre: 'Traitements', items: [it('Déclaration employeur', '/declaration-employeur', 9, true)] }],
  },
  {
    id: 'dm',
    label: 'Déclaration mensuelle',
    icon: Calculator,
    sections: [
      {
        titre: 'Configuration',
        items: [
          it('Configuration DM', '/dm/configuration', 9, true),
          it('Modèle intégration DM', '/dm/modele-integration', 9, true),
        ],
      },
      { titre: 'Traitements', items: [it('Calcul DM', '/dm/calcul', 9, true), it('Suivi DM', '/dm/suivi', 9)] },
      { titre: 'États', items: [it('États DM', '/dm/etats', 9, true), it('Récapitulatif DM', '/dm/recapitulatif', 9, true)] },
    ],
  },
  {
    id: 'liasse',
    label: 'Liasse fiscale',
    icon: FileSpreadsheet,
    sections: [{ titre: 'Traitements', items: [it('Saisie et calcul', '/liasse-fiscale', 9, true)] }],
  },
  {
    id: 'immobilisations',
    label: 'Gestion immobilisation',
    icon: Package,
    sections: [
      { titre: 'Configuration', items: [it('Familles', '/immobilisations/familles', 7, true)] },
      {
        titre: 'Traitements',
        items: [
          it("Fiches d'immobilisation", '/immobilisations/fiches', 7, true),
          it('Comptabilisation amortissements', '/immobilisations/dotations', 7, true),
        ],
      },
      { titre: 'États', items: [it("Tableau d'amortissement", '/immobilisations/tableau', 7, true)] },
    ],
  },
  {
    id: 'generation',
    label: 'Génération écriture',
    icon: ArrowRightLeft,
    sections: [
      { titre: 'Configuration', items: [it("Modèles d'écritures", '/generation/modeles', 11, true), it('Gestion des tiers', '/generation/tiers', 11, true)] },
      {
        titre: 'Traitements',
        items: [
          it('Vérification intégration', '/generation/verification', 11, true),
          it('Suivi des erreurs', '/generation/erreurs', 11, true),
          it('Validation des écritures', '/generation/validation', 11, true),
        ],
      },
    ],
  },
  {
    id: 'constitution',
    label: 'Constitution entreprise',
    icon: Building2,
    sections: [{ titre: 'Traitements', items: [it('Assistant de création', '/constitution', 11)] }],
  },
  {
    id: 'releves',
    label: 'Relevé bancaire',
    icon: Landmark,
    sections: [
      {
        titre: 'Configuration',
        items: [
          it('Formats de relevés', '/releves/formats', 4),
          it('Comptes bancaires', '/releves/comptes', 4, true),
          it("Règles d'affectation", '/releves/regles', 4, true),
        ],
      },
      { titre: 'Traitements', items: [it('Import et génération des écritures', '/releves/generation', 4, true)] },
    ],
  },
  {
    id: 'profile',
    label: 'Profile',
    icon: ShieldCheck,
    sections: [{ titre: 'Configuration', items: [it('Gestion profile', '/profile/gestion', 2)] }],
  },
  {
    id: 'controle',
    label: 'Contrôle',
    icon: ClipboardCheck,
    sections: [{ titre: 'Traitements', items: [it('Contrôle général', '/controle', 11), it('Mes tâches', '/taches', 12)] }],
  },
]

/** Tous les écrans (feuilles du menu), avec leur module. */
export function tousLesEcrans(modules: MenuModule[] = MENU): Array<MenuItem & { module: MenuModule; section: string }> {
  return modules.flatMap((module) =>
    (module.sections ?? []).flatMap((section) => section.items.map((item) => ({ ...item, module, section: section.titre }))),
  )
}

export function trouverEcran(path: string, modules: MenuModule[] = MENU) {
  return tousLesEcrans(modules).find((e) => e.path === path)
}

/**
 * Menu traduit dans la langue courante : modules (menu.modules.<id>), sections (menu.sections.<titre>)
 * et écrans (menu.ecrans.<chemin>) ; le libellé français sert de repli.
 */
export function traduireMenu(t: (cle: string, options: { defaultValue: string }) => string): MenuModule[] {
  return MENU.map((m) => ({
    ...m,
    label: t(`menu.modules.${m.id}`, { defaultValue: m.label }),
    sections: m.sections?.map((s) => ({
      titre: t(`menu.sections.${s.titre}`, { defaultValue: s.titre }),
      items: s.items.map((i) => ({ ...i, label: t(`menu.ecrans.${i.path}`, { defaultValue: i.label }) })),
    })),
  }))
}

/** Normalise pour une recherche insensible à la casse et aux accents. */
export function normaliser(texte: string): string {
  return texte.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase()
}

/** Recherche dans le menu : renvoie les écrans dont le libellé ou le module correspond. */
export function rechercherMenu(terme: string, modules: MenuModule[] = MENU) {
  const t = normaliser(terme.trim())
  if (!t) return []
  return tousLesEcrans(modules).filter((e) => normaliser(`${e.label} ${e.module.label}`).includes(t))
}
