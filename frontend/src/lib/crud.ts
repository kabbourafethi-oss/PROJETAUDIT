import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http, type Paginated } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'

/**
 * Accès générique aux ressources REST de l'API (listes paginées + CRUD).
 * Les ressources « par dossier » incluent l'entreprise du contexte dans la clé de cache.
 */

export type ParamsListe = {
  page?: number
  per_page?: number
  search?: string
  sort?: string
  dir?: 'asc' | 'desc'
  filtre?: Record<string, string | number | boolean | undefined>
  [cle: string]: unknown
}

export type Ligne = { id: number; [cle: string]: unknown }

/** Clé de cache d'une ressource (préfixe commun pour l'invalidation). */
export function cleRessource(endpoint: string, parDossier: boolean, entrepriseId: number | undefined) {
  return parDossier ? ['ressource', endpoint, entrepriseId] : ['ressource', endpoint]
}

/** Aplatit filtre[col]=val pour axios. */
function serialiser(params: ParamsListe): Record<string, unknown> {
  const { filtre, ...reste } = params
  const sortie: Record<string, unknown> = {}
  for (const [k, v] of Object.entries(reste)) if (v !== undefined && v !== '') sortie[k] = v
  for (const [k, v] of Object.entries(filtre ?? {})) {
    if (v !== undefined && v !== '') sortie[`filtre[${k}]`] = typeof v === 'boolean' ? Number(v) : v
  }
  return sortie
}

export function useListe<T extends Ligne>(endpoint: string, params: ParamsListe, parDossier = false, actif = true) {
  const entrepriseId = useContextStore((s) => s.entreprise?.id)
  return useQuery({
    queryKey: [...cleRessource(endpoint, parDossier, entrepriseId), params],
    queryFn: async () => (await http.get<Paginated<T>>(endpoint, { params: serialiser(params) })).data,
    placeholderData: keepPreviousData,
    enabled: actif && (!parDossier || entrepriseId !== undefined),
  })
}

export function useEnregistrer<T extends Ligne>(endpoint: string, parDossier = false) {
  const qc = useQueryClient()
  const entrepriseId = useContextStore((s) => s.entreprise?.id)
  return useMutation({
    mutationFn: async ({ id, donnees }: { id?: number; donnees: Record<string, unknown> }) => {
      const reponse = id
        ? await http.put<{ data: T }>(`${endpoint}/${id}`, donnees)
        : await http.post<{ data: T }>(endpoint, donnees)
      return reponse.data.data
    },
    onSuccess: () => qc.invalidateQueries({ queryKey: cleRessource(endpoint, parDossier, entrepriseId) }),
  })
}

export function useSupprimer(endpoint: string, parDossier = false) {
  const qc = useQueryClient()
  const entrepriseId = useContextStore((s) => s.entreprise?.id)
  return useMutation({
    mutationFn: (id: number) => http.delete(`${endpoint}/${id}`),
    onSuccess: () => qc.invalidateQueries({ queryKey: cleRessource(endpoint, parDossier, entrepriseId) }),
  })
}
