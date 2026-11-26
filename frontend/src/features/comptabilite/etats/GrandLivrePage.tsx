import { Loader2 } from 'lucide-react'
import { useState } from 'react'
import { Card } from '@/components/ui/card'
import { Label } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { messageErreur } from '@/lib/http'
import { BarreFiltres, EnTeteEtat } from './commun'
import { filtresParDefaut, useEtat, type FiltresBase } from './donnees'
import { MouvementsTable, type BlocCompte } from './MouvementsTable'

type FiltresGL = FiltresBase & { type: 'general' | 'auxiliaire' }

/** Grand livre général ou auxiliaire : un bloc par compte, report et solde progressif. */
export function GrandLivrePage() {
  const [filtres, setFiltres] = useState<FiltresGL>(() => ({ ...filtresParDefaut(), type: 'general' }))
  const gl = useEtat<BlocCompte[]>('/etats/grand-livre', filtres)

  return (
    <div className="mx-auto max-w-[1400px] space-y-4">
      <EnTeteEtat titre={filtres.type === 'auxiliaire' ? 'Grand livre auxiliaire' : 'Grand livre général'} />
      <BarreFiltres valeurs={filtres} onAppliquer={setFiltres} chemin="/etats/grand-livre">
        {(f, maj) => (
          <div className="space-y-1">
            <Label htmlFor="f-type-gl">Type</Label>
            <Select id="f-type-gl" value={f.type} onChange={(e) => maj({ type: e.target.value as FiltresGL['type'] })} className="w-40">
              <option value="general">Général</option>
              <option value="auxiliaire">Auxiliaire (tiers)</option>
            </Select>
          </div>
        )}
      </BarreFiltres>

      {gl.isPending && (
        <div className="flex h-40 items-center justify-center text-ink-muted">
          <Loader2 className="animate-spin" />
        </div>
      )}
      {gl.isError && <p className="rounded-lg bg-danger/10 px-4 py-3 text-sm text-danger">{messageErreur(gl.error)}</p>}
      {gl.data?.length === 0 && <Card className="p-10 text-center text-ink-muted">Aucun mouvement sur la période.</Card>}
      {gl.data?.map((bloc) => (
        <Card key={bloc.id} className="overflow-x-auto">
          <MouvementsTable bloc={bloc} />
        </Card>
      ))}
    </div>
  )
}
