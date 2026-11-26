import { Construction } from 'lucide-react'
import { useLocation } from 'react-router-dom'
import { RequireContext } from '@/components/layout/RequireContext'
import { trouverEcran } from '@/components/layout/menu'
import { useMenu } from '@/components/layout/useMenu'
import { Card } from '@/components/ui/card'
import { useContextStore } from '@/stores/contextStore'

/**
 * Écran provisoire pour chaque entrée du menu, remplacé phase après phase.
 * Applique déjà la règle « contexte comptable requis ».
 */
export function ModulePage() {
  const { pathname } = useLocation()
  const menu = useMenu()
  const ecran = trouverEcran(pathname, menu)
  const { entreprise, exercice } = useContextStore()

  if (!ecran) return <NotFound />

  const contenu = (
    <div className="mx-auto max-w-5xl space-y-4">
      <div>
        <p className="text-xs font-semibold uppercase tracking-wider text-ink-muted">
          {ecran.module.label} · {ecran.section}
        </p>
        <h1 className="mt-1 text-2xl font-semibold">{ecran.label}</h1>
        {ecran.contexte && entreprise && exercice && (
          <p className="mt-1 text-sm text-ink-muted">
            {entreprise.raison_sociale} — exercice {exercice.code}
          </p>
        )}
      </div>
      <Card className="flex items-center gap-4 p-8 text-ink-muted">
        <Construction className="size-8 shrink-0 text-accent" aria-hidden />
        <p>
          Écran prévu en <strong className="text-ink">phase {ecran.phase}</strong>.
        </p>
      </Card>
    </div>
  )

  return ecran.contexte ? <RequireContext>{contenu}</RequireContext> : contenu
}

export function NotFound() {
  return (
    <div className="mt-20 text-center">
      <p className="text-5xl font-bold text-accent">404</p>
      <p className="mt-2 text-ink-muted">Cette page n'existe pas.</p>
    </div>
  )
}
