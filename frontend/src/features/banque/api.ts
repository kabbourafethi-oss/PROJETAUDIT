import { useQuery } from '@tanstack/react-query'
import { http, type Paginated } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'

export type CompteBancaire = {
  id: number
  libelle: string
  banque: string
  rib: string | null
  compte_id: number
  journal_id: number
  format_releve_id: number | null
  actif: boolean
  compte?: { numero: string; libelle: string }
}

export type LigneReleve = {
  id: number
  releve_id: number
  date: string
  libelle: string
  reference: string | null
  debit: string
  credit: string
  solde: string | null
  statut: 'a_traiter' | 'rapprochee' | 'ignoree'
  regle_id: number | null
  compte_id: number | null
  tiers_id: number | null
  libelle_ecriture: string | null
  ecriture_id: number | null
  ligne_ecriture_id: number | null
  compte?: { id: number; numero: string; libelle: string; collectif: boolean } | null
  tiers?: { id: number; code: string; nom: string } | null
}

export function useComptesBancaires() {
  const entreprise = useContextStore((s) => s.entreprise?.id)
  return useQuery({
    queryKey: ['ressource', '/comptes-bancaires', entreprise, 'liste'],
    queryFn: async () => (await http.get<Paginated<CompteBancaire>>('/comptes-bancaires', { params: { per_page: 100, 'filtre[actif]': 1 } })).data.data,
    enabled: entreprise !== undefined,
  })
}
