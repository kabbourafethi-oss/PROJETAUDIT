import { create } from 'zustand'
import { createJSONStorage, persist } from 'zustand/middleware'
import { changerLangue, type Langue } from '@/i18n'

type Theme = 'clair' | 'sombre'

/** Écran ouvert dans un onglet de la barre du haut (comme Kompta). `url` garde les paramètres (?ecriture=…). */
export type Onglet = { path: string; url: string }

/** Nombre maximal d'onglets : au-delà, le plus ancien (hors onglet actif) est fermé. */
export const ONGLETS_MAX = 10

type UiState = {
  /** Tiroir du menu ouvert (bouton ≡). */
  menuOuvert: boolean
  theme: Theme
  langue: Langue
  paletteOuverte: boolean
  onglets: Onglet[]
  setMenuOuvert: (v: boolean) => void
  basculerTheme: () => void
  setLangue: (langue: Langue) => void
  setPaletteOuverte: (v: boolean) => void
  /** Ajoute l'écran aux onglets, ou met à jour son adresse s'il y est déjà. */
  ouvrirOnglet: (path: string, url: string) => void
  /** Ferme un onglet et renvoie l'adresse à afficher s'il était actif (onglet voisin, sinon l'accueil). */
  fermerOnglet: (path: string) => string
  fermerOnglets: () => void
}

export const useUiStore = create<UiState>()(
  persist(
    (set, get) => ({
      menuOuvert: false,
      theme: 'clair',
      langue: 'fr',
      paletteOuverte: false,
      onglets: [],
      setMenuOuvert: (menuOuvert) => set({ menuOuvert }),
      basculerTheme: () => set((s) => ({ theme: s.theme === 'clair' ? 'sombre' : 'clair' })),
      setLangue: (langue) => {
        changerLangue(langue)
        set({ langue })
      },
      setPaletteOuverte: (paletteOuverte) => set({ paletteOuverte }),
      ouvrirOnglet: (path, url) =>
        set((s) => {
          const existant = s.onglets.find((o) => o.path === path)
          if (existant) return existant.url === url ? s : { onglets: s.onglets.map((o) => (o.path === path ? { path, url } : o)) }
          const onglets = [...s.onglets, { path, url }]
          return { onglets: onglets.length > ONGLETS_MAX ? onglets.slice(onglets.length - ONGLETS_MAX) : onglets }
        }),
      fermerOnglet: (path) => {
        const onglets = get().onglets
        const i = onglets.findIndex((o) => o.path === path)
        const reste = onglets.filter((o) => o.path !== path)
        set({ onglets: reste })
        return (reste[i] ?? reste[i - 1])?.url ?? '/'
      },
      fermerOnglets: () => set({ onglets: [] }),
    }),
    {
      name: 'comptapro.ui',
      storage: createJSONStorage(() => localStorage),
      partialize: (s) => ({ theme: s.theme, langue: s.langue, onglets: s.onglets }),
      // Langue mémorisée réappliquée au chargement (sens d'écriture compris)
      onRehydrateStorage: () => (etat) => {
        if (etat?.langue && etat.langue !== 'fr') changerLangue(etat.langue)
      },
    },
  ),
)
