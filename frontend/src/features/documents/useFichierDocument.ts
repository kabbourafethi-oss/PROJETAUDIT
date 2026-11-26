import { useQuery } from '@tanstack/react-query'
import { useEffect, useMemo } from 'react'
import { http } from '@/lib/http'

/** Fichier d'un document (chargé avec les en-têtes d'authentification), sous forme d'URL locale. */
export function useFichierDocument(id: number | null) {
  const fichier = useQuery({
    queryKey: ['document-fichier', id],
    queryFn: async () => (await http.get<Blob>(`/documents/${id}/fichier`, { responseType: 'blob' })).data,
    enabled: id !== null,
    staleTime: Infinity,
  })
  const url = useMemo(() => (fichier.data ? URL.createObjectURL(fichier.data) : null), [fichier.data])
  // Libère l'URL locale quand le fichier change ou que l'écran se ferme
  useEffect(() => () => void (url && URL.revokeObjectURL(url)), [url])

  return { url, chargement: fichier.isLoading, erreur: fichier.isError }
}
