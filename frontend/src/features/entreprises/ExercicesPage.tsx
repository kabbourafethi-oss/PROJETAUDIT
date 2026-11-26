import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CalendarPlus, ChevronDown, ChevronRight, Loader2, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label } from '@/components/ui/input'
import { Badge } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { http, messageErreur } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'
import { useExercices, type Exercice } from './api'

type Periode = { id: number; numero: number; date_debut: string; date_fin: string; statut: string }

const fr = (d: string) => d.split('-').reverse().join('/')

/** Exercices du dossier ouvert : création de l'exercice suivant, périodes, suppression. */
export function ExercicesPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const { gererCabinet } = useDroits()
  const exercices = useExercices(entreprise.id)
  const qc = useQueryClient()
  const [ouvert, setOuvert] = useState<number | null>(null)
  const [creation, setCreation] = useState(false)
  const [aSupprimer, setASupprimer] = useState<Exercice | null>(null)

  const supprimer = useMutation({
    mutationFn: (id: number) => http.delete(`/exercices/${id}`),
    onSuccess: () => {
      toast.success('Exercice supprimé.')
      // L'exercice supprimé ne doit plus rester sélectionné dans le contexte.
      const ctx = useContextStore.getState()
      if (ctx.exercice?.id === aSupprimer?.id) ctx.choisirExercice(null)
      return qc.invalidateQueries({ queryKey: ['entreprises', entreprise.id, 'exercices'] })
    },
    onError: (e) => toast.error(messageErreur(e)),
    onSettled: () => setASupprimer(null),
  })

  return (
    <div className="mx-auto max-w-5xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Exercices</h1>
          <p className="mt-1 text-sm text-ink-muted">{entreprise.raison_sociale}</p>
        </div>
        {gererCabinet && (
          <Button className="ml-auto" onClick={() => setCreation(true)}>
            <CalendarPlus /> Nouvel exercice
          </Button>
        )}
      </div>

      <Card className="divide-y divide-line">
        {exercices.isPending && <p className="p-6 text-sm text-ink-muted">Chargement…</p>}
        {exercices.data?.map((e) => (
          <div key={e.id}>
            <div className="flex items-center gap-3 px-5 py-3">
              <button type="button" onClick={() => setOuvert(ouvert === e.id ? null : e.id)} className="flex flex-1 items-center gap-3 text-left" aria-expanded={ouvert === e.id}>
                {ouvert === e.id ? <ChevronDown className="size-4 text-ink-muted" /> : <ChevronRight className="size-4 text-ink-muted" />}
                <span className="font-semibold">{e.code}</span>
                <span className="text-sm text-ink-muted">
                  {fr(e.date_debut)} → {fr(e.date_fin)}
                </span>
                {e.statut === 'ouvert' ? <Badge ton="succes">Ouvert</Badge> : <Badge>Clôturé</Badge>}
              </button>
              {gererCabinet && e.statut === 'ouvert' && (
                <button type="button" onClick={() => setASupprimer(e)} className="rounded-lg p-1.5 text-ink-muted hover:bg-surface-muted hover:text-danger" aria-label={`Supprimer l'exercice ${e.code}`}>
                  <Trash2 className="size-4" />
                </button>
              )}
            </div>
            {ouvert === e.id && <Periodes exerciceId={e.id} />}
          </div>
        ))}
      </Card>

      {creation && <NouvelExercice entrepriseId={entreprise.id} dernier={exercices.data?.[0]} onFermer={() => setCreation(false)} />}

      <Confirm
        ouvert={aSupprimer !== null}
        titre="Supprimer l'exercice"
        message={`Supprimer l'exercice ${aSupprimer?.code ?? ''} et ses périodes ?`}
        enCours={supprimer.isPending}
        onConfirmer={() => aSupprimer && supprimer.mutate(aSupprimer.id)}
        onFermer={() => setASupprimer(null)}
      />
    </div>
  )
}

function Periodes({ exerciceId }: { exerciceId: number }) {
  const periodes = useQuery({
    queryKey: ['exercices', exerciceId, 'periodes'],
    queryFn: async () => (await http.get<{ data: Periode[] }>(`/exercices/${exerciceId}/periodes`)).data.data,
  })

  if (periodes.isPending) return <p className="px-12 pb-4 text-sm text-ink-muted">Chargement…</p>

  return (
    <div className="grid gap-2 px-12 pb-4 sm:grid-cols-3 lg:grid-cols-4">
      {periodes.data?.map((p) => (
        <div key={p.id} className="rounded-lg border border-line px-3 py-2 text-sm">
          <p className="font-medium">Période {p.numero}</p>
          <p className="text-xs text-ink-muted">
            {fr(p.date_debut)} → {fr(p.date_fin)}
          </p>
          <p className="mt-1 text-xs capitalize text-ink-muted">{p.statut}</p>
        </div>
      ))}
    </div>
  )
}

/** Propose par défaut l'exercice qui suit le plus récent (même durée, dates contiguës). */
function NouvelExercice({ entrepriseId, dernier, onFermer }: { entrepriseId: number; dernier?: Exercice; onFermer: () => void }) {
  const qc = useQueryClient()
  const suivant = suggestion(dernier)
  const [valeurs, setValeurs] = useState(suivant)
  const [erreurs, setErreurs] = useState<Record<string, string>>({})

  const creer = useMutation({
    mutationFn: () => http.post(`/entreprises/${entrepriseId}/exercices`, valeurs),
    onSuccess: async () => {
      toast.success(`Exercice ${valeurs.code} créé.`)
      await qc.invalidateQueries({ queryKey: ['entreprises', entrepriseId, 'exercices'] })
      onFermer()
    },
    onError: (e) => {
      const errs = (e as { response?: { data?: { errors?: Record<string, string[]> } } }).response?.data?.errors
      if (errs) setErreurs(Object.fromEntries(Object.entries(errs).map(([k, v]) => [k, v[0] ?? ''])))
      else toast.error(messageErreur(e))
    },
  })

  const champ = (nom: keyof typeof valeurs, libelle: string, type = 'text') => (
    <div className="space-y-1.5">
      <Label htmlFor={`ex-${nom}`}>{libelle}</Label>
      <Input id={`ex-${nom}`} type={type} value={valeurs[nom]} aria-invalid={!!erreurs[nom]} onChange={(e) => setValeurs((v) => ({ ...v, [nom]: e.target.value }))} />
      {erreurs[nom] && <p className="text-xs text-danger">{erreurs[nom]}</p>}
    </div>
  )

  return (
    <Dialog open onOpenChange={(o) => !o && onFermer()}>
      <DialogContent
        titre="Nouvel exercice"
        description="Les périodes mensuelles sont générées automatiquement."
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button onClick={() => creer.mutate()} disabled={creer.isPending}>
              {creer.isPending && <Loader2 className="animate-spin" />}
              Créer
            </Button>
          </>
        }
      >
        <div className="grid gap-4 sm:grid-cols-3">
          {champ('code', 'Code')}
          {champ('date_debut', 'Début', 'date')}
          {champ('date_fin', 'Fin', 'date')}
        </div>
      </DialogContent>
    </Dialog>
  )
}

function suggestion(dernier?: Exercice) {
  if (!dernier) {
    const a = new Date().getFullYear()
    return { code: String(a), date_debut: `${a}-01-01`, date_fin: `${a}-12-31` }
  }
  const ajouterAns = (d: string) => `${Number(d.slice(0, 4)) + 1}${d.slice(4)}`
  const debut = ajouterAns(dernier.date_debut)
  return { code: /^\d{4}$/.test(dernier.code) ? String(Number(dernier.code) + 1) : '', date_debut: debut, date_fin: ajouterAns(dernier.date_fin) }
}
