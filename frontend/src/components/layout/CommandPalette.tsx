import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router-dom'
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command'
import { useUiStore } from '@/stores/uiStore'
import { useMenu } from './useMenu'

/** Palette de commandes (Ctrl+K) : aller à n'importe quel écran. */
export function CommandPalette() {
  const { t } = useTranslation()
  const menu = useMenu()
  const navigate = useNavigate()
  const { paletteOuverte, setPaletteOuverte } = useUiStore()

  useEffect(() => {
    const touche = (e: KeyboardEvent) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault()
        setPaletteOuverte(!useUiStore.getState().paletteOuverte)
      }
      if (e.key === 'Escape') setPaletteOuverte(false)
    }
    document.addEventListener('keydown', touche)
    return () => document.removeEventListener('keydown', touche)
  }, [setPaletteOuverte])

  if (!paletteOuverte) return null

  const aller = (path: string) => {
    setPaletteOuverte(false)
    navigate(path)
  }

  return (
    <div className="fixed inset-0 z-50 flex items-start justify-center bg-black/40 p-4 pt-[12vh]" onMouseDown={() => setPaletteOuverte(false)}>
      <div className="w-full max-w-xl overflow-hidden rounded-2xl border border-line bg-surface shadow-2xl" onMouseDown={(e) => e.stopPropagation()}>
        <Command label="Palette de commandes">
          <CommandInput placeholder={t('palette.placeholder')} autoFocus />
          <CommandList className="max-h-[60vh]">
            <CommandEmpty>{t('palette.aucun')}</CommandEmpty>
            <CommandGroup heading="Accueil">
              <CommandItem value="Accueil tableau de bord" onSelect={() => aller('/')}>
                Tableau de bord
              </CommandItem>
            </CommandGroup>
            {menu.filter((m) => m.sections).map((m) => (
              <CommandGroup key={m.id} heading={m.label}>
                {m.sections!.flatMap((s) =>
                  s.items.map((item) => (
                    <CommandItem key={item.path} value={`${m.label} ${item.label}`} onSelect={() => aller(item.path)}>
                      {item.label}
                      <span className="ml-auto text-xs text-ink-muted">{s.titre}</span>
                    </CommandItem>
                  )),
                )}
              </CommandGroup>
            ))}
          </CommandList>
        </Command>
      </div>
    </div>
  )
}
