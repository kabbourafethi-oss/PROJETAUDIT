import { useEffect } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import { useMe } from '@/features/auth/api'
import { PortailPage } from '@/features/portail/PortailPage'
import { useUiStore } from '@/stores/uiStore'
import { CommandPalette } from './CommandPalette'
import { MenuTiroir } from './Sidebar'
import { Topbar } from './Topbar'

/** Compte dont le seul rôle est « client » : il n'a que le portail (l'API refuse le reste). */
const estClient = (roles: string[] | undefined) => !!roles?.length && roles.every((r) => r === 'client')

export function AppLayout() {
  const theme = useUiStore((s) => s.theme)
  const ouvrirOnglet = useUiStore((s) => s.ouvrirOnglet)
  const { data: user } = useMe()
  const location = useLocation()

  // Chaque écran visité s'ouvre dans un onglet de la barre du haut (l'accueil a son onglet fixe)
  useEffect(() => {
    if (location.pathname !== '/') ouvrirOnglet(location.pathname, location.pathname + location.search)
  }, [location.pathname, location.search, ouvrirOnglet])

  useEffect(() => {
    document.documentElement.classList.toggle('dark', theme === 'sombre')
  }, [theme])

  if (estClient(user?.roles)) return <PortailPage />

  return (
    <div className="flex h-full flex-col">
      <Topbar />
      <main className="min-h-0 flex-1 overflow-y-auto px-4 pt-4 sm:px-6">
        <Outlet />
      </main>
      <MenuTiroir />
      <CommandPalette />
    </div>
  )
}
