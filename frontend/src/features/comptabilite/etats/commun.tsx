import { FileDown, FileSpreadsheet, Search } from 'lucide-react'
import { useState, type ReactNode } from 'react'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { telechargerEtat } from '@/lib/export'
import { useContextStore } from '@/stores/contextStore'
import type { FiltresBase } from './donnees'

/**
 * Barre de filtres d'un état : période, plage de comptes, brouillard + filtres spécifiques.
 * Les filtres ne s'appliquent qu'au clic sur « Afficher ».
 */
export function BarreFiltres<F extends FiltresBase>({
  valeurs,
  onAppliquer,
  chemin,
  plageComptes = true,
  children,
}: {
  valeurs: F
  onAppliquer: (f: F) => void
  chemin: string
  plageComptes?: boolean
  children?: (f: F, maj: (p: Partial<F>) => void) => ReactNode
}) {
  const [f, setF] = useState(valeurs)
  const maj = (p: Partial<F>) => setF((x) => ({ ...x, ...p }))

  return (
    <Card className="p-4">
      <form
        className="flex flex-wrap items-end gap-3"
        onSubmit={(e) => {
          e.preventDefault()
          onAppliquer(f)
        }}
      >
        <div className="space-y-1">
          <Label htmlFor="f-du">Du</Label>
          <Input id="f-du" type="date" value={f.du} onChange={(e) => maj({ du: e.target.value } as Partial<F>)} className="w-40" />
        </div>
        <div className="space-y-1">
          <Label htmlFor="f-au">Au</Label>
          <Input id="f-au" type="date" value={f.au} onChange={(e) => maj({ au: e.target.value } as Partial<F>)} className="w-40" />
        </div>
        {plageComptes && (
          <>
            <div className="space-y-1">
              <Label htmlFor="f-de">Compte de</Label>
              <Input id="f-de" value={f.compte_de} onChange={(e) => maj({ compte_de: e.target.value } as Partial<F>)} className="w-28 font-mono" placeholder="1" />
            </div>
            <div className="space-y-1">
              <Label htmlFor="f-a">à</Label>
              <Input id="f-a" value={f.compte_a} onChange={(e) => maj({ compte_a: e.target.value } as Partial<F>)} className="w-28 font-mono" placeholder="7" />
            </div>
          </>
        )}
        {children?.(f, maj)}
        <label className="flex h-10 items-center gap-2 text-sm">
          <input type="checkbox" checked={f.inclure_brouillard} onChange={(e) => maj({ inclure_brouillard: e.target.checked } as Partial<F>)} className="size-4 accent-[var(--accent)]" />
          Inclure le brouillard
        </label>
        <div className="ml-auto flex gap-2">
          <Button type="submit">
            <Search /> Afficher
          </Button>
          <Button type="button" variant="outline" onClick={() => void telechargerEtat(chemin, f, 'xlsx')} title="Exporter en Excel">
            <FileSpreadsheet /> Excel
          </Button>
          <Button type="button" variant="outline" onClick={() => void telechargerEtat(chemin, f, 'pdf')} title="Exporter en PDF">
            <FileDown /> PDF
          </Button>
        </div>
      </form>
    </Card>
  )
}

export function EnTeteEtat({ titre, sousTitre }: { titre: string; sousTitre?: ReactNode }) {
  const entreprise = useContextStore((s) => s.entreprise)
  const exercice = useContextStore((s) => s.exercice)
  return (
    <div>
      <h1 className="text-2xl font-semibold">{titre}</h1>
      <p className="text-sm text-ink-muted">
        {sousTitre ?? `${entreprise?.raison_sociale} — exercice ${exercice?.code}`}
      </p>
    </div>
  )
}
