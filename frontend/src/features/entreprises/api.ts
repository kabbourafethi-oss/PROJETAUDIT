import { useQuery } from '@tanstack/react-query'
import { http, type Paginated } from '@/lib/http'
import type { EntrepriseRef, ExerciceRef } from '@/stores/contextStore'

export type Entreprise = EntrepriseRef & {
  nom_commercial: string | null
  matricule_fiscal: string | null
  regime_fiscal: string
  assujetti_tva: boolean
  ville: string | null
  statut: string
}

export type Exercice = ExerciceRef & { entreprise_id: number }

/** Dossiers accessibles (jusqu'à 200 : suffisant pour le sélecteur, filtrage local). */
export function useEntreprises() {
  return useQuery({
    queryKey: ['entreprises', 'selecteur'],
    queryFn: async () => (await http.get<Paginated<Entreprise>>('/entreprises', { params: { per_page: 200, statut: 'actif' } })).data.data,
    staleTime: 5 * 60_000,
  })
}

export function useExercices(entrepriseId: number | undefined) {
  return useQuery({
    queryKey: ['entreprises', entrepriseId, 'exercices'],
    queryFn: async () => (await http.get<{ data: Exercice[] }>(`/entreprises/${entrepriseId}/exercices`)).data.data,
    enabled: entrepriseId !== undefined,
    staleTime: 5 * 60_000,
  })
}
