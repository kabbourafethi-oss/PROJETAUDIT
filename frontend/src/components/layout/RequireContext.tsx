import { FolderOpen } from 'lucide-react'
import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { useContexteComplet } from '@/stores/contextStore'

/** Écran vide invitant à choisir entreprise + exercice si le contexte manque. */
export function RequireContext({ children }: { children: ReactNode }) {
  const { t } = useTranslation()
  const complet = useContexteComplet()

  if (complet) return children

  return (
    <div className="mx-auto mt-16 max-w-md rounded-2xl border border-dashed border-line bg-surface p-10 text-center">
      <FolderOpen className="mx-auto size-10 text-accent" aria-hidden />
      <h2 className="mt-4 text-lg font-semibold">{t('contexte.requisTitre')}</h2>
      <p className="mt-2 text-sm text-ink-muted">{t('contexte.requisTexte')}</p>
    </div>
  )
}
