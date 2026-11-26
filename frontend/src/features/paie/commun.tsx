import { FileDown, FileSpreadsheet } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input, Label } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { telechargerEtat } from '@/lib/export'
import { MOIS } from './periode'

export function ChoixMois({ mois, onChange, id = 'p-mois' }: { mois: number; onChange: (m: number) => void; id?: string }) {
  return (
    <div className="space-y-1">
      <Label htmlFor={id}>Mois</Label>
      <Select id={id} value={mois} onChange={(e) => onChange(Number(e.target.value))} className="w-40">
        {MOIS.map((m, i) => (
          <option key={m} value={i + 1}>
            {m}
          </option>
        ))}
      </Select>
    </div>
  )
}

export function ChoixAnnee({ annee, onChange, id = 'p-annee' }: { annee: number; onChange: (a: number) => void; id?: string }) {
  return (
    <div className="space-y-1">
      <Label htmlFor={id}>Année</Label>
      <Input id={id} type="number" value={annee} onChange={(e) => onChange(Number(e.target.value))} className="w-28" />
    </div>
  )
}

/** Boutons d'export Excel / PDF d'un état de paie. */
export function Exports({ chemin, params }: { chemin: string; params: Record<string, unknown> }) {
  return (
    <div className="flex gap-2">
      <Button variant="outline" onClick={() => void telechargerEtat(chemin, params, 'xlsx')}>
        <FileSpreadsheet /> Excel
      </Button>
      <Button variant="outline" onClick={() => void telechargerEtat(chemin, params, 'pdf')}>
        <FileDown /> PDF
      </Button>
    </div>
  )
}
