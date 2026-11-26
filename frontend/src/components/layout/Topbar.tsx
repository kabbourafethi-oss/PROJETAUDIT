import * as Dropdown from '@radix-ui/react-dropdown-menu'
import { CalendarPlus, Check, Languages, LogOut, Maximize2, Menu, Minimize2, Moon, Search, Sun, X } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { NavLink, useLocation, useNavigate } from 'react-router-dom'
import { useLogout, useMe } from '@/features/auth/api'
import { LANGUES, type Langue } from '@/i18n'
import { cn, initiales } from '@/lib/utils'
import { useUiStore } from '@/stores/uiStore'
import { ContextSelector } from './ContextSelector'
import { trouverEcran } from './menu'
import { MenuNotifications } from './MenuNotifications'
import { useMenu } from './useMenu'

const boutonIcone = 'rounded-lg p-2 text-white hover:bg-white/10 [&_svg]:size-5'
const elementMenu = 'flex cursor-pointer items-center gap-2 rounded-lg px-3 py-1.5 text-sm outline-none data-[highlighted]:bg-surface-muted'

/**
 * Barre du haut, présentation Axeane Kompta : ≡ (menu), nom, pastilles dossier / exercice,
 * onglets des écrans ouverts, puis fermer les onglets, plein écran, échéancier, profil, notifications.
 */
export function Topbar() {
  const { t } = useTranslation()
  const { data: user } = useMe()
  const logout = useLogout()
  const { theme, basculerTheme, setPaletteOuverte, langue, setLangue, setMenuOuvert, fermerOnglets } = useUiStore()
  const navigate = useNavigate()
  const [pleinEcran, setPleinEcran] = useState(false)

  useEffect(() => {
    const maj = () => setPleinEcran(document.fullscreenElement !== null)
    document.addEventListener('fullscreenchange', maj)
    return () => document.removeEventListener('fullscreenchange', maj)
  }, [])

  const basculerPleinEcran = () => {
    if (document.fullscreenElement) void document.exitFullscreen()
    else void document.documentElement.requestFullscreen?.()
  }

  return (
    <header className="flex h-14 shrink-0 items-center gap-3 bg-topbar ps-2 pe-3 text-white">
      <button type="button" onClick={() => setMenuOuvert(true)} className="rounded-lg p-1.5 text-amber-400 hover:bg-white/10" aria-label={t('menu.ouvrir')} title={t('menu.ouvrir')}>
        <Menu className="size-6" />
      </button>
      <span className="shrink-0 text-lg font-semibold tracking-tight">{t('app.nom')}</span>

      <div className="hidden shrink-0 md:block">
        <ContextSelector variante="puces" />
      </div>

      <Onglets />

      <div className="ms-auto flex shrink-0 items-center gap-1">
        <button
          type="button"
          className={boutonIcone}
          onClick={() => {
            fermerOnglets()
            navigate('/')
          }}
          aria-label={t('topbar.fermerOnglets')}
          title={t('topbar.fermerOnglets')}
        >
          <X />
        </button>
        <button type="button" className={boutonIcone} onClick={basculerPleinEcran} aria-label={t('topbar.pleinEcran')} title={t('topbar.pleinEcran')}>
          {pleinEcran ? <Minimize2 /> : <Maximize2 />}
        </button>
        <button
          type="button"
          className="mx-1.5 flex size-9 items-center justify-center rounded-xl bg-white/25 text-white hover:bg-white/35 [&_svg]:size-[18px]"
          aria-label={t('topbar.echeancier')}
          title={t('topbar.echeancier')}
        >
          <CalendarPlus />
        </button>

        <Dropdown.Root>
          <Dropdown.Trigger asChild>
            <button type="button" className="flex size-9 items-center justify-center rounded-full bg-white text-sm font-bold text-accent ring-2 ring-white/40" aria-label="Menu utilisateur">
              {user ? initiales(user.name) : '?'}
            </button>
          </Dropdown.Trigger>
          <Dropdown.Portal>
            <Dropdown.Content align="end" sideOffset={8} className="z-50 w-64 rounded-xl border border-line bg-surface p-1 text-ink shadow-lg">
              <div className="px-3 py-2">
                <p className="text-sm font-medium">{user?.name}</p>
                <p className="truncate text-xs text-ink-muted">{user?.email}</p>
                <p className="mt-1 text-xs text-ink-muted">{user?.cabinet.nom}</p>
              </div>
              <Dropdown.Separator className="my-1 h-px bg-line" />
              <Dropdown.Item onSelect={() => setPaletteOuverte(true)} className={elementMenu}>
                <Search className="size-4" /> Aller à un écran
                <kbd className="ms-auto rounded bg-surface-muted px-1.5 text-[11px] text-ink-muted">Ctrl K</kbd>
              </Dropdown.Item>
              <Dropdown.Item onSelect={basculerTheme} className={elementMenu}>
                {theme === 'clair' ? <Moon className="size-4" /> : <Sun className="size-4" />} {t('topbar.theme')}
              </Dropdown.Item>
              <Dropdown.Separator className="my-1 h-px bg-line" />
              <p className="px-3 pb-1 pt-1 text-xs text-ink-muted">{t('topbar.langue')}</p>
              {(Object.entries(LANGUES) as [Langue, string][]).map(([code, nom]) => (
                <Dropdown.Item key={code} onSelect={() => setLangue(code)} className={elementMenu}>
                  <Languages className="size-4" /> {nom}
                  {langue === code && <Check className="ms-auto size-4 text-accent" />}
                </Dropdown.Item>
              ))}
              <Dropdown.Separator className="my-1 h-px bg-line" />
              <Dropdown.Item onSelect={() => logout.mutate()} className={elementMenu}>
                <LogOut className="size-4" /> {t('auth.deconnexion')}
              </Dropdown.Item>
            </Dropdown.Content>
          </Dropdown.Portal>
        </Dropdown.Root>
        <MenuNotifications className={boutonIcone} />
      </div>
    </header>
  )
}

const classeOnglet = (actif: boolean) =>
  cn(
    'relative flex h-full shrink-0 items-center gap-1.5 px-3 text-sm whitespace-nowrap',
    actif ? 'font-bold text-white after:absolute after:inset-x-2 after:bottom-0 after:h-[3px] after:rounded-t after:bg-amber-400' : 'text-white/90 hover:text-white',
  )

/** Onglets des écrans ouverts : « Accueil » toujours présent, puis un onglet par écran visité. */
function Onglets() {
  const { t } = useTranslation()
  const menu = useMenu()
  const location = useLocation()
  const navigate = useNavigate()
  const { onglets, fermerOnglet } = useUiStore()

  return (
    <nav className="flex h-full min-w-0 flex-1 items-stretch overflow-x-auto [scrollbar-width:none]" aria-label="Onglets">
      <NavLink to="/" end className={({ isActive }) => classeOnglet(isActive)}>
        {t('topbar.accueil')}
      </NavLink>
      {onglets.map((o) => {
        const actif = location.pathname === o.path
        const libelle = trouverEcran(o.path, menu)?.label ?? o.path.split('/').pop()?.replaceAll('-', ' ') ?? o.path
        return (
          <div key={o.path} className={classeOnglet(actif)}>
            <NavLink to={o.url} title={libelle}>
              {libelle}
            </NavLink>
            <button
              type="button"
              onClick={() => {
                const suivant = fermerOnglet(o.path)
                if (actif) navigate(suivant)
              }}
              className="-mt-2 rounded p-0.5 text-amber-400 hover:bg-white/15"
              aria-label={`${t('topbar.fermerOnglet')} ${libelle}`}
              title={t('topbar.fermerOnglet')}
            >
              <X className="size-3" strokeWidth={3} />
            </button>
          </div>
        )
      })}
    </nav>
  )
}
