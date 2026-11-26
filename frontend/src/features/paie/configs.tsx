import type { ColumnDef } from '@tanstack/react-table'
import type { CrudConfig } from '@/components/crud/CrudPage'
import type { Champ, OptionListe } from '@/components/crud/champs'
import { Badge } from '@/components/ui/select'
import type { Ligne } from '@/lib/crud'
import { formatMontant } from '@/lib/money'

/* Listes de valeurs (miroir des Enums PHP du domaine Payroll) */

const opts = (o: Record<string, string>): OptionListe[] => Object.entries(o).map(([valeur, libelle]) => ({ valeur, libelle }))
const libelleDe = (options: OptionListe[], v: unknown) => options.find((o) => o.valeur === String(v))?.libelle ?? String(v ?? '')

export const FORMULES = opts({
  NB: 'Nombre × Base',
  NT: 'Nombre × Taux',
  NBT: 'Nombre × Base × Taux',
  BT: 'Base × Taux',
  N_B: 'Nombre / Base',
  N_T: 'Nombre / Taux',
  N_B_T: 'Nombre / Base / Taux',
  B_T: 'Base / Taux',
  N_B_XT: 'Nombre / Base × Taux',
  NB_T: 'Nombre × Base / Taux',
  T_B: 'Taux / Base',
  T_N: 'Taux / Nombre',
  T_N_B: 'Taux / Nombre / Base',
  T_N_XB: 'Taux / Nombre × Base',
  MONTANT: 'Montant tel quel',
  N: 'Nombre',
})
/** Termes utilisés par chaque formule (pour n'afficher que les champs utiles). */
const TERMES: Record<string, string[]> = {
  NB: ['nombre', 'base'],
  N_B: ['nombre', 'base'],
  NT: ['nombre', 'taux'],
  N_T: ['nombre', 'taux'],
  T_N: ['nombre', 'taux'],
  BT: ['base', 'taux'],
  B_T: ['base', 'taux'],
  T_B: ['base', 'taux'],
  MONTANT: ['base'],
  N: ['nombre'],
}
const utilise = (terme: string) => (v: Record<string, unknown>) => (TERMES[String(v.formule)] ?? ['nombre', 'base', 'taux']).includes(terme)

export const SENS_RUBRIQUE = opts({ gain: 'Gain', retenue: 'Retenue', patronal: 'Charge patronale', info: 'Sous-total / info' })
export const TYPES_RUBRIQUE = opts({ brut: 'Brut', non_soumis: 'Non soumis', cotisation: 'Cotisation', impot: 'Impôt', sous_total: 'Sous-total' })
const CONTRIBUTIONS = opts({ '1': '[+] Ajoute', '0': 'Non', '-1': '[−] Retranche' })
export const LISTES_PAIE = opts({
  qualification: 'Qualifications',
  fonction: 'Fonctions',
  departement: 'Départements',
  type_contrat: 'Types de contrat',
  etablissement: 'Établissements',
  motif_depart: 'Motifs de départ',
  nature_absence: "Natures d'absence",
})

type L = Ligne & Record<string, unknown>

function col(id: string, header: string, o: { cell?: (l: L) => React.ReactNode; align?: 'right'; tri?: boolean } = {}): ColumnDef<L, unknown> {
  return {
    id,
    accessorKey: id,
    header,
    enableSorting: o.tri ?? false,
    meta: { align: o.align },
    cell: o.cell ? ({ row }) => o.cell!(row.original) : ({ getValue }) => (getValue() as string | null) ?? '—',
  }
}
const code = (l: L, cle = 'code') => <span className="font-mono font-medium">{String(l[cle])}</span>
const oui = (v: unknown) => (v ? <Badge ton="succes">Oui</Badge> : <span className="text-ink-muted">—</span>)
const signe = (v: unknown) => (Number(v) > 0 ? <span className="font-mono text-emerald-700 dark:text-emerald-400">+</span> : Number(v) < 0 ? <span className="font-mono text-danger">−</span> : <span className="text-ink-muted">·</span>)
const pct = (v: unknown) => `${Number(v).toLocaleString('fr-FR', { maximumFractionDigits: 4 })} %`
const date = (v: unknown) => (v ? String(v).slice(0, 10).split('-').reverse().join('/') : '—')

const MOTIF_CODE = { regex: /^[A-Za-z0-9_]{1,20}$/, message: 'Lettres, chiffres et _ (20 max).' }
const MOTIF_TERME = { regex: /^(-?\d+([.,]\d+)?|[A-Za-z][A-Za-z0-9_]*)$/, message: "Code d'opérande ou nombre." }

/* ------------------------------------------------------------------ */

export const memos: CrudConfig<L> = {
  titre: 'Gestion Mémos',
  description: 'Catégories de classement des opérandes et des rubriques.',
  endpoint: '/paie/memos',
  parDossier: true,
  ecriture: 'dossier',
  colonnes: [col('code', 'Code', { cell: (l) => code(l), tri: true }), col('libelle', 'Libellé', { tri: true })],
  champs: [
    { nom: 'code', libelle: 'Code', type: 'texte', requis: true, majuscules: true, motif: MOTIF_CODE },
    { nom: 'libelle', libelle: 'Libellé', type: 'texte', requis: true },
  ],
  defauts: {},
  triDefaut: 'code',
  libelleElement: (l) => String(l.code),
  cleVue: 'paie-memos',
}

export const tauxSociaux: CrudConfig<L> = {
  titre: 'Taux sociaux',
  description: 'Taux CNSS par régime et autres contributions, avec période de validité. Pour changer un taux, clôturez la version en cours et créez-en une nouvelle.',
  endpoint: '/taux-sociaux',
  ecriture: 'cabinet',
  colonnes: [
    col('code', 'Code', { cell: (l) => code(l), tri: true }),
    col('libelle', 'Libellé', { tri: true }),
    col('taux_salarial', 'Taux salarial', { align: 'right', cell: (l) => pct(l.taux_salarial) }),
    col('taux_patronal', 'Taux patronal', { align: 'right', cell: (l) => pct(l.taux_patronal) }),
    col('effet_debut', 'Début', { cell: (l) => date(l.effet_debut), tri: true }),
    col('effet_fin', 'Fin', { cell: (l) => (l.effet_fin ? date(l.effet_fin) : <Badge ton="succes">En vigueur</Badge>) }),
  ],
  champs: [
    { nom: 'code', libelle: 'Code', type: 'texte', requis: true, majuscules: true, motif: MOTIF_CODE, aide: 'Le régime d’un salarié désigne ce code (ex. CNSS_RG).' },
    { nom: 'libelle', libelle: 'Libellé', type: 'texte', requis: true },
    { nom: 'taux_salarial', libelle: 'Taux salarial (%)', type: 'decimal', requis: true },
    { nom: 'taux_patronal', libelle: 'Taux patronal (%)', type: 'decimal', requis: true },
    { nom: 'effet_debut', libelle: "Début d'effet", type: 'date', requis: true },
    { nom: 'effet_fin', libelle: "Fin d'effet", type: 'date' },
  ],
  defauts: { taux_salarial: '0', taux_patronal: '0' },
  triDefaut: 'code',
  libelleElement: (l) => String(l.libelle),
  cleVue: 'taux-sociaux',
}

export const listesPaie: CrudConfig<L> = {
  titre: 'Listes de paramétrage',
  description: 'Valeurs proposées dans la fiche salarié.',
  endpoint: '/paie/listes',
  parDossier: true,
  ecriture: 'dossier',
  colonnes: [col('type', 'Liste', { cell: (l) => libelleDe(LISTES_PAIE, l.type) }), col('libelle', 'Valeur', { tri: true })],
  champs: [
    { nom: 'type', libelle: 'Liste', type: 'liste', requis: true, options: LISTES_PAIE },
    { nom: 'libelle', libelle: 'Valeur', type: 'texte', requis: true },
  ],
  defauts: { type: 'qualification' },
  triDefaut: 'libelle',
  filtres: [{ nom: 'type', libelle: 'Liste', options: LISTES_PAIE }],
  libelleElement: (l) => String(l.libelle),
  cleVue: 'listes-paie',
}

const terme = (nom: 'nombre' | 'base' | 'taux', libelle: string): Champ => ({
  nom,
  libelle,
  type: 'texte',
  majuscules: true,
  motif: MOTIF_TERME,
  visible: utilise(nom),
  placeholder: "Code d'opérande ou nombre",
})

export const rubriques: CrudConfig<L> = {
  titre: 'Gestion Rubriques',
  description:
    'Chaque rubrique calcule un montant avec sa formule (Nombre, Base, Taux en %), puis l’ajoute (+), le retranche (−) ou l’ignore dans les cinq cumuls du bulletin. Les rubriques sont calculées dans l’ordre.',
  endpoint: '/paie/rubriques',
  parDossier: true,
  ecriture: 'dossier',
  colonnes: [
    col('ordre', 'Ordre', { align: 'right', tri: true }),
    col('code', 'Code', { cell: (l) => code(l), tri: true }),
    col('libelle', 'Libellé', { tri: true }),
    col('sens', 'Sens', { cell: (l) => libelleDe(SENS_RUBRIQUE, l.sens) }),
    col('formule', 'Formule', { cell: (l) => <span className="text-xs">{libelleDe(FORMULES, l.formule)}</span> }),
    col('termes', 'Nombre · Base · Taux', {
      cell: (l) => <span className="font-mono text-xs">{[l.nombre, l.base, l.taux].map((t) => (t ? String(t) : '·')).join('  ')}</span>,
    }),
    col('c_brut', 'Brut', { cell: (l) => signe(l.c_brut) }),
    col('c_cot_sal', 'Cot. sal.', { cell: (l) => signe(l.c_cot_sal) }),
    col('c_cot_pat', 'Cot. pat.', { cell: (l) => signe(l.c_cot_pat) }),
    col('c_imposable', 'Imposable', { cell: (l) => signe(l.c_imposable) }),
    col('c_net', 'Net', { cell: (l) => signe(l.c_net) }),
    col('actif', 'Active', { cell: (l) => oui(l.actif) }),
  ],
  champs: [
    { nom: 'code', libelle: 'Code', type: 'texte', requis: true, majuscules: true, motif: MOTIF_CODE },
    { nom: 'libelle', libelle: 'Libellé', type: 'texte', requis: true },
    { nom: 'ordre', libelle: 'Ordre de calcul', type: 'nombre', requis: true },
    { nom: 'type', libelle: 'Type', type: 'liste', requis: true, options: TYPES_RUBRIQUE },
    { nom: 'sens', libelle: 'Montant', type: 'liste', requis: true, options: SENS_RUBRIQUE },
    { nom: 'memo', libelle: 'Mémo', type: 'texte', majuscules: true },
    { nom: 'formule', libelle: 'Formule', type: 'liste', requis: true, options: FORMULES, pleineLargeur: true },
    terme('nombre', 'Nombre'),
    terme('base', 'Base'),
    terme('taux', 'Taux (%)'),
    { nom: 'c_brut', libelle: 'Brut', type: 'liste', requis: true, options: CONTRIBUTIONS },
    { nom: 'c_cot_sal', libelle: 'Cotisations salariales', type: 'liste', requis: true, options: CONTRIBUTIONS },
    { nom: 'c_cot_pat', libelle: 'Cotisations patronales', type: 'liste', requis: true, options: CONTRIBUTIONS },
    { nom: 'c_imposable', libelle: 'Net imposable', type: 'liste', requis: true, options: CONTRIBUTIONS },
    { nom: 'c_net', libelle: 'Net à payer', type: 'liste', requis: true, options: CONTRIBUTIONS },
    { nom: 'imprimable', libelle: 'Imprimable sur le bulletin', type: 'case' },
    { nom: 'actif', libelle: 'Active', type: 'case' },
  ],
  defauts: { type: 'brut', sens: 'gain', formule: 'MONTANT', ordre: 100, c_brut: '1', c_cot_sal: '0', c_cot_pat: '0', c_imposable: '1', c_net: '1', imprimable: true, actif: true },
  triDefaut: 'ordre',
  filtres: [
    { nom: 'sens', libelle: 'Sens', options: SENS_RUBRIQUE },
    { nom: 'type', libelle: 'Type', options: TYPES_RUBRIQUE },
  ],
  libelleElement: (l) => `${l.code} ${l.libelle}`,
  cleVue: 'rubriques-paie',
}

const REGIMES = opts({ CNSS_RG: 'CNSS régime général', CNSS_KARAMA: 'Karama', CNSS_CIVP: 'CIVP' })

export const salaries: CrudConfig<L> = {
  titre: 'Gestion des salariés',
  endpoint: '/paie/salaries',
  parDossier: true,
  ecriture: 'dossier',
  colonnes: [
    col('matricule', 'Matricule', { cell: (l) => code(l, 'matricule'), tri: true }),
    col('nom', 'Nom', { tri: true, cell: (l) => `${l.nom} ${l.prenom}` }),
    col('fonction', 'Fonction'),
    col('date_embauche', 'Embauche', { cell: (l) => date(l.date_embauche), tri: true }),
    col('type_contrat', 'Contrat'),
    col('salaire_base', 'Salaire de base', { align: 'right', cell: (l) => formatMontant(String(l.salaire_base)) }),
    col('situation', 'Situation', { cell: (l) => `${l.chef_famille ? 'Chef de famille' : '—'}${Number(l.enfants_charge) ? ` · ${l.enfants_charge} enf.` : ''}` }),
    col('date_sortie', 'Sortie', { cell: (l) => (l.date_sortie ? <Badge ton="alerte">{date(l.date_sortie)}</Badge> : '—') }),
  ],
  champs: [
    { nom: 'matricule', libelle: 'Matricule', type: 'texte', requis: true, majuscules: true },
    { nom: 'nom', libelle: 'Nom', type: 'texte', requis: true },
    { nom: 'prenom', libelle: 'Prénom', type: 'texte', requis: true },
    { nom: 'cin', libelle: 'CIN', type: 'texte', motif: { regex: /^\d{8}$/, message: '8 chiffres.' } },
    { nom: 'date_naissance', libelle: 'Date de naissance', type: 'date' },
    { nom: 'matricule_cnss', libelle: 'Matricule CNSS', type: 'texte' },
    { nom: 'date_embauche', libelle: "Date d'embauche", type: 'date', requis: true },
    { nom: 'date_sortie', libelle: 'Date de sortie', type: 'date' },
    { nom: 'qualification', libelle: 'Qualification', type: 'texte' },
    { nom: 'fonction', libelle: 'Fonction', type: 'texte' },
    { nom: 'departement', libelle: 'Département', type: 'texte' },
    { nom: 'type_contrat', libelle: 'Type de contrat', type: 'texte' },
    { nom: 'convention_id', libelle: 'Convention collective', type: 'reference', source: { endpoint: '/conventions-collectives', libelle: (r) => String(r.libelle) } },
    { nom: 'categorie', libelle: 'Catégorie', type: 'texte', majuscules: true },
    { nom: 'echelon', libelle: 'Échelon', type: 'texte' },
    { nom: 'regime', libelle: 'Régime social', type: 'liste', requis: true, options: REGIMES, aide: 'Code de taux social appliqué (CNSS).' },
    { nom: 'type_paie', libelle: 'Type de paie', type: 'liste', requis: true, options: opts({ mensuelle: 'Mensuelle', horaire: 'Horaire' }) },
    { nom: 'salaire_base', libelle: 'Salaire de base (DT)', type: 'decimal', requis: true },
    { nom: 'taux_horaire', libelle: 'Taux horaire (DT)', type: 'decimal', visible: (v) => v.type_paie === 'horaire' },
    { nom: 'heures_mensuelles', libelle: 'Heures mensuelles', type: 'decimal', aide: 'Vide : valeur du paramétrage (173,33).' },
    {
      nom: 'modele_bulletin_id',
      libelle: 'Modèle de bulletin',
      type: 'reference',
      source: { endpoint: '/paie/modeles-bulletin', parDossier: true, libelle: (r) => `${r.code} — ${r.libelle}` },
      aide: 'Vide : toutes les rubriques actives.',
    },
    { nom: 'chef_famille', libelle: 'Chef de famille', type: 'case' },
    { nom: 'enfants_charge', libelle: 'Enfants à charge (étudiants compris)', type: 'nombre', aide: 'Moins de 20 ans, ou étudiants ; hors enfants infirmes.' },
    { nom: 'enfants_etudiants', libelle: 'dont étudiants sans bourse', type: 'nombre', aide: 'Moins de 25 ans : 1 000 DT au lieu de 100 (art. 40).' },
    { nom: 'enfants_handicapes', libelle: 'Enfants infirmes', type: 'nombre', aide: 'En plus des enfants à charge : 2 000 DT chacun, quel que soit le rang.' },
    { nom: 'rib', libelle: 'RIB', type: 'texte', motif: { regex: /^\d{20}$/, message: '20 chiffres.' } },
    { nom: 'banque', libelle: 'Banque', type: 'texte' },
    { nom: 'actif', libelle: 'Actif', type: 'case' },
  ],
  defauts: { regime: 'CNSS_RG', type_paie: 'mensuelle', salaire_base: '0', enfants_charge: '0', enfants_etudiants: '0', enfants_handicapes: '0', chef_famille: false, actif: true },
  triDefaut: 'matricule',
  libelleElement: (l) => `${l.matricule} ${l.nom} ${l.prenom}`,
  cleVue: 'salaries',
}

/* ------------------------------------------------------------------ */
/* Phase 8b                                                            */
/* ------------------------------------------------------------------ */

export const NATURES_CONGE = opts({
  conge_paye: 'Congé payé',
  maladie: 'Congé maladie',
  absence_payee: 'Absence autorisée payée',
  absence_non_payee: 'Absence non payée',
  sans_solde: 'Congé sans solde',
})
const STATUTS_CONGE = opts({ demande: 'Demande', valide: 'Validé', refuse: 'Refusé' })
const salarieRef = (r: Record<string, unknown>) => `${r.matricule} — ${r.nom} ${r.prenom}`

export const conges: CrudConfig<L> = {
  titre: 'Congés et absences',
  description: 'Les absences non payées validées sont retenues automatiquement sur le bulletin du mois (jours ouvrés). Les congés payés réduisent le solde.',
  endpoint: '/paie/conges',
  parDossier: true,
  ecriture: 'dossier',
  colonnes: [
    col('salarie', 'Salarié', { cell: (l) => { const s = l.salarie as Record<string, unknown> | null; return s ? `${s.matricule} ${s.nom} ${s.prenom}` : '—' } }),
    col('nature', 'Nature', { cell: (l) => libelleDe(NATURES_CONGE, l.nature) }),
    col('date_debut', 'Du', { cell: (l) => date(l.date_debut), tri: true }),
    col('date_fin', 'Au', { cell: (l) => date(l.date_fin) }),
    col('jours', 'Jours', { align: 'right', cell: (l) => Number(l.jours).toLocaleString('fr-FR') }),
    col('statut', 'Statut', { cell: (l) => <Badge ton={l.statut === 'valide' ? 'succes' : l.statut === 'refuse' ? 'neutre' : 'alerte'}>{libelleDe(STATUTS_CONGE, l.statut)}</Badge> }),
    col('commentaire', 'Commentaire'),
  ],
  champs: [
    { nom: 'salarie_id', libelle: 'Salarié', type: 'reference', requis: true, pleineLargeur: true, source: { endpoint: '/paie/salaries', parDossier: true, params: { sort: 'matricule' }, libelle: salarieRef } },
    { nom: 'nature', libelle: 'Nature', type: 'liste', requis: true, options: NATURES_CONGE },
    { nom: 'statut', libelle: 'Statut', type: 'liste', requis: true, options: STATUTS_CONGE },
    { nom: 'date_debut', libelle: 'Du', type: 'date', requis: true },
    { nom: 'date_fin', libelle: 'Au', type: 'date', requis: true },
    { nom: 'jours', libelle: 'Jours', type: 'decimal', aide: 'Vide : jours ouvrés calculés (dimanche chômé).' },
    { nom: 'commentaire', libelle: 'Commentaire', type: 'texte', pleineLargeur: true },
  ],
  defauts: { nature: 'conge_paye', statut: 'valide' },
  triDefaut: 'date_debut',
  filtres: [
    { nom: 'nature', libelle: 'Nature', options: NATURES_CONGE },
    { nom: 'statut', libelle: 'Statut', options: STATUTS_CONGE },
  ],
  libelleElement: (l) => `${libelleDe(NATURES_CONGE, l.nature)} du ${date(l.date_debut)}`,
  cleVue: 'conges',
}

export const integrationPaie: CrudConfig<L> = {
  titre: 'Modèle Intégration paie',
  description: 'Pour chaque rubrique (ou le net à payer, source NET), le total du mois est porté au débit et/ou au crédit des comptes indiqués.',
  endpoint: '/paie/integration',
  parDossier: true,
  ecriture: 'dossier',
  colonnes: [
    col('source', 'Rubrique', { cell: (l) => code(l, 'source'), tri: true }),
    col('libelle', 'Libellé'),
    col('compte_debit', 'Compte débité', { cell: (l) => (l.compte_debit ? code(l, 'compte_debit') : '—') }),
    col('compte_credit', 'Compte crédité', { cell: (l) => (l.compte_credit ? code(l, 'compte_credit') : '—') }),
  ],
  champs: [
    { nom: 'source', libelle: 'Rubrique (code) ou NET', type: 'texte', requis: true, majuscules: true, motif: MOTIF_CODE },
    { nom: 'libelle', libelle: 'Libellé', type: 'texte' },
    { nom: 'compte_debit', libelle: 'Compte débité', type: 'texte', motif: { regex: /^[1-7]\d{1,9}$/, message: 'Numéro de compte du plan.' } },
    { nom: 'compte_credit', libelle: 'Compte crédité', type: 'texte', motif: { regex: /^[1-7]\d{1,9}$/, message: 'Numéro de compte du plan.' } },
  ],
  defauts: {},
  triDefaut: 'source',
  libelleElement: (l) => String(l.source),
  cleVue: 'integration-paie',
}

export const conventions: CrudConfig<L> = {
  titre: 'Conventions collectives',
  endpoint: '/conventions-collectives',
  ecriture: 'cabinet',
  colonnes: [col('code', 'Code', { cell: (l) => code(l), tri: true }), col('libelle', 'Libellé', { tri: true })],
  champs: [
    { nom: 'code', libelle: 'Code', type: 'texte', requis: true, majuscules: true, motif: { regex: /^[A-Za-z0-9_]{1,30}$/, message: 'Lettres, chiffres et _.' } },
    { nom: 'libelle', libelle: 'Libellé', type: 'texte', requis: true, pleineLargeur: true },
  ],
  defauts: {},
  triDefaut: 'code',
  libelleElement: (l) => String(l.libelle),
  cleVue: 'conventions',
}

export const grillesSalaires: CrudConfig<L> = {
  titre: 'Grilles de salaires',
  description: 'Salaire de base minimal par catégorie et échelon, à partir d’une date (revalorisations).',
  endpoint: '/grilles-salaires',
  ecriture: 'cabinet',
  colonnes: [
    col('convention', 'Convention', { cell: (l) => String((l.convention as Record<string, unknown> | null)?.code ?? '—') }),
    col('categorie', 'Catégorie', { tri: true }),
    col('echelon', 'Échelon', { tri: true }),
    col('salaire_base', 'Salaire de base', { align: 'right', cell: (l) => formatMontant(String(l.salaire_base)) }),
    col('effet_debut', 'À partir du', { cell: (l) => date(l.effet_debut), tri: true }),
  ],
  champs: [
    { nom: 'convention_id', libelle: 'Convention', type: 'reference', requis: true, pleineLargeur: true, source: { endpoint: '/conventions-collectives', libelle: (r) => `${r.code} — ${r.libelle}` } },
    { nom: 'categorie', libelle: 'Catégorie', type: 'texte', requis: true, majuscules: true },
    { nom: 'echelon', libelle: 'Échelon', type: 'texte', requis: true },
    { nom: 'salaire_base', libelle: 'Salaire de base (DT)', type: 'decimal', requis: true },
    { nom: 'effet_debut', libelle: 'À partir du', type: 'date', requis: true },
  ],
  defauts: {},
  triDefaut: 'categorie',
  libelleElement: (l) => `${l.categorie}/${l.echelon}`,
  cleVue: 'grilles-salaires',
}
