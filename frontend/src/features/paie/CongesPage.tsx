import { useQuery } from '@tanstack/react-query'
import { Loader2 } from 'lucide-react'
import { useState } from 'react'
import { CrudPage, type CrudConfig } from '@/components/crud/CrudPage'
import { Card } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import type { Ligne } from '@/lib/crud'
import { http } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'
import { conges } from './configs'

type Solde = { salarie: { id: number; matricule: string; nom: string; prenom: string }; acquis: string; pris: string; solde: string }
const jours = (v: string) => Number(v).toLocaleString('fr-FR', { minimumFractionDigits: 1 })

/** Paie → Gestion congé : soldes de congés payés et saisie des congés / absences. */
export function CongesPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const [date, setDate] = useState(() => new Date().toISOString().slice(0, 10))
  const soldes = useQuery({
    queryKey: ['paie', 'soldes-conges', entreprise.id, date],
    queryFn: async () => (await http.get<{ data: Solde[] }>('/paie/conges/soldes', { params: { date } })).data.data,
  })

  return (
    <div className="space-y-6">
      <div className="mx-auto max-w-6xl space-y-3">
        <div className="flex flex-wrap items-end gap-3">
          <div>
            <h1 className="text-2xl font-semibold">Gestion congé</h1>
            <p className="text-sm text-ink-muted">Soldes de congés payés de l'année : jours acquis par mois de présence, moins les congés payés validés.</p>
          </div>
          <div className="ml-auto space-y-1">
            <Label htmlFor="c-date">Soldes au</Label>
            <Input id="c-date" type="date" value={date} onChange={(e) => setDate(e.target.value)} className="w-44" />
          </div>
        </div>
        <Card className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
              <tr>
                <th className="px-4 py-2">Salarié</th>
                <th className="px-4 py-2 text-right">Acquis</th>
                <th className="px-4 py-2 text-right">Pris</th>
                <th className="px-4 py-2 text-right">Solde</th>
              </tr>
            </thead>
            <tbody>
              {soldes.isPending && (
                <tr>
                  <td colSpan={4} className="py-6">
                    <Loader2 className="mx-auto animate-spin text-ink-muted" />
                  </td>
                </tr>
              )}
              {soldes.data?.map((s) => (
                <tr key={s.salarie.id} className="border-t border-line">
                  <td className="px-4 py-1.5">
                    <span className="font-mono text-xs text-ink-muted">{s.salarie.matricule}</span> {s.salarie.nom} {s.salarie.prenom}
                  </td>
                  <td className="px-4 py-1.5 text-right tabular">{jours(s.acquis)}</td>
                  <td className="px-4 py-1.5 text-right tabular">{jours(s.pris)}</td>
                  <td className={cn('px-4 py-1.5 text-right font-semibold tabular', Number(s.solde) < 0 && 'text-danger')}>{jours(s.solde)}</td>
                </tr>
              ))}
              {soldes.data?.length === 0 && (
                <tr>
                  <td colSpan={4} className="px-4 py-6 text-center text-ink-muted">
                    Aucun salarié actif.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </Card>
      </div>
      <CrudPage config={conges as CrudConfig<Ligne & Record<string, unknown>>} />
    </div>
  )
}
