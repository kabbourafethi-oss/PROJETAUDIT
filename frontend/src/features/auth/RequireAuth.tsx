import { Loader2 } from 'lucide-react'
import type { ReactNode } from 'react'
import { Navigate, useLocation } from 'react-router-dom'
import { useMe } from './api'

/** Protège les routes : redirige vers /login si aucune session. */
export function RequireAuth({ children }: { children: ReactNode }) {
  const { data: user, isPending, isError } = useMe()
  const location = useLocation()

  if (isPending) {
    return (
      <div className="flex h-full items-center justify-center text-ink-muted">
        <Loader2 className="size-6 animate-spin" aria-label="Chargement" />
      </div>
    )
  }

  if (isError) {
    return <p className="p-8 text-center text-danger">Impossible de joindre le serveur. Vérifiez que l'API est démarrée.</p>
  }

  if (!user) return <Navigate to="/login" replace state={{ from: location.pathname }} />

  return children
}
