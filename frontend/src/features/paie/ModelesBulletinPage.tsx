import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Loader2, Pencil, Plus, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label } from '@/components/ui/input'
import { useDroits } from '@/lib/droits'
import { estErreurApi, http, messageErreur } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'

type Modele = { id: number; code: string; libelle: string; rubriques_count: number; salaries_count: number; rubrique_ids: number[] }
type Rubrique = { id: number; code: string; libelle: string; ordre: number; sens: string; actif: boolean }

/** Paie → Modèle Bulletin : rubriques retenues pour un groupe de salariés. */
export function ModelesBulletinPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const [edition, setEdition] = useState<Partial<Modele> | null>(null)
  const [suppression, setSuppression] = useState<Modele | null>(null)

  const modeles = useQuery({
    queryKey: ['paie', 'modeles-bulletin', entreprise.id],
    queryFn: async () => (await http.get<{ data: Modele[] }>('/paie/modeles-bulletin')).data.data,
  })
  const rubriques = useQuery({
    queryKey: ['paie', 'rubriques-liste', entreprise.id],
    queryFn: async () => (await http.get<{ data: Rubrique[] }>('/paie/rubriques', { params: { per_page: 500, sort: 'ordre' } })).data.data,
  })

  const supprimer = useMutation({
    mutationFn: (m: Modele) => http.delete(`/paie/modeles-bulletin/${m.id}`),
    onSuccess: async () => {
      toast.success('Modèle supprimé.')
      await qc.invalidateQueries({ queryKey: ['paie', 'modeles-bulletin'] })
    },
    onError: (e) => toast.error(messageErreur(e)),
    onSettled: () => setSuppression(null),
  })

  return (
    <div className="mx-auto max-w-5xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Modèle Bulletin</h1>
          <p className="text-sm text-ink-muted">Chaque salarié est rattaché à un modèle ; sans modèle, toutes les rubriques actives s'appliquent.</p>
        </div>
        {ecrireDossier && (
          <Button className="ml-auto" onClick={() => setEdition({ code: '', libelle: '', rubrique_ids: rubriques.data?.filter((r) => r.actif).map((r) => r.id) ?? [] })}>
            <Plus /> Nouveau modèle
          </Button>
        )}
      </div>
      <Card className="overflow-hidden">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="px-4 py-2">Code</th>
              <th className="px-4 py-2">Libellé</th>
              <th className="px-4 py-2 text-right">Rubriques</th>
              <th className="px-4 py-2 text-right">Salariés</th>
              <th className="px-4 py-2" />
            </tr>
          </thead>
          <tbody>
            {modeles.isPending && (
              <tr>
                <td colSpan={5} className="py-8">
                  <Loader2 className="mx-auto animate-spin text-ink-muted" />
                </td>
              </tr>
            )}
            {modeles.data?.map((m) => (
              <tr key={m.id} className="border-t border-line">
                <td className="px-4 py-2 font-mono font-medium">{m.code}</td>
                <td className="px-4 py-2">{m.libelle}</td>
                <td className="px-4 py-2 text-right tabular">{m.rubriques_count}</td>
                <td className="px-4 py-2 text-right tabular">{m.salaries_count}</td>
                <td className="px-4 py-2">
                  {ecrireDossier && (
                    <div className="flex justify-end gap-1">
                      <Button variant="ghost" size="sm" aria-label={`Modifier ${m.code}`} onClick={() => setEdition(m)}>
                        <Pencil />
                      </Button>
                      <Button variant="ghost" size="sm" aria-label={`Supprimer ${m.code}`} onClick={() => setSuppression(m)}>
                        <Trash2 />
                      </Button>
                    </div>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>

      {edition && rubriques.data && <DialogueModele initial={edition} rubriques={rubriques.data} onFermer={() => setEdition(null)} />}
      <Confirm
        ouvert={suppression !== null}
        titre="Supprimer le modèle"
        message={`Supprimer le modèle ${suppression?.code ?? ''} ?`}
        libelleAction="Supprimer"
        enCours={supprimer.isPending}
        onConfirmer={() => suppression && supprimer.mutate(suppression)}
        onFermer={() => setSuppression(null)}
      />
    </div>
  )
}

function DialogueModele({ initial, rubriques, onFermer }: { initial: Partial<Modele>; rubriques: Rubrique[]; onFermer: () => void }) {
  const qc = useQueryClient()
  const [code, setCode] = useState(initial.code ?? '')
  const [libelle, setLibelle] = useState(initial.libelle ?? '')
  const [ids, setIds] = useState<number[]>(initial.rubrique_ids ?? [])
  const [erreurs, setErreurs] = useState<Record<string, string>>({})

  const enregistrer = useMutation({
    mutationFn: () => {
      const d = { code, libelle, rubrique_ids: ids }
      return initial.id ? http.put(`/paie/modeles-bulletin/${initial.id}`, d) : http.post('/paie/modeles-bulletin', d)
    },
    onSuccess: async () => {
      toast.success(`Modèle ${code} enregistré.`)
      await qc.invalidateQueries({ queryKey: ['paie', 'modeles-bulletin'] })
      onFermer()
    },
    onError: (e) => {
      const errs = estErreurApi(e) ? e.response?.data?.errors : undefined
      if (errs) setErreurs(Object.fromEntries(Object.entries(errs).map(([k, v]) => [k, v[0] ?? ''])))
      else toast.error(messageErreur(e))
    },
  })
  const basculer = (id: number) => setIds((x) => (x.includes(id) ? x.filter((i) => i !== id) : [...x, id]))

  return (
    <Dialog open onOpenChange={(v) => !v && onFermer()}>
      <DialogContent
        taille="lg"
        titre={initial.id ? `Modifier le modèle ${initial.code}` : 'Nouveau modèle de bulletin'}
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button onClick={() => enregistrer.mutate()} disabled={enregistrer.isPending}>
              {enregistrer.isPending && <Loader2 className="animate-spin" />} Enregistrer
            </Button>
          </>
        }
      >
        <div className="grid gap-3 sm:grid-cols-[160px_1fr]">
          <div className="space-y-1">
            <Label htmlFor="m-code">Code</Label>
            <Input id="m-code" value={code} onChange={(e) => setCode(e.target.value.toUpperCase())} aria-invalid={!!erreurs.code} />
            {erreurs.code && <p className="text-xs text-danger">{erreurs.code}</p>}
          </div>
          <div className="space-y-1">
            <Label htmlFor="m-libelle">Libellé</Label>
            <Input id="m-libelle" value={libelle} onChange={(e) => setLibelle(e.target.value)} />
          </div>
        </div>
        <p className="mt-4 mb-2 text-sm font-medium">
          Rubriques ({ids.length}) {erreurs.rubrique_ids && <span className="text-xs text-danger">{erreurs.rubrique_ids}</span>}
        </p>
        <div className="max-h-72 overflow-y-auto rounded-lg border border-line">
          {rubriques.map((r) => (
            <label key={r.id} className="flex cursor-pointer items-center gap-2 border-b border-line px-3 py-1.5 text-sm last:border-0 hover:bg-surface-muted">
              <input type="checkbox" className="accent-[var(--accent)]" checked={ids.includes(r.id)} onChange={() => basculer(r.id)} />
              <span className="w-10 text-right text-xs text-ink-muted tabular">{r.ordre}</span>
              <span className="font-mono text-xs">{r.code}</span> {r.libelle}
              {!r.actif && <span className="text-xs text-ink-muted">(inactive)</span>}
            </label>
          ))}
        </div>
      </DialogContent>
    </Dialog>
  )
}
