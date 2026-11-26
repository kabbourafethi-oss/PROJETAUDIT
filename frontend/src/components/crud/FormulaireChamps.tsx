import type { FieldErrors, UseFormRegister, UseFormWatch } from 'react-hook-form'
import { Input, Label } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { useListe, type Ligne } from '@/lib/crud'
import { cn } from '@/lib/utils'
import type { Champ, Valeurs } from './champs'

type Props = {
  champs: Champ[]
  register: UseFormRegister<Valeurs>
  watch: UseFormWatch<Valeurs>
  errors: FieldErrors<Valeurs>
}

/** Rendu d'une grille de champs déclaratifs (2 colonnes sur écran large). */
export function FormulaireChamps({ champs, register, watch, errors }: Props) {
  const valeurs = watch()

  return (
    <div className="grid gap-4 sm:grid-cols-2">
      {champs
        .filter((c) => !c.visible || c.visible(valeurs))
        .map((c) => {
          const erreur = errors[c.nom]?.message
          const id = `champ-${c.nom}`

          if (c.type === 'case') {
            return (
              <label key={c.nom} className="flex items-center gap-2 self-end pb-2 text-sm sm:col-span-1">
                <input id={id} type="checkbox" className="size-4 accent-[var(--accent)]" {...register(c.nom)} />
                {c.libelle}
              </label>
            )
          }

          return (
            <div key={c.nom} className={cn('space-y-1.5', c.pleineLargeur && 'sm:col-span-2')}>
              <Label htmlFor={id}>
                {c.libelle}
                {c.requis && <span className="text-danger"> *</span>}
              </Label>
              {c.type === 'liste' ? (
                <Select id={id} aria-invalid={!!erreur} {...register(c.nom)}>
                  <option value="">—</option>
                  {c.options?.map((o) => (
                    <option key={o.valeur} value={o.valeur}>
                      {o.libelle}
                    </option>
                  ))}
                </Select>
              ) : c.type === 'reference' && c.source ? (
                <ChampReference id={id} champ={c} invalide={!!erreur} {...register(c.nom)} />
              ) : (
                <Input
                  id={id}
                  type={c.type === 'date' ? 'date' : c.type === 'couleur' ? 'color' : 'text'}
                  inputMode={c.type === 'decimal' || c.type === 'nombre' ? 'decimal' : undefined}
                  placeholder={c.placeholder}
                  aria-invalid={!!erreur}
                  className={cn(c.majuscules && 'uppercase', (c.type === 'decimal' || c.type === 'nombre') && 'text-right tabular', c.type === 'couleur' && 'h-10 w-20 p-1')}
                  {...register(c.nom)}
                />
              )}
              {erreur ? <p className="text-xs text-danger">{String(erreur)}</p> : c.aide && <p className="text-xs text-ink-muted">{c.aide}</p>}
            </div>
          )
        })}
    </div>
  )
}

type ChampReferenceProps = {
  id: string
  champ: Champ
  invalide: boolean
} & ReturnType<UseFormRegister<Valeurs>>

function ChampReference({ id, champ, invalide, ...registre }: ChampReferenceProps) {
  const source = champ.source!
  const liste = useListe<Ligne>(source.endpoint, { per_page: 500, ...source.params }, source.parDossier ?? false)

  return (
    <Select id={id} aria-invalid={invalide} disabled={liste.isPending} {...registre}>
      <option value="">{liste.isPending ? 'Chargement…' : '—'}</option>
      {liste.data?.data.map((r) => (
        <option key={r.id} value={String(r.id)}>
          {source.libelle(r)}
        </option>
      ))}
    </Select>
  )
}
