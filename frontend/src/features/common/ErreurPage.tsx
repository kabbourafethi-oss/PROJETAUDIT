import { AlertTriangle, Home, RotateCcw } from 'lucide-react'
import { Link, isRouteErrorResponse, useRouteError } from 'react-router-dom'
import { Button } from '@/components/ui/button'

/** Écran affiché quand un écran plante (au lieu de la page technique de React Router). */
export function ErreurPage() {
  const erreur = useRouteError()
  const message = isRouteErrorResponse(erreur) ? `${erreur.status} ${erreur.statusText}` : erreur instanceof Error ? erreur.message : String(erreur)

  return (
    <div className="mx-auto mt-16 max-w-lg rounded-2xl border border-line bg-surface p-8 text-center shadow-sm">
      <AlertTriangle className="mx-auto size-10 text-danger" aria-hidden />
      <h1 className="mt-4 text-lg font-semibold">Cet écran a rencontré une erreur</h1>
      <p className="mt-2 text-sm text-ink-muted">Vos données enregistrées ne sont pas affectées. Rechargez l'écran ou revenez à l'accueil.</p>
      <pre className="mt-4 overflow-x-auto rounded-lg bg-surface-muted p-3 text-left text-xs text-ink-muted">{message}</pre>
      <div className="mt-6 flex justify-center gap-2">
        <Button variant="outline" onClick={() => window.location.reload()}>
          <RotateCcw /> Recharger
        </Button>
        <Button asChild>
          <Link to="/">
            <Home /> Accueil
          </Link>
        </Button>
      </div>
    </div>
  )
}
