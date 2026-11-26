import type { ColumnDef } from '@tanstack/react-table'
import type { CrudConfig } from '@/components/crud/CrudPage'
import { Badge } from '@/components/ui/select'
import type { Ligne } from '@/lib/crud'

type L = Ligne & Record<string, unknown>

function col(id: string, header: string, cell?: (l: L) => React.ReactNode, tri = false): ColumnDef<L, unknown> {
  return { id, accessorKey: id, header, enableSorting: tri, cell: cell ? ({ row }) => cell(row.original) : ({ getValue }) => (getValue() as string | null) ?? '—' }
}

const METHODES = [
  { valeur: 'lineaire', libelle: 'Linéaire' },
  { valeur: 'degressif', libelle: 'Dégressif' },
]
const methode = (l: L) => (l.methode === 'degressif' ? <Badge ton="accent">Dégressif</Badge> : <Badge>Linéaire</Badge>)
const mono = (v: unknown) => <span className="font-mono">{String(v ?? '—')}</span>
const compte = (l: L, cle: string) => mono((l[cle] as { numero?: string } | null)?.numero)
const libelleCompte = (r: Record<string, unknown>) => `${r.numero} — ${r.libelle}`

/** Modèle de familles d'immobilisation du cabinet (copié dans chaque nouveau dossier). */
export const modeleFamillesImmobilisation: CrudConfig<L> = {
  titre: 'Modèle familles d’immobilisation',
  description: 'Familles proposées à chaque nouveau dossier (copiées si les comptes existent dans son plan comptable).',
  endpoint: '/modeles/familles-immobilisation',
  ecriture: 'cabinet',
  colonnes: [
    col('code', 'Code', (l) => mono(l.code), true),
    col('libelle', 'Libellé', undefined, true),
    col('compte_immobilisation', 'Immobilisation', (l) => mono(l.compte_immobilisation)),
    col('compte_amortissement', 'Amortissement', (l) => mono(l.compte_amortissement)),
    col('compte_dotation', 'Dotation', (l) => mono(l.compte_dotation)),
    col('duree_annees', 'Durée (ans)'),
    col('methode', 'Méthode', methode),
  ],
  champs: [
    { nom: 'code', libelle: 'Code', type: 'texte', requis: true, majuscules: true },
    { nom: 'libelle', libelle: 'Libellé', type: 'texte', requis: true },
    { nom: 'compte_immobilisation', libelle: "Compte d'immobilisation (2…)", type: 'texte', requis: true, motif: { regex: /^2\d{1,9}$/, message: 'Commence par 2.' } },
    { nom: 'compte_amortissement', libelle: "Compte d'amortissement (28…)", type: 'texte', requis: true, motif: { regex: /^28\d{0,8}$/, message: 'Commence par 28.' } },
    { nom: 'compte_dotation', libelle: 'Compte de dotation (68…)', type: 'texte', requis: true, motif: { regex: /^68\d{0,8}$/, message: 'Commence par 68.' } },
    { nom: 'duree_annees', libelle: "Durée d'amortissement (années)", type: 'nombre', requis: true },
    { nom: 'methode', libelle: 'Méthode', type: 'liste', requis: true, options: METHODES },
  ],
  defauts: { methode: 'lineaire', compte_dotation: '681', duree_annees: 5 },
  triDefaut: 'code',
  libelleElement: (l) => String(l.libelle),
  cleVue: 'modele-familles-immo',
}

/** Familles d'immobilisation du dossier. */
export const famillesImmobilisation: CrudConfig<L> = {
  titre: "Familles d'immobilisation",
  description: 'Comptes, durée et méthode proposés par défaut aux fiches de la famille.',
  endpoint: '/familles-immobilisation',
  parDossier: true,
  ecriture: 'dossier',
  colonnes: [
    col('code', 'Code', (l) => mono(l.code), true),
    col('libelle', 'Libellé', undefined, true),
    col('compte_immobilisation', 'Immobilisation', (l) => compte(l, 'compte_immobilisation')),
    col('compte_amortissement', 'Amortissement', (l) => compte(l, 'compte_amortissement')),
    col('compte_dotation', 'Dotation', (l) => compte(l, 'compte_dotation')),
    col('duree_annees', 'Durée (ans)'),
    col('methode', 'Méthode', methode),
  ],
  champs: [
    { nom: 'code', libelle: 'Code', type: 'texte', requis: true, majuscules: true },
    { nom: 'libelle', libelle: 'Libellé', type: 'texte', requis: true },
    { nom: 'compte_immobilisation_id', libelle: "Compte d'immobilisation", type: 'reference', requis: true, source: { endpoint: '/comptes', parDossier: true, params: { filtre: { classe: 2 }, sort: 'numero' }, libelle: libelleCompte } },
    { nom: 'compte_amortissement_id', libelle: "Compte d'amortissement", type: 'reference', requis: true, source: { endpoint: '/comptes', parDossier: true, params: { filtre: { classe: 2 }, search: '28', sort: 'numero' }, libelle: libelleCompte } },
    { nom: 'compte_dotation_id', libelle: 'Compte de dotation', type: 'reference', requis: true, source: { endpoint: '/comptes', parDossier: true, params: { filtre: { classe: 6 }, search: '68', sort: 'numero' }, libelle: libelleCompte } },
    { nom: 'duree_annees', libelle: "Durée d'amortissement (années)", type: 'nombre', requis: true },
    { nom: 'methode', libelle: 'Méthode', type: 'liste', requis: true, options: METHODES },
  ],
  defauts: { methode: 'lineaire', duree_annees: 5 },
  triDefaut: 'code',
  libelleElement: (l) => String(l.libelle),
  cleVue: 'familles-immo',
}
