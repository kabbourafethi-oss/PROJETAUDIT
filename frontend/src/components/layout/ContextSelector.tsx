import { Building2, CalendarRange, Check, ChevronsUpDown } from 'lucide-react'
import { useEffect, useState, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Command, CommandEmpty, CommandInput, CommandItem, CommandList } from '@/components/ui/command'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { useEntreprises, useExercices } from '@/features/entreprises/api'
import { cn, initiales } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'

/**
 * Sélecteurs « Entreprise… » et « Exercice… » (contexte comptable).
 * `puces` : pastilles de la barre du haut (comme Kompta) ; `menu` : champs du bloc
 * « Définir un contexte comptable » du tiroir de menu.
 */
export function ContextSelector({ variante = 'menu' }: { variante?: 'menu' | 'puces' }) {
  const { t } = useTranslation()
  const { entreprise, exercice, choisirEntreprise, choisirExercice } = useContextStore()
  const entreprises = useEntreprises()
  const exercices = useExercices(entreprise?.id)
  const [ouvert, setOuvert] = useState<'entreprise' | 'exercice' | null>(null)

  // Resynchronise le dossier mémorisé avec l'API : oublié s'il n'est plus accessible
  // (désaffecté, archivé), libellé mis à jour s'il a été renommé.
  useEffect(() => {
    if (!entreprise || !entreprises.data) return
    const actuel = entreprises.data.find((e) => e.id === entreprise.id)
    if (!actuel) choisirEntreprise(null)
    else if (actuel.raison_sociale !== entreprise.raison_sociale || actuel.code !== entreprise.code) {
      useContextStore.setState({
        entreprise: { id: actuel.id, code: actuel.code, raison_sociale: actuel.raison_sociale, couleur: actuel.couleur },
      })
    }
  }, [entreprise, entreprises.data, choisirEntreprise])

  // Exercice mémorisé invalide → on l'oublie ; sinon choix automatique de l'exercice ouvert le plus récent.
  useEffect(() => {
    if (!entreprise || !exercices.data) return
    if (exercice && !exercices.data.some((e) => e.id === exercice.id)) {
      choisirExercice(null)
    } else if (!exercice && exercices.data.length) {
      choisirExercice(exercices.data.find((e) => e.statut === 'ouvert') ?? exercices.data[0]!)
    }
  }, [entreprise, exercice, exercices.data, choisirExercice])

  return (
    <div className={variante === 'puces' ? 'flex min-w-0 items-center gap-2' : 'grid grid-cols-[minmax(0,1fr)_120px] gap-2'}>
      <Popover open={ouvert === 'entreprise'} onOpenChange={(o) => setOuvert(o ? 'entreprise' : null)}>
        <PopoverTrigger asChild>
          <Declencheur variante={variante} ton="entreprise" icone={<Building2 />} libelle="Entreprise" vide={t('contexte.entreprise')} actif={!!entreprise}>
            {entreprise?.raison_sociale}
          </Declencheur>
        </PopoverTrigger>
        <PopoverContent className="w-80 p-0">
          <Command>
            <CommandInput placeholder={t('contexte.rechercher')} />
            <CommandList>
              <CommandEmpty>{entreprises.isPending ? 'Chargement…' : t('contexte.aucun')}</CommandEmpty>
              {entreprises.data?.map((e) => (
                <CommandItem
                  key={e.id}
                  value={`${e.code} ${e.raison_sociale} ${e.matricule_fiscal ?? ''}`}
                  onSelect={() => {
                    choisirEntreprise({ id: e.id, code: e.code, raison_sociale: e.raison_sociale, couleur: e.couleur })
                    setOuvert(null)
                  }}
                >
                  <span
                    className="flex size-7 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold text-white"
                    style={{ background: e.couleur ?? 'var(--accent)' }}
                  >
                    {initiales(e.raison_sociale)}
                  </span>
                  <span className="min-w-0 flex-1">
                    <span className="block truncate">{e.raison_sociale}</span>
                    <span className="block text-xs text-ink-muted">{e.code}</span>
                  </span>
                  {e.id === entreprise?.id && <Check className="size-4" />}
                </CommandItem>
              ))}
            </CommandList>
          </Command>
        </PopoverContent>
      </Popover>

      <Popover open={ouvert === 'exercice'} onOpenChange={(o) => setOuvert(o ? 'exercice' : null)}>
        <PopoverTrigger asChild>
          <Declencheur variante={variante} ton="exercice" icone={<CalendarRange />} libelle="Exercice" vide={t('contexte.exercice')} actif={!!exercice} disabled={!entreprise}>
            {exercice && `${exercice.code}${exercice.statut === 'cloture' ? ' · clôturé' : ''}`}
          </Declencheur>
        </PopoverTrigger>
        <PopoverContent className="w-64 p-0">
          <Command>
            <CommandList>
              <CommandEmpty>{exercices.isPending ? 'Chargement…' : t('contexte.aucun')}</CommandEmpty>
              {exercices.data?.map((e) => (
                <CommandItem
                  key={e.id}
                  value={e.code}
                  onSelect={() => {
                    choisirExercice(e)
                    setOuvert(null)
                  }}
                >
                  <span className="flex-1">
                    {e.code}
                    <span className="ml-2 text-xs text-ink-muted">
                      {e.date_debut.split('-').reverse().join('/')} → {e.date_fin.split('-').reverse().join('/')}
                    </span>
                  </span>
                  {e.statut === 'cloture' && <span className="text-xs text-ink-muted">clôturé</span>}
                  {e.id === exercice?.id && <Check className="size-4" />}
                </CommandItem>
              ))}
            </CommandList>
          </Command>
        </PopoverContent>
      </Popover>
    </div>
  )
}

type DeclencheurProps = {
  variante: 'menu' | 'puces'
  ton: 'entreprise' | 'exercice'
  icone: ReactNode
  libelle: string
  vide: string
  actif: boolean
  children: ReactNode
} & React.ComponentProps<'button'>

function Declencheur({ variante, ton, icone, libelle, vide, actif, children, className, ...props }: DeclencheurProps) {
  if (variante === 'puces') {
    // Pastilles Kompta : dossier en blanc translucide, exercice en ambre
    return (
      <button
        type="button"
        aria-label={libelle}
        title={libelle}
        className={cn(
          'flex h-7 min-w-0 items-center gap-1.5 rounded-full border px-3 text-xs font-bold uppercase transition-colors disabled:cursor-not-allowed disabled:opacity-50 [&>svg]:size-3.5 [&>svg]:shrink-0',
          ton === 'entreprise'
            ? 'max-w-56 border-white/45 bg-white/18 text-white hover:bg-white/25 [&>svg]:text-sky-200'
            : 'border-amber-400/50 bg-amber-400/22 text-amber-50 hover:bg-amber-400/30 [&>svg]:text-amber-300',
          className,
        )}
        {...props}
      >
        {icone}
        <span className="truncate">{actif ? children : vide}</span>
      </button>
    )
  }
  return (
    <button
      type="button"
      aria-label={libelle}
      className={cn(
        'flex w-full items-center gap-2 rounded-lg border border-line bg-surface px-2.5 py-2 text-left text-sm transition-colors hover:border-accent/50 disabled:cursor-not-allowed disabled:opacity-50 [&>svg]:size-4 [&>svg]:shrink-0 [&>svg]:text-ink-muted',
        className,
      )}
      {...props}
    >
      {icone}
      <span className={cn('min-w-0 flex-1 truncate', !actif && 'text-ink-muted')}>{actif ? children : vide}</span>
      <ChevronsUpDown />
    </button>
  )
}
