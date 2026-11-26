import { useQuery } from '@tanstack/react-query'
import { http } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'

export type TypeModele = { id: number; code: string; libelle: string; famille: string; nature: string; compte_defaut: string | null; journal_defaut: string | null }
export type LigneModele = { id?: number; type_montant: string; compte_id: number | null; operation_tresorerie_id: number | null; sens: string; compte?: { id: number; numero: string; libelle: string } | null }
export type Modele = {
  id: number
  type_modele_id: number
  code: string
  libelle: string
  libelle_ecriture: string
  journal_id: number
  par_defaut: boolean
  actif: boolean
  type: TypeModele
  journal: { id: number; code: string; libelle: string }
  lignes: LigneModele[]
}
export type References = { types_montant: Record<string, string>; sens: Record<string, string>; categories: Record<string, string>; types_modele: TypeModele[] }

export type Piece = {
  id: number
  source: 'fichier' | 'api'
  categorie: string
  type_modele_code: string | null
  numero: string
  date: string
  tiers: string | null
  tiers_rapproche: boolean
  devise: string
  montants: Record<string, string>
  total_ttc: string
  total_paiement: string
  solde: string
  statut: 'a_integrer' | 'integree' | 'erreur' | 'ignoree'
  message: string | null
  detection: string | null
  ecriture: { id: number; numero_piece: number; reference: string | null; statut: string } | null
}

export const STATUTS_PIECE: Record<string, { libelle: string; ton: 'neutre' | 'succes' | 'alerte' | 'accent' }> = {
  a_integrer: { libelle: 'À intégrer', ton: 'accent' },
  integree: { libelle: 'Intégrée', ton: 'succes' },
  erreur: { libelle: 'Erreur', ton: 'alerte' },
  ignoree: { libelle: 'Ignorée', ton: 'neutre' },
}

export const FAMILLES: Record<string, string> = { ACHAT: 'Achats', VENTE: 'Ventes', AUTRES: 'Trésorerie', RS_ACHAT: 'Retenues sur achats', RS_VENTE: 'Retenues sur ventes' }

export function useReferencesIntegration() {
  const entreprise = useContextStore((s) => s.entreprise?.id)
  return useQuery({
    queryKey: ['integration', 'references', entreprise],
    queryFn: async () => (await http.get<{ data: References }>('/integration/references')).data.data,
    staleTime: 5 * 60_000,
  })
}
