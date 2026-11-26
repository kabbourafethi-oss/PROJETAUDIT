import { useQuery } from '@tanstack/react-query'
import { http } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'

export type ModeleEcriture = {
  id: number
  code: string
  libelle: string
  journal_id: number | null
  journal?: { code: string } | null
  lignes: {
    compte_id: number
    sens: 'debit' | 'credit'
    formule: string
    taux_taxe_code: string | null
    libelle: string | null
    compte?: { numero: string; libelle: string; collectif: boolean }
  }[]
}

export type LignesGenerees = { journal_id: number | null; lignes: { compte_id: number; tiers_id: number | null; libelle: string; debit: string; credit: string }[] }

export function useModelesEcriture() {
  const entrepriseId = useContextStore((s) => s.entreprise?.id)
  return useQuery({
    queryKey: ['ressource', '/modeles-ecriture', entrepriseId],
    queryFn: async () => (await http.get<{ data: ModeleEcriture[] }>('/modeles-ecriture')).data.data,
    enabled: entrepriseId !== undefined,
  })
}
