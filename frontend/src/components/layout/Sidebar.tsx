import { ChevronRight, Circle, Search, X } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, NavLink, useLocation } from 'react-router-dom'
import { cn } from '@/lib/utils'
import { useUiStore } from '@/stores/uiStore'
import { ContextSelector } from './ContextSelector'
import { rechercherMenu, type MenuModule } from './menu'
import { useMenu } from './useMenu'

/**
 * Menu en tiroir, présentation Axeane Kompta : ouvert par le bouton ≡ de la barre du haut, il se pose
 * par-dessus l'écran. Bloc « Définir un contexte comptable », recherche, liste des modules, puis
 * second volet avec les écrans du module choisi. Choisir un écran referme le tiroir.
 */
export function MenuTiroir() {
  const { t } = useTranslation()
  const { menuOuvert, setMenuOuvert } = useUiStore()
  const location = useLocation()
  const menu = useMenu()
  const [recherche, setRecherche] = useState('')
  const moduleCourant = useMemo(
    () => menu.find((m) => m.sections?.some((s) => s.items.some((i) => location.pathname.startsWith(i.path)))) ?? null,
    [menu, location.pathname],
  )
  const [choisi, setChoisi] = useState<string | null>(null)
  const moduleOuvert = menu.find((m) => m.id === (choisi ?? moduleCourant?.id)) ?? null
  const resultats = useMemo(() => rechercherMenu(recherche, menu), [recherche, menu])

  const fermer = () => {
    setMenuOuvert(false)
    setRecherche('')
    setChoisi(null)
  }

  // Échap ferme le tiroir
  useEffect(() => {
    if (!menuOuvert) return
    const touche = (e: KeyboardEvent) => e.key === 'Escape' && setMenuOuvert(false)
    document.addEventListener('keydown', touche)
    return () => document.removeEventListener('keydown', touche)
  }, [menuOuvert, setMenuOuvert])

  if (!menuOuvert) return null

  return (
    <div className="fixed inset-0 z-50 flex" role="dialog" aria-modal="true" aria-label={t('menu.titre')}>
      <div className="absolute inset-0 bg-black/35" onClick={fermer} aria-hidden />

      <aside className="relative flex h-full w-[min(400px,100vw)] flex-col bg-surface shadow-2xl">
        {/* Contexte comptable */}
        <div className="space-y-2 bg-accent-soft/70 px-4 pb-3 pt-3">
          <p className="text-center text-[11px] font-bold uppercase tracking-wider text-accent">{t('contexte.definir')}</p>
          <ContextSelector variante="menu" />
        </div>

        <div className="flex items-center gap-3 border-b border-line px-4 py-3">
          <h2 className="text-base font-semibold">{t('menu.titre')}</h2>
          <div className="relative ms-auto w-52">
            <Search className="pointer-events-none absolute left-2.5 top-1/2 size-3.5 -translate-y-1/2 text-ink-muted" />
            <input
              autoFocus
              value={recherche}
              onChange={(e) => setRecherche(e.target.value)}
              placeholder={t('menu.rechercher')}
              className="h-8 w-full rounded-md border border-line bg-surface pl-8 pr-7 text-sm outline-none placeholder:text-ink-muted focus:border-accent"
              aria-label={t('menu.rechercher')}
            />
            {recherche && (
              <button type="button" onClick={() => setRecherche('')} className="absolute right-2 top-1/2 -translate-y-1/2 text-ink-muted" aria-label="Effacer">
                <X className="size-3.5" />
              </button>
            )}
          </div>
        </div>

        <nav className="flex-1 overflow-y-auto py-1" aria-label={t('menu.titre')}>
          {recherche ? (
            <ul>
              {resultats.length === 0 && <li className="px-4 py-4 text-sm text-ink-muted">{t('contexte.aucun')}</li>}
              {resultats.map((e) => (
                <li key={e.path}>
                  <Link to={e.path} onClick={fermer} className="block border-b border-line/60 px-4 py-2 hover:bg-surface-muted">
                    <span className="block text-sm">{e.label}</span>
                    <span className="block text-xs text-ink-muted">{e.module.label}</span>
                  </Link>
                </li>
              ))}
            </ul>
          ) : (
            <ul>
              {menu.map((m) => {
                const Icone = m.icon
                const actif = moduleOuvert?.id === m.id || (m.path === '/' && location.pathname === '/')
                const classes = cn(
                  'flex w-full items-center gap-3 border-b border-line/60 px-4 py-3 text-sm transition-colors',
                  actif ? 'border-r-[3px] border-r-accent bg-accent-soft/60 font-medium text-accent' : 'text-ink hover:bg-surface-muted',
                )
                return (
                  <li key={m.id}>
                    {m.path ? (
                      <NavLink to={m.path} onClick={fermer} className={classes}>
                        <Icone className="size-4 shrink-0 text-ink-muted" />
                        <span className="flex-1 text-start">{m.label}</span>
                      </NavLink>
                    ) : (
                      <button type="button" className={classes} onClick={() => setChoisi(m.id)} aria-expanded={moduleOuvert?.id === m.id}>
                        <Icone className={cn('size-4 shrink-0', actif ? 'text-accent' : 'text-ink-muted')} />
                        <span className="flex-1 text-start">{m.label}</span>
                        <ChevronRight className="size-4 text-ink-muted rtl:rotate-180" />
                      </button>
                    )}
                  </li>
                )
              })}
            </ul>
          )}
        </nav>
      </aside>

      {!recherche && moduleOuvert?.sections && <VoletModule module={moduleOuvert} onNaviguer={fermer} onFermer={() => setChoisi('')} />}
    </div>
  )
}

/** Second volet : écrans du module, regroupés par section. */
function VoletModule({ module, onNaviguer, onFermer }: { module: MenuModule; onNaviguer: () => void; onFermer: () => void }) {
  const Icone = module.icon
  return (
    <div role="menu" aria-label={module.label} className="relative mt-16 flex max-h-[calc(100%-5rem)] w-[min(300px,100vw)] flex-col self-start overflow-hidden rounded-e-lg bg-surface shadow-2xl">
      <div className="flex items-center gap-2 bg-accent px-4 py-3 text-white">
        <Icone className="size-4 shrink-0" />
        <span className="flex-1 font-semibold">{module.label}</span>
        <button type="button" onClick={onFermer} className="rounded bg-white/20 p-0.5 hover:bg-white/30" aria-label="Fermer">
          <X className="size-3.5" />
        </button>
      </div>
      <div className="overflow-y-auto py-2">
        {module.sections?.map((section) => (
          <div key={section.titre} className="mb-1">
            <p className="px-4 pb-1 pt-2 text-[11px] font-bold uppercase tracking-wide text-accent">{section.titre}</p>
            <ul>
              {section.items.map((item) => (
                <li key={item.path}>
                  <NavLink
                    to={item.path}
                    role="menuitem"
                    onClick={onNaviguer}
                    className={({ isActive }) =>
                      cn(
                        'mx-1 flex items-center gap-2.5 rounded-md px-3 py-2 text-sm',
                        isActive ? 'border-s-[3px] border-accent bg-accent-soft font-medium text-accent' : 'text-ink hover:bg-surface-muted',
                      )
                    }
                  >
                    <Circle className="size-3 shrink-0 text-ink-muted" aria-hidden />
                    {item.label}
                  </NavLink>
                </li>
              ))}
            </ul>
          </div>
        ))}
      </div>
    </div>
  )
}
