import type { ColumnDef } from '@tanstack/react-table'
import type { CrudConfig } from '@/components/crud/CrudPage'
import type { OptionListe } from '@/components/crud/champs'
import { Badge } from '@/components/ui/select'
import type { Ligne } from '@/lib/crud'

const opts = (o: Record<string, string>): OptionListe[] => Object.entries(o).map(([valeur, libelle]) => ({ valeur, libelle }))
const libelleDe = (options: OptionListe[], v: unknown) => options.find((o) => o.valeur === String(v))?.libelle ?? String(v ?? '')

export const SECTIONS_DM = opts({ retenue: 'Retenues à la source', tva: 'TVA', taxe: 'Autres taxes' })
const TYPES_MONTANT = opts({ compte: 'Comptes (mouvements du mois)', paie: 'Paie (bulletins validés)', fixe: 'Saisi' })
const TYPES_ASSIETTE = opts({ retenue_taux: 'Déduite de la retenue et du taux', paie: 'Brut de la paie', fixe: 'Saisie', aucune: 'Aucune' })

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

/** Déclaration mensuelle → Configuration DM. */
export const rubriquesDm: CrudConfig<L> = {
  titre: 'Configuration DM',
  description:
    'Une rubrique par ligne du formulaire de déclaration mensuelle. Montant : mouvements des comptes du mois (lignes affectées dans le Suivi DM), cumul des bulletins de paie validés, ou saisie. Assiette : déduite du montant et du taux, brut de la paie, ou saisie.',
  endpoint: '/dm/rubriques',
  parDossier: true,
  ecriture: 'dossier',
  colonnes: [
    col('ordre', 'Ordre', { align: 'right', tri: true }),
    col('code', 'Code', { tri: true, cell: (l) => <span className="font-mono font-medium">{String(l.code)}</span> }),
    col('libelle', 'Libellé', { tri: true }),
    col('code_rapport', 'Code rapport'),
    col('section', 'Section', { cell: (l) => libelleDe(SECTIONS_DM, l.section) }),
    col('type_montant', 'Montant', { cell: (l) => <Badge>{libelleDe(TYPES_MONTANT, l.type_montant).split(' ')[0]}</Badge> }),
    col('comptes', 'Comptes / source', {
      cell: (l) => <span className="font-mono text-xs">{l.type_montant === 'paie' ? `paie : ${l.source_paie}` : ((l.comptes as string[] | null) ?? []).join(', ') || '—'}</span>,
    }),
    col('taux', 'Taux', { align: 'right', cell: (l) => (l.taux !== null ? `${Number(l.taux).toLocaleString('fr-FR')} %` : '—') }),
    col('par_defaut', 'Défaut', { cell: (l) => (l.par_defaut ? <Badge ton="accent">Oui</Badge> : '—') }),
    col('actif', 'Active', { cell: (l) => (l.actif ? <Badge ton="succes">Oui</Badge> : <Badge>Non</Badge>) }),
  ],
  champs: [
    { nom: 'code', libelle: 'Code', type: 'texte', requis: true, majuscules: true, motif: { regex: /^[A-Za-z0-9_]{1,20}$/, message: 'Lettres, chiffres et _.' } },
    { nom: 'code_rapport', libelle: 'Code rapport (ligne du formulaire)', type: 'texte' },
    { nom: 'libelle', libelle: 'Libellé', type: 'texte', requis: true, pleineLargeur: true },
    { nom: 'section', libelle: 'Section', type: 'liste', requis: true, options: SECTIONS_DM },
    { nom: 'ordre', libelle: 'Ordre', type: 'nombre', requis: true },
    { nom: 'type_montant', libelle: 'Montant', type: 'liste', requis: true, options: TYPES_MONTANT },
    { nom: 'type_assiette', libelle: 'Assiette', type: 'liste', requis: true, options: TYPES_ASSIETTE },
    {
      nom: 'comptes',
      libelle: 'Comptes (séparés par des virgules)',
      type: 'texte',
      visible: (v) => v.type_montant !== 'paie',
      aide: 'Numéros ou préfixes du plan, ex. 432 ou 43661, 43662.',
    },
    { nom: 'source_paie', libelle: 'Rubrique de paie source', type: 'texte', majuscules: true, visible: (v) => v.type_montant === 'paie', aide: 'Ex. IRPP, CSS, TFP, FOPROLOS.' },
    { nom: 'sens', libelle: 'Sens', type: 'liste', requis: true, options: opts({ credit: 'Crédit − débit (dettes)', debit: 'Débit − crédit (TVA déductible)' }) },
    { nom: 'signe', libelle: 'Effet sur la TVA due', type: 'liste', options: opts({ '1': 'Ajoute (collectée)', '-1': 'Retranche (déductible)' }), visible: (v) => v.section === 'tva' },
    { nom: 'taux', libelle: 'Taux (%)', type: 'decimal' },
    { nom: 'taux_taxe_code', libelle: 'Code de taux de taxe des lignes', type: 'texte', majuscules: true, aide: 'Lignes portant ce taux (ex. RS_MAR) rattachées à cette rubrique.' },
    { nom: 'par_defaut', libelle: 'Rubrique par défaut de ses comptes', type: 'case' },
    { nom: 'effet_fin', libelle: "Fin d'application", type: 'date' },
    { nom: 'actif', libelle: 'Active', type: 'case' },
  ],
  defauts: { section: 'retenue', ordre: 100, type_montant: 'compte', type_assiette: 'retenue_taux', sens: 'credit', signe: '1', par_defaut: false, actif: true },
  triDefaut: 'ordre',
  filtres: [{ nom: 'section', libelle: 'Section', options: SECTIONS_DM }],
  libelleElement: (l) => `${l.code}`,
  cleVue: 'rubriques-dm',
  adapterFormulaire: (l) => ({ ...l, comptes: ((l.comptes as string[] | null) ?? []).join(', '), signe: String(l.signe ?? 1) }),
  adapterApi: (d) => ({
    ...d,
    comptes: typeof d.comptes === 'string' ? d.comptes.split(/[,;\s]+/).filter(Boolean) : d.type_montant === 'paie' ? null : d.comptes,
    signe: Number(d.signe ?? 1),
  }),
}
