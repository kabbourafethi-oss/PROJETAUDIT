import type { CrudConfig } from '@/components/crud/CrudPage'
import type { OptionListe } from '@/components/crud/champs'
import { Badge } from '@/components/ui/select'
import type { Ligne } from '@/lib/crud'
import { NATURES } from './api'

type L = Ligne & Record<string, unknown>

const NATURES_OPTIONS: OptionListe[] = Object.entries(NATURES).map(([valeur, libelle]) => ({ valeur, libelle }))

/** Comptabilité générale → Types de documents (référentiel du cabinet). */
export const typesDocuments: CrudConfig<L> = {
  titre: 'Types de documents',
  description: 'Types des pièces reçues, rangés dans les familles du classeur. La nature permet de proposer l’écriture (achat, vente, avoirs) à partir de la lecture OCR.',
  endpoint: '/types-documents',
  ecriture: 'cabinet',
  colonnes: [
    { accessorKey: 'code', header: 'Code', cell: ({ row }) => <span className="font-mono text-xs">{String(row.original.code)}</span> },
    { accessorKey: 'libelle', header: 'Libellé' },
    { id: 'famille', header: 'Famille', cell: ({ row }) => String((row.original.famille as { libelle?: string } | null)?.libelle ?? '—') },
    { accessorKey: 'nature', header: 'Proposition d’écriture', cell: ({ row }) => (row.original.nature ? NATURES[String(row.original.nature)] : '—') },
    { accessorKey: 'journal_code', header: 'Journal', cell: ({ row }) => String(row.original.journal_code ?? '—') },
    { accessorKey: 'actif', header: 'État', cell: ({ row }) => (row.original.actif ? <Badge ton="succes">Actif</Badge> : <Badge>Inactif</Badge>) },
  ],
  champs: [
    { nom: 'code', libelle: 'Code', type: 'texte', requis: true, majuscules: true },
    { nom: 'libelle', libelle: 'Libellé', type: 'texte', requis: true },
    { nom: 'famille_document_id', libelle: 'Famille', type: 'reference', source: { endpoint: '/familles-documents', libelle: (r) => String(r.libelle) } },
    { nom: 'nature', libelle: 'Proposition d’écriture', type: 'liste', options: NATURES_OPTIONS },
    { nom: 'journal_code', libelle: 'Journal proposé', type: 'texte', majuscules: true, aide: 'Vide : journal de la famille.' },
    { nom: 'actif', libelle: 'Actif', type: 'case' },
  ],
  defauts: { actif: true },
  triDefaut: 'code',
  libelleElement: (l) => String(l.libelle),
  cleVue: 'types-documents',
}
