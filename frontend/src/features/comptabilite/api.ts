import { useQuery } from '@tanstack/react-query'
import { http, type Paginated } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'

/* Types partagés par les écrans de comptabilité */

export type CompteRef = { id: number; numero: string; libelle: string; collectif: boolean; type: string; lettrable: boolean; actif: boolean }
export type TiersRef = { id: number; code: string; nom: string; compte_id: number; type: string }
export type JournalRef = {
  id: number
  code: string
  libelle: string
  type: string
  actif: boolean
  numerotation?: 'annuelle' | 'mensuelle'
  controle_doublon?: boolean
  provisoire?: boolean
  integre?: boolean
}
export type OperationTresorerieRef = { id: number; code: string; libelle: string; rubrique: string | null; visible: boolean }

export type LigneEcriture = {
  id?: number
  compte_id: number | null
  compte?: { id: number; numero: string; libelle: string; collectif: boolean } | null
  tiers_id: number | null
  tiers?: { id: number; code: string; nom: string } | null
  libelle: string | null
  debit: string
  credit: string
  echeance: string | null
  operation_tresorerie_id?: number | null
  operation_tresorerie?: { id: number; code: string; libelle: string } | null
  lettre?: boolean
}

export type Ecriture = {
  id: number
  journal_id: number
  journal?: { id: number; code: string; libelle: string }
  numero_piece: number
  mois_numerotation?: number
  date: string
  date_operation?: string | null
  libelle: string
  reference: string | null
  statut: 'brouillard' | 'validee'
  source: string
  contrepassation_de_id: number | null
  total?: string
  lignes?: LigneEcriture[]
}

/** Référentiels du dossier en cours, chargés une fois pour la saisie (autocomplétion). */
function useReferentiel<T>(endpoint: string, params: Record<string, unknown>) {
  const entrepriseId = useContextStore((s) => s.entreprise?.id)
  return useQuery({
    queryKey: ['ressource', endpoint, entrepriseId, 'referentiel'],
    queryFn: async () => (await http.get<Paginated<T>>(endpoint, { params: { per_page: 500, ...params } })).data.data,
    enabled: entrepriseId !== undefined,
    staleTime: 5 * 60_000,
  })
}

export const useComptes = () => useReferentiel<CompteRef>('/comptes', { sort: 'numero' })
export const useTiers = () => useReferentiel<TiersRef>('/tiers', { sort: 'code', 'filtre[actif]': 1 })
export const useJournaux = () => useReferentiel<JournalRef>('/journaux', { sort: 'code', 'filtre[actif]': 1 })
export const useOperationsTresorerie = () => useReferentiel<OperationTresorerieRef>('/operations-tresorerie', { sort: 'ordre' })

/** N° de pièce affiché : « MM-N » en numérotation mensuelle, « N » sinon. */
export const numeroPiece = (e: { numero_piece: number; mois_numerotation?: number }) =>
  e.mois_numerotation ? `${String(e.mois_numerotation).padStart(2, '0')}-${e.numero_piece}` : String(e.numero_piece)

export const fr =(d: string | null | undefined) => (d ? d.slice(0, 10).split('-').reverse().join('/') : '')
