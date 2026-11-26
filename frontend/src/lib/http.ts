import axios, { AxiosError } from 'axios'
import { useContextStore } from '@/stores/contextStore'

/**
 * Client HTTP de l'API v1.
 * - Authentification SPA Sanctum par cookie (withCredentials + XSRF-TOKEN) ;
 * - ajoute le contexte comptable courant dans les en-têtes.
 */
export const http = axios.create({
  baseURL: '/api/v1',
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
})

http.interceptors.request.use((config) => {
  const { entreprise, exercice } = useContextStore.getState()
  if (entreprise) config.headers.set('X-Entreprise-Id', String(entreprise.id))
  if (exercice) config.headers.set('X-Exercice-Id', String(exercice.id))
  return config
})

/** Initialise le cookie XSRF-TOKEN avant le login. */
export async function initialiserCsrf(): Promise<void> {
  await axios.get('/sanctum/csrf-cookie', { withCredentials: true })
}

export type ErreurApi = {
  message: string
  code?: string
  errors?: Record<string, string[]>
}

export function estErreurApi(e: unknown): e is AxiosError<ErreurApi> {
  return axios.isAxiosError(e)
}

/** Message lisible à partir d'une erreur Axios (422 : premier message de validation). */
export function messageErreur(e: unknown): string {
  if (estErreurApi(e)) {
    const data = e.response?.data
    const premier = data?.errors ? Object.values(data.errors)[0]?.[0] : undefined
    return premier ?? data?.message ?? 'Erreur réseau.'
  }
  return 'Erreur inattendue.'
}

export type Paginated<T> = {
  data: T[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}
