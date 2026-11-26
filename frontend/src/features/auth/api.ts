import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { estErreurApi, http, initialiserCsrf } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'

export type Utilisateur = {
  id: number
  name: string
  email: string
  statut: string
  cabinet: { id: number; nom: string }
  roles: string[]
  permissions: string[]
  voit_tous_les_dossiers: boolean
}

export type Identifiants = { email: string; password: string; remember: boolean }

export const CLE_ME = ['auth', 'me'] as const

/** Utilisateur connecté, ou null si la session n'existe pas (401). */
export function useMe() {
  return useQuery({
    queryKey: CLE_ME,
    queryFn: async (): Promise<Utilisateur | null> => {
      try {
        const { data } = await http.get<{ data: Utilisateur }>('/auth/me')
        return data.data
      } catch (e) {
        if (estErreurApi(e) && e.response?.status === 401) return null
        throw e
      }
    },
    staleTime: 5 * 60_000,
    retry: false,
  })
}

export function useLogin() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (identifiants: Identifiants) => {
      await initialiserCsrf()
      const { data } = await http.post<{ data: Utilisateur }>('/auth/login', identifiants)
      return data.data
    },
    onSuccess: (user) => qc.setQueryData(CLE_ME, user),
  })
}

export function useLogout() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: () => http.post('/auth/logout'),
    onSettled: () => {
      useContextStore.getState().reinitialiser()
      qc.clear()
      qc.setQueryData(CLE_ME, null)
    },
  })
}
