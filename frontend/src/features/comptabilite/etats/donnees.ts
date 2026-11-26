import { useQuery } from '@tanstack/react-query'
import { nettoyer } from '@/lib/export'
import { http } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'

export type FiltresBase = { du: string; au: string; compte_de: string; compte_a: string; inclure_brouillard: boolean }

export function filtresParDefaut(): FiltresBase {
  const x = useContextStore.getState().exercice!
  return { du: x.date_debut, au: x.date_fin, compte_de: '', compte_a: '', inclure_brouillard: true }
}

/** Données d'un état (rechargées à chaque « Afficher » ou changement de contexte). */
export function useEtat<T>(chemin: string, params: Record<string, unknown> | null) {
  const entreprise = useContextStore((s) => s.entreprise?.id)
  const exercice = useContextStore((s) => s.exercice?.id)
  return useQuery({
    queryKey: ['etat', chemin, entreprise, exercice, params],
    queryFn: async () => (await http.get<{ data: T }>(chemin, { params: nettoyer(params ?? {}) })).data.data,
    enabled: params !== null && exercice !== undefined,
  })
}
