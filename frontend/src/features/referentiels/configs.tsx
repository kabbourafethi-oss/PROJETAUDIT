import type { ColumnDef } from '@tanstack/react-table'
import type { CrudConfig } from '@/components/crud/CrudPage'
import type { Champ, OptionListe } from '@/components/crud/champs'
import { Badge } from '@/components/ui/select'
import type { Ligne } from '@/lib/crud'
import { formatMontant } from '@/lib/money'

/* ------------------------------------------------------------------ */
/* Listes de valeurs (miroir des Enums PHP)                            */
/* ------------------------------------------------------------------ */

const opts = (o: Record<string, string>): OptionListe[] => Object.entries(o).map(([valeur, libelle]) => ({ valeur, libelle }))

export const TYPES_COMPTE = opts({
  general: 'Général',
  client: 'Tiers client',
  fournisseur: 'Tiers fournisseur',
  personnel: 'Personnel',
  banque: 'Banque',
  caisse: 'Caisse',
  tva: 'TVA',
})
export const SENS = opts({ debit: 'Débit', credit: 'Crédit' })
export const TYPES_JOURNAL = opts({
  achat: 'Achats',
  vente: 'Ventes',
  banque: 'Banque',
  caisse: 'Caisse',
  od: 'Opérations diverses',
  a_nouveaux: 'À-nouveaux',
  paie: 'Paie',
})
export const NUMEROTATIONS = opts({ annuelle: 'Annuelle', mensuelle: 'Mensuelle' })
export const TYPES_TIERS =opts({ client: 'Client', fournisseur: 'Fournisseur', autre: 'Autre' })
export const TYPES_TAXE = opts({
  tva: 'TVA',
  fodec: 'FODEC',
  droit_consommation: 'Droit de consommation',
  timbre_fiscal: 'Timbre fiscal',
  retenue_source: 'Retenue à la source',
})
const CLASSES = opts({ '1': 'Classe 1', '2': 'Classe 2', '3': 'Classe 3', '4': 'Classe 4', '5': 'Classe 5', '6': 'Classe 6', '7': 'Classe 7' })

const libelleDe = (options: OptionListe[], v: unknown) => options.find((o) => o.valeur === v)?.libelle ?? String(v ?? '')

/* ------------------------------------------------------------------ */
/* Aides de construction                                               */
/* ------------------------------------------------------------------ */

type L = Ligne & Record<string, unknown>

function col(id: string, header: string, o: { tri?: boolean; cell?: (l: L) => React.ReactNode; align?: 'right'; masquable?: boolean } = {}): ColumnDef<L, unknown> {
  return {
    id,
    accessorKey: id,
    header,
    enableSorting: o.tri ?? false,
    enableHiding: o.masquable ?? true,
    meta: { align: o.align },
    cell: o.cell ? ({ row }) => o.cell!(row.original) : ({ getValue }) => (getValue() as string | null) ?? '—',
  }
}

const oui = (v: unknown) => (v ? <Badge ton="succes">Oui</Badge> : <span className="text-ink-muted">—</span>)
const code = (l: L, cle = 'code') => <span className="font-mono font-medium">{String(l[cle])}</span>

const MOTIF_CODE = { regex: /^[A-Za-z0-9_]{1,10}$/, message: 'Lettres et chiffres uniquement (10 max).' }
const MOTIF_COMPTE = { regex: /^[1-7]\d{1,9}$/, message: 'Commence par la classe (1 à 7), 2 à 10 chiffres.' }

const champsCodeLibelle: Champ[] = [
  { nom: 'code', libelle: 'Code', type: 'texte', requis: true, majuscules: true },
  { nom: 'libelle', libelle: 'Libellé', type: 'texte', requis: true },
]
const colonnesCodeLibelle = [col('code', 'Code', { tri: true, cell: (l) => code(l), masquable: false }), col('libelle', 'Libellé', { tri: true })]

/* ------------------------------------------------------------------ */
/* Configuration (référentiels du cabinet)                             */
/* ------------------------------------------------------------------ */

export const formesJuridiques: CrudConfig<L> = {
  titre: 'Formes juridiques',
  endpoint: '/formes-juridiques',
  ecriture: 'cabinet',
  colonnes: colonnesCodeLibelle,
  champs: champsCodeLibelle,
  defauts: {},
  triDefaut: 'code',
  libelleElement: (l) => String(l.libelle),
  cleVue: 'formes-juridiques',
}

export const activites: CrudConfig<L> = { ...formesJuridiques, titre: 'Activités', endpoint: '/activites', cleVue: 'activites' }

export const devises: CrudConfig<L> = {
  titre: 'Devises',
  description: 'Le cours est exprimé en dinars tunisiens (TND).',
  endpoint: '/devises',
  ecriture: 'cabinet',
  colonnes: [
    ...colonnesCodeLibelle,
    col('symbole', 'Symbole'),
    col('decimales', 'Décimales', { align: 'right' }),
    col('taux', 'Cours (TND)', { align: 'right' }),
  ],
  champs: [
    { nom: 'code', libelle: 'Code ISO', type: 'texte', requis: true, majuscules: true, motif: { regex: /^[A-Za-z]{3}$/, message: '3 lettres (ISO 4217).' } },
    { nom: 'libelle', libelle: 'Libellé', type: 'texte', requis: true },
    { nom: 'symbole', libelle: 'Symbole', type: 'texte' },
    { nom: 'decimales', libelle: 'Décimales', type: 'nombre', requis: true },
    { nom: 'taux', libelle: 'Cours en TND', type: 'decimal' },
  ],
  defauts: { decimales: 2 },
  triDefaut: 'code',
  libelleElement: (l) => String(l.code),
  cleVue: 'devises',
}

/* ------------------------------------------------------------------ */
/* Plan comptable (modèle du cabinet ou dossier)                       */
/* ------------------------------------------------------------------ */

const champsCompte: Champ[] = [
  { nom: 'numero', libelle: 'Numéro', type: 'texte', requis: true, motif: MOTIF_COMPTE, aide: 'La classe est déduite du premier chiffre.' },
  { nom: 'libelle', libelle: 'Libellé', type: 'texte', requis: true },
  { nom: 'type', libelle: 'Type', type: 'liste', requis: true, options: TYPES_COMPTE },
  { nom: 'sens', libelle: 'Sens par défaut', type: 'liste', options: SENS },
  { nom: 'collectif', libelle: 'Compte collectif (tiers obligatoire)', type: 'case' },
  { nom: 'lettrable', libelle: 'Lettrable', type: 'case' },
]

const colonnesCompte = [
  col('numero', 'Numéro', { tri: true, cell: (l) => code(l, 'numero'), masquable: false }),
  col('libelle', 'Libellé', { tri: true }),
  col('classe', 'Classe', { tri: true, align: 'right' }),
  col('type', 'Type', { cell: (l) => libelleDe(TYPES_COMPTE, l.type) }),
  col('sens', 'Sens', { cell: (l) => (l.sens ? libelleDe(SENS, l.sens) : '—') }),
  col('collectif', 'Collectif', { cell: (l) => oui(l.collectif) }),
  col('lettrable', 'Lettrable', { cell: (l) => oui(l.lettrable) }),
]

const filtresCompte = [
  { nom: 'classe', libelle: 'Classe', options: CLASSES },
  { nom: 'type', libelle: 'Type', options: TYPES_COMPTE },
]

export const modelePlanComptable: CrudConfig<L> = {
  titre: 'Modèle plan comptable',
  description: 'Plan de référence du cabinet, copié dans chaque nouveau dossier.',
  endpoint: '/modeles/comptes',
  ecriture: 'cabinet',
  colonnes: colonnesCompte,
  champs: champsCompte,
  defauts: { type: 'general', collectif: false, lettrable: false },
  triDefaut: 'numero',
  filtres: filtresCompte,
  libelleElement: (l) => `${l.numero} ${l.libelle}`,
  cleVue: 'modele-plan',
}

export const planComptable: CrudConfig<L> = {
  ...modelePlanComptable,
  titre: 'Plan comptable',
  description: 'Plan comptable du dossier en cours.',
  endpoint: '/comptes',
  parDossier: true,
  ecriture: 'dossier',
  colonnes: [...colonnesCompte, col('actif', 'Actif', { cell: (l) => (l.actif ? <Badge ton="succes">Actif</Badge> : <Badge>Inactif</Badge>) })],
  champs: [...champsCompte, { nom: 'actif', libelle: 'Actif', type: 'case' }],
  defauts: { type: 'general', collectif: false, lettrable: false, actif: true },
  cleVue: 'plan-comptable',
}

/* ------------------------------------------------------------------ */
/* Familles de journaux et journaux                                    */
/* ------------------------------------------------------------------ */

export const modeleFamillesJournaux: CrudConfig<L> = {
  titre: 'Modèle familles journaux',
  endpoint: '/modeles/familles-journaux',
  ecriture: 'cabinet',
  colonnes: colonnesCodeLibelle,
  champs: [{ ...champsCodeLibelle[0]!, motif: MOTIF_CODE }, champsCodeLibelle[1]!],
  defauts: {},
  triDefaut: 'code',
  libelleElement: (l) => String(l.libelle),
  cleVue: 'modele-familles',
}

export const famillesJournaux: CrudConfig<L> = {
  ...modeleFamillesJournaux,
  titre: 'Familles journaux',
  endpoint: '/familles-journaux',
  parDossier: true,
  ecriture: 'dossier',
  cleVue: 'familles',
}

const exigeContrepartie = (v: Record<string, unknown>) => v.type === 'banque' || v.type === 'caisse'

export const modeleJournaux: CrudConfig<L> = {
  titre: 'Modèle journaux',
  endpoint: '/modeles/journaux',
  ecriture: 'cabinet',
  colonnes: [
    ...colonnesCodeLibelle,
    col('type', 'Type', { cell: (l) => libelleDe(TYPES_JOURNAL, l.type) }),
    col('famille_code', 'Famille'),
    col('contrepartie_numero', 'Contrepartie', { cell: (l) => (l.contrepartie_numero ? code(l, 'contrepartie_numero') : '—') }),
  ],
  champs: [
    { nom: 'code', libelle: 'Code', type: 'texte', requis: true, majuscules: true, motif: MOTIF_CODE },
    { nom: 'libelle', libelle: 'Libellé', type: 'texte', requis: true },
    { nom: 'type', libelle: 'Type', type: 'liste', requis: true, options: TYPES_JOURNAL },
    { nom: 'famille_code', libelle: 'Famille (code)', type: 'texte', majuscules: true },
    { nom: 'contrepartie_numero', libelle: 'Compte de contrepartie', type: 'texte', motif: MOTIF_COMPTE, visible: exigeContrepartie, aide: 'Obligatoire pour la banque et la caisse.' },
  ],
  defauts: { type: 'od' },
  triDefaut: 'code',
  filtres: [{ nom: 'type', libelle: 'Type', options: TYPES_JOURNAL }],
  libelleElement: (l) => `${l.code} ${l.libelle}`,
  cleVue: 'modele-journaux',
}

const libelleCompte = (r: Record<string, unknown>) => `${r.numero} — ${r.libelle}`

export const journaux: CrudConfig<L> = {
  titre: 'Journaux',
  endpoint: '/journaux',
  parDossier: true,
  ecriture: 'dossier',
  colonnes: [
    ...colonnesCodeLibelle,
    col('type', 'Type', { cell: (l) => libelleDe(TYPES_JOURNAL, l.type) }),
    col('famille', 'Famille', { cell: (l) => (l.famille as { libelle?: string } | null)?.libelle ?? '—' }),
    col('contrepartie', 'Contrepartie', {
      cell: (l) => {
        const c = l.contrepartie as { numero: string; libelle: string } | null
        return c ? `${c.numero} — ${c.libelle}` : '—'
      },
    }),
    col('controle_doublon', 'Pièce doublon', { cell: (l) => oui(l.controle_doublon) }),
    col('numerotation', 'Numérotation', { cell: (l) => libelleDe(NUMEROTATIONS, l.numerotation) }),
    col('provisoire', 'Provisoire', { cell: (l) => oui(l.provisoire) }),
    col('integre', 'Intégré', { cell: (l) => oui(l.integre) }),
    col('actif', 'Actif', { cell: (l) => oui(l.actif) }),
  ],
  champs: [
    { nom: 'code', libelle: 'Code', type: 'texte', requis: true, majuscules: true, motif: MOTIF_CODE },
    { nom: 'libelle', libelle: 'Libellé', type: 'texte', requis: true },
    { nom: 'type', libelle: 'Type', type: 'liste', requis: true, options: TYPES_JOURNAL },
    {
      nom: 'numerotation',
      libelle: 'Type de numérotation',
      type: 'liste',
      options: NUMEROTATIONS,
      aide: 'Ne peut plus changer une fois des pièces saisies.',
    },
    { nom: 'controle_doublon', libelle: 'Refuser les n° de document en double', type: 'case' },
    { nom: 'provisoire', libelle: 'Journal provisoire (écritures non validables)', type: 'case' },
    { nom: 'integre', libelle: 'Journal intégré (alimenté par intégration, pas de saisie manuelle)', type: 'case' },
    {
      nom: 'famille_id',
      libelle: 'Famille',
      type: 'reference',
      source: { endpoint: '/familles-journaux', parDossier: true, libelle: (r) => `${r.code} — ${r.libelle}` },
    },
    {
      nom: 'contrepartie_id',
      libelle: 'Compte de contrepartie',
      type: 'reference',
      visible: exigeContrepartie,
      source: { endpoint: '/comptes', parDossier: true, params: { filtre: { classe: 5 }, sort: 'numero' }, libelle: libelleCompte },
      aide: 'Obligatoire pour la banque et la caisse.',
    },
    { nom: 'actif', libelle: 'Actif', type: 'case' },
  ],
  defauts: { type: 'od', actif: true, numerotation: 'mensuelle', controle_doublon: false, provisoire: false, integre: false },
  triDefaut: 'code',
  filtres: [{ nom: 'type', libelle: 'Type', options: TYPES_JOURNAL }],
  libelleElement: (l) => `${l.code} ${l.libelle}`,
  cleVue: 'journaux',
}

/* ------------------------------------------------------------------ */
/* Flux de trésorerie : opérations de trésorerie du dossier            */
/* ------------------------------------------------------------------ */

/** Rubriques du modèle de flux de référence (méthode directe). */
export const RUBRIQUES_FLUX = opts({
  G1: 'G1 — Encaissements reçus des clients',
  G2: 'G2 — Sommes versées aux fournisseurs et au personnel',
  G3: 'G3 — Intérêts payés',
  G4: 'G4 — Impôts et taxes payés',
  G5: "G5 — Autres flux liés à l'exploitation",
  G6: 'G6 — Décaissements et encaissements sur immobilisations',
  G7: 'G7 — Capitaux, emprunts et dividendes',
})

export const operationsTresorerie: CrudConfig<L> = {
  titre: 'Flux de trésorerie',
  description:
    "Opérations de trésorerie affectées aux lignes de banque et de caisse. Une écriture dont toutes les lignes de trésorerie sont affectées est classée dans la rubrique de l'opération (état des flux, méthode directe) ; sans rubrique, elle ne produit aucun flux (virements internes).",
  endpoint: '/operations-tresorerie',
  parDossier: true,
  ecriture: 'dossier',
  colonnes: [
    col('ordre', 'Ordre', { tri: true, align: 'right' }),
    col('code', 'Code', { tri: true, cell: (l) => code(l), masquable: false }),
    col('libelle', 'Type opération', { tri: true }),
    col('rubrique', 'Rubrique', { cell: (l) => (l.rubrique ? libelleDe(RUBRIQUES_FLUX, l.rubrique) : <span className="text-ink-muted">Aucun flux</span>) }),
    col('visible', 'Visible', { cell: (l) => oui(l.visible) }),
  ],
  champs: [
    { nom: 'code', libelle: 'Code', type: 'texte', requis: true, majuscules: true, motif: { regex: /^[A-Za-z0-9_]{1,20}$/, message: 'Lettres, chiffres et _ (20 max).' } },
    { nom: 'libelle', libelle: 'Type opération', type: 'texte', requis: true },
    { nom: 'rubrique', libelle: 'Rubrique du flux (méthode directe)', type: 'liste', options: RUBRIQUES_FLUX, aide: 'Laisser vide pour un virement interne.' },
    { nom: 'ordre', libelle: 'Ordre', type: 'nombre' },
    { nom: 'visible', libelle: 'Visible dans la saisie', type: 'case' },
  ],
  defauts: { visible: true, ordre: 100 },
  triDefaut: 'ordre',
  libelleElement: (l) => `${l.code} ${l.libelle}`,
  cleVue: 'operations-tresorerie',
}

/* ------------------------------------------------------------------ */
/* Tiers                                                               */
/* ------------------------------------------------------------------ */

export const tiers: CrudConfig<L> = {
  titre: 'Tiers',
  description: 'Clients, fournisseurs et autres tiers du dossier, rattachés à un compte collectif.',
  endpoint: '/tiers',
  parDossier: true,
  ecriture: 'dossier',
  colonnes: [
    col('code', 'Code', { tri: true, cell: (l) => code(l), masquable: false }),
    col('nom', 'Nom', { tri: true }),
    col('type', 'Type', { cell: (l) => libelleDe(TYPES_TIERS, l.type) }),
    col('matricule_fiscal', 'Matricule fiscal', { cell: (l) => (l.matricule_fiscal ? <span className="font-mono">{String(l.matricule_fiscal)}</span> : '—') }),
    col('compte', 'Compte', { cell: (l) => (l.compte as { numero?: string } | null)?.numero ?? '—' }),
    col('delai_paiement_jours', 'Délai (j)', { align: 'right' }),
    col('telephone', 'Téléphone'),
  ],
  champs: [
    { nom: 'type', libelle: 'Type', type: 'liste', requis: true, options: TYPES_TIERS },
    { nom: 'code', libelle: 'Code', type: 'texte', requis: true, majuscules: true },
    { nom: 'nom', libelle: 'Nom / raison sociale', type: 'texte', requis: true, pleineLargeur: true },
    {
      nom: 'compte_id',
      libelle: 'Compte collectif',
      type: 'reference',
      requis: true,
      source: { endpoint: '/comptes', parDossier: true, params: { filtre: { collectif: 1 }, sort: 'numero' }, libelle: libelleCompte },
    },
    {
      nom: 'matricule_fiscal',
      libelle: 'Matricule fiscal',
      type: 'texte',
      majuscules: true,
      placeholder: '1234567/A/M/000',
      motif: { regex: /^\d{7}[A-Za-z]?\/[A-Za-z]\/[A-Za-z]\/\d{3}$/, message: 'Format attendu : 1234567/A/M/000.' },
    },
    { nom: 'adresse', libelle: 'Adresse', type: 'texte', pleineLargeur: true },
    { nom: 'telephone', libelle: 'Téléphone', type: 'texte' },
    { nom: 'email', libelle: 'Email', type: 'texte' },
    { nom: 'delai_paiement_jours', libelle: 'Délai de paiement (jours)', type: 'nombre' },
    { nom: 'actif', libelle: 'Actif', type: 'case' },
  ],
  defauts: { type: 'client', actif: true },
  triDefaut: 'code',
  filtres: [{ nom: 'type', libelle: 'Type', options: TYPES_TIERS }],
  libelleElement: (l) => `${l.code} ${l.nom}`,
  cleVue: 'tiers',
}

/* ------------------------------------------------------------------ */
/* Taux de taxes                                                       */
/* ------------------------------------------------------------------ */

const date = (v: unknown) => (v ? String(v).slice(0, 10).split('-').reverse().join('/') : '—')

export const tauxTaxes: CrudConfig<L> = {
  titre: 'Taux de taxes',
  description: 'Aucun taux n’est codé en dur : chaque version a une période de validité. Pour changer un taux, clôturez la version en cours puis créez-en une nouvelle.',
  endpoint: '/taux-taxes',
  ecriture: 'cabinet',
  colonnes: [
    col('code', 'Code', { tri: true, cell: (l) => code(l), masquable: false }),
    col('libelle', 'Libellé', { tri: true }),
    col('type', 'Type', { cell: (l) => libelleDe(TYPES_TAXE, l.type) }),
    col('taux', 'Taux / montant', {
      align: 'right',
      cell: (l) => (l.montant_fixe !== null ? `${formatMontant(String(l.montant_fixe))} DT` : `${Number(l.taux).toLocaleString('fr-FR')} %`),
    }),
    col('compte_numero', 'Compte', { cell: (l) => (l.compte_numero ? code(l, 'compte_numero') : '—') }),
    col('effet_debut', 'Début', { tri: true, cell: (l) => date(l.effet_debut) }),
    col('effet_fin', 'Fin', { cell: (l) => (l.effet_fin ? date(l.effet_fin) : <Badge ton="succes">En vigueur</Badge>) }),
  ],
  champs: [
    { nom: 'code', libelle: 'Code', type: 'texte', requis: true, majuscules: true },
    { nom: 'libelle', libelle: 'Libellé', type: 'texte', requis: true },
    { nom: 'type', libelle: 'Type', type: 'liste', requis: true, options: TYPES_TAXE },
    { nom: 'taux', libelle: 'Taux (%)', type: 'decimal', visible: (v) => v.type !== 'timbre_fiscal' },
    { nom: 'montant_fixe', libelle: 'Montant fixe (DT)', type: 'decimal', visible: (v) => v.type === 'timbre_fiscal' },
    { nom: 'compte_numero', libelle: 'Compte associé', type: 'texte', motif: MOTIF_COMPTE, aide: 'Numéro résolu dans le plan de chaque dossier.' },
    { nom: 'effet_debut', libelle: "Début d'effet", type: 'date', requis: true },
    { nom: 'effet_fin', libelle: "Fin d'effet", type: 'date' },
  ],
  defauts: { type: 'tva' },
  triDefaut: 'code',
  filtres: [{ nom: 'type', libelle: 'Type', options: TYPES_TAXE }],
  libelleElement: (l) => String(l.libelle),
  cleVue: 'taux-taxes',
}
