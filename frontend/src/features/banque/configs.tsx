import type { ColumnDef } from '@tanstack/react-table'
import type { CrudConfig } from '@/components/crud/CrudPage'
import type { Champ } from '@/components/crud/champs'
import { Badge } from '@/components/ui/select'
import type { Ligne } from '@/lib/crud'

/* Écrans de paramétrage bancaire (moteur CRUD générique) */

type L = Ligne & Record<string, unknown>

function col(id: string, header: string, cell?: (l: L) => React.ReactNode, tri = false): ColumnDef<L, unknown> {
  return {
    id,
    accessorKey: id,
    header,
    enableSorting: tri,
    cell: cell ? ({ row }) => cell(row.original) : ({ getValue }) => (getValue() as string | null) ?? '—',
  }
}

const libelleCompte = (r: Record<string, unknown>) => `${r.numero} — ${r.libelle}`
const ref = (l: L, cle: string, champ = 'numero') => ((l[cle] as Record<string, string> | null)?.[champ] ?? '—')

/* Formats de relevés (cabinet) ------------------------------------------------ */

const CHAMPS_MAPPING = ['date', 'libelle', 'reference', 'debit', 'credit', 'montant', 'solde'] as const
const LIBELLES_MAPPING: Record<string, string> = {
  date: 'Colonne date',
  libelle: 'Colonne libellé',
  reference: 'Colonne référence',
  debit: 'Colonne débit (sorties)',
  credit: 'Colonne crédit (entrées)',
  montant: 'Colonne montant signé',
  solde: 'Colonne solde',
}

export const formatsReleves: CrudConfig<L> = {
  titre: 'Formats de relevés',
  description: 'Correspondance entre les colonnes du fichier de la banque et les champs du relevé. Indiquez le nom exact des en-têtes.',
  endpoint: '/formats-releves',
  ecriture: 'cabinet',
  colonnes: [
    col('code', 'Code', (l) => <span className="font-mono font-medium">{String(l.code)}</span>, true),
    col('libelle', 'Libellé', undefined, true),
    col('banque', 'Banque'),
    col('format_date', 'Format de date'),
    col('montant_signe', 'Montant', (l) => (l.montant_signe ? <Badge ton="accent">Signé</Badge> : <Badge>Débit / crédit</Badge>)),
  ],
  champs: [
    { nom: 'code', libelle: 'Code', type: 'texte', requis: true, majuscules: true },
    { nom: 'libelle', libelle: 'Libellé', type: 'texte', requis: true },
    { nom: 'banque', libelle: 'Banque', type: 'texte' },
    {
      nom: 'separateur',
      libelle: 'Séparateur CSV',
      type: 'liste',
      options: [
        { valeur: ';', libelle: 'Point-virgule ;' },
        { valeur: ',', libelle: 'Virgule ,' },
        { valeur: '|', libelle: 'Barre |' },
      ],
      aide: 'Vide = détection automatique.',
    },
    { nom: 'ligne_entete', libelle: "Ligne des en-têtes", type: 'nombre', requis: true },
    {
      nom: 'format_date',
      libelle: 'Format de date',
      type: 'liste',
      requis: true,
      options: [
        { valeur: 'd/m/Y', libelle: 'JJ/MM/AAAA' },
        { valeur: 'd-m-Y', libelle: 'JJ-MM-AAAA' },
        { valeur: 'd.m.Y', libelle: 'JJ.MM.AAAA' },
        { valeur: 'Y-m-d', libelle: 'AAAA-MM-JJ' },
        { valeur: 'd/m/y', libelle: 'JJ/MM/AA' },
      ],
    },
    { nom: 'montant_signe', libelle: 'Une seule colonne montant (+ entrée / − sortie)', type: 'case', pleineLargeur: true },
    ...CHAMPS_MAPPING.map<Champ>((c) => ({
      nom: `map_${c}`,
      libelle: LIBELLES_MAPPING[c]!,
      type: 'texte',
      requis: c === 'date' || c === 'libelle',
      visible: (v) => (c === 'montant' ? !!v.montant_signe : c === 'debit' || c === 'credit' ? !v.montant_signe : true),
    })),
  ],
  defauts: { ligne_entete: 1, format_date: 'd/m/Y', montant_signe: false, map_date: 'Date', map_libelle: 'Libellé', map_debit: 'Débit', map_credit: 'Crédit', map_solde: 'Solde' },
  // Le formulaire manipule des champs plats map_* ; l'API attend un objet « mapping »
  adapterFormulaire: (l) => ({
    ...l,
    ...Object.fromEntries(Object.entries((l.mapping as Record<string, string> | undefined) ?? {}).map(([k, v]) => [`map_${k}`, v])),
  }),
  adapterApi: (d) => {
    const mapping: Record<string, unknown> = {}
    const reste: Record<string, unknown> = {}
    for (const [k, v] of Object.entries(d)) {
      if (k.startsWith('map_')) mapping[k.slice(4)] = v
      else reste[k] = v
    }
    return { ...reste, mapping }
  },
  triDefaut: 'code',
  libelleElement: (l) => String(l.libelle),
  cleVue: 'formats-releves',
}

/* Comptes bancaires (dossier) ------------------------------------------------- */

export const comptesBancaires: CrudConfig<L> = {
  titre: 'Comptes bancaires',
  description: 'Chaque compte bancaire relie un RIB à un compte de banque (532x), à un journal de banque et à un format de relevé.',
  endpoint: '/comptes-bancaires',
  parDossier: true,
  ecriture: 'dossier',
  colonnes: [
    col('libelle', 'Libellé', undefined, true),
    col('banque', 'Banque', undefined, true),
    col('rib', 'RIB', (l) => <span className="font-mono text-xs">{String(l.rib ?? '—')}</span>),
    col('compte', 'Compte', (l) => <span className="font-mono">{ref(l, 'compte')}</span>),
    col('journal', 'Journal', (l) => <span className="font-mono">{ref(l, 'journal', 'code')}</span>),
    col('format', 'Format', (l) => ref(l, 'format', 'code')),
    col('actif', 'Actif', (l) => (l.actif ? <Badge ton="succes">Actif</Badge> : <Badge>Inactif</Badge>)),
  ],
  champs: [
    { nom: 'libelle', libelle: 'Libellé', type: 'texte', requis: true },
    { nom: 'banque', libelle: 'Banque', type: 'texte', requis: true },
    { nom: 'rib', libelle: 'RIB (20 chiffres)', type: 'texte', motif: { regex: /^\d{20}$/, message: 'Le RIB comporte 20 chiffres.' }, pleineLargeur: true },
    { nom: 'compte_id', libelle: 'Compte de banque', type: 'reference', requis: true, source: { endpoint: '/comptes', parDossier: true, params: { filtre: { type: 'banque' } }, libelle: libelleCompte } },
    { nom: 'journal_id', libelle: 'Journal de banque', type: 'reference', requis: true, source: { endpoint: '/journaux', parDossier: true, params: { filtre: { type: 'banque' } }, libelle: (r) => `${r.code} — ${r.libelle}` } },
    { nom: 'format_releve_id', libelle: 'Format de relevé', type: 'reference', source: { endpoint: '/formats-releves', libelle: (r) => `${r.code} — ${r.libelle}` } },
    { nom: 'actif', libelle: 'Actif', type: 'case' },
  ],
  defauts: { actif: true },
  triDefaut: 'libelle',
  libelleElement: (l) => String(l.libelle),
  cleVue: 'comptes-bancaires',
}

/* Règles d'affectation (dossier) ---------------------------------------------- */

const MODES = [
  { valeur: 'contient', libelle: 'Contient' },
  { valeur: 'commence', libelle: 'Commence par' },
  { valeur: 'regex', libelle: 'Expression régulière' },
]
const SENS = [
  { valeur: 'tous', libelle: 'Entrées et sorties' },
  { valeur: 'entree', libelle: 'Entrées uniquement' },
  { valeur: 'sortie', libelle: 'Sorties uniquement' },
]

export const reglesAffectation: CrudConfig<L> = {
  titre: "Règles d'affectation",
  description: 'Appliquées aux lignes de relevé importées : la première règle (par priorité croissante) qui correspond au libellé propose le compte, le tiers et le libellé d’écriture.',
  endpoint: '/regles-affectation',
  parDossier: true,
  ecriture: 'dossier',
  colonnes: [
    col('priorite', 'Priorité', undefined, true),
    col('nom', 'Nom', undefined, true),
    col('motif', 'Motif', (l) => (
      <span>
        <span className="text-ink-muted">{MODES.find((m) => m.valeur === l.mode)?.libelle.toLowerCase()} </span>
        <span className="font-mono">« {String(l.motif)} »</span>
      </span>
    )),
    col('sens', 'Sens', (l) => SENS.find((s) => s.valeur === l.sens)?.libelle ?? ''),
    col('compte', 'Compte', (l) => <span className="font-mono">{ref(l, 'compte')}</span>),
    col('tiers', 'Tiers', (l) => ref(l, 'tiers', 'code')),
    col('actif', 'Active', (l) => (l.actif ? <Badge ton="succes">Oui</Badge> : <Badge>Non</Badge>)),
  ],
  champs: [
    { nom: 'nom', libelle: 'Nom', type: 'texte', requis: true },
    { nom: 'priorite', libelle: 'Priorité (1 = prioritaire)', type: 'nombre', requis: true },
    { nom: 'mode', libelle: 'Condition', type: 'liste', requis: true, options: MODES },
    { nom: 'motif', libelle: 'Motif recherché dans le libellé', type: 'texte', requis: true, placeholder: 'COMMISSION' },
    { nom: 'sens', libelle: 'Sens', type: 'liste', requis: true, options: SENS },
    { nom: 'compte_id', libelle: 'Compte de contrepartie', type: 'reference', requis: true, source: { endpoint: '/comptes', parDossier: true, params: { sort: 'numero' }, libelle: libelleCompte } },
    { nom: 'tiers_id', libelle: 'Tiers (compte collectif)', type: 'reference', source: { endpoint: '/tiers', parDossier: true, libelle: (r) => `${r.code} — ${r.nom}` } },
    { nom: 'libelle', libelle: "Libellé d'écriture proposé", type: 'texte' },
    { nom: 'actif', libelle: 'Active', type: 'case' },
  ],
  defauts: { priorite: 100, mode: 'contient', sens: 'tous', actif: true },
  triDefaut: 'priorite',
  libelleElement: (l) => String(l.nom),
  cleVue: 'regles-affectation',
}
