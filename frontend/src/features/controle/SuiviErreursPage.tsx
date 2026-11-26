import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCheck, Eraser, RefreshCw, RotateCcw } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router-dom'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Input } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'

type Erreur = {
  id: number
  message: string
  origine: string
  origine_libelle: string
  type_message: 'erreur' | 'alerte' | 'info'
  statut: 'nouveau' | 'traite'
  date: string
  dossier: { id: number; code: string; raison_sociale: string } | null
  lien: string | null
}
type Reponse = { data: Erreur[]; meta: { total: number; page: number; pages: number; non_traitees: number }; origines: Record<string, string> }

/** Génération écriture → Suivi des erreurs : échecs des traitements automatiques, à traiter. */
export function SuiviErreursPage() {
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const [filtres, setFiltres] = useState({ origine: '', type_message: '', statut: 'nouveau', search: '' })
  const [page, setPage] = useState(1)
  const [selection, setSelection] = useState<number[]>([])
  const [effacer, setEffacer] = useState(false)

  const liste = useQuery({
    queryKey: ['erreurs', filtres, page],
    queryFn: async () => (await http.get<Reponse>('/erreurs', { params: { ...Object.fromEntries(Object.entries(filtres).filter(([, v]) => v)), page } })).data,
    placeholderData: keepPreviousData,
  })
  const rafraichir = () => qc.invalidateQueries({ queryKey: ['erreurs'] })
  const traiter = useMutation({
    mutationFn: (statut: 'traite' | 'nouveau') => http.post('/erreurs/traiter', { ids: selection, statut }),
    onSuccess: async () => {
      setSelection([])
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const vider = useMutation({
    mutationFn: async () => (await http.delete<{ data: { supprimees: number } }>('/erreurs')).data.data,
    onSuccess: async (r) => {
      toast.success(`${r.supprimees} erreur(s) traitée(s) supprimée(s).`)
      setEffacer(false)
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const filtre = (nom: keyof typeof filtres) => ({
    value: filtres[nom],
    onChange: (e: { target: { value: string } }) => {
      setPage(1)
      setFiltres((f) => ({ ...f, [nom]: e.target.value }))
    },
  })
  const lignes = liste.data?.data ?? []
  const tout = lignes.length > 0 && lignes.every((l) => selection.includes(l.id))

  return (
    <div className="mx-auto max-w-6xl space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <div className="mr-auto">
          <h1 className="text-2xl font-semibold">Suivi des erreurs</h1>
          <p className="text-sm text-ink-muted">
            Erreurs et alertes des traitements automatiques (imports, lecture OCR, intégrations) de vos dossiers
            {liste.data ? ` — ${liste.data.meta.non_traitees} non traitée(s)` : ''}.
          </p>
        </div>
        <Button variant="ghost" onClick={() => void rafraichir()}>
          <RefreshCw /> Actualiser
        </Button>
        {ecrireDossier && (
          <Button variant="outline" onClick={() => setEffacer(true)}>
            <Eraser /> Effacer l’historique
          </Button>
        )}
      </div>

      <Card className="flex flex-wrap items-center gap-2 p-3">
        <Input placeholder="Rechercher une erreur…" className="w-64" {...filtre('search')} />
        <Select aria-label="Origine" className="w-48" {...filtre('origine')}>
          <option value="">Toutes origines</option>
          {Object.entries(liste.data?.origines ?? {}).map(([k, v]) => (
            <option key={k} value={k}>
              {v}
            </option>
          ))}
        </Select>
        <Select aria-label="Type" className="w-36" {...filtre('type_message')}>
          <option value="">Tous types</option>
          <option value="erreur">Erreurs</option>
          <option value="alerte">Alertes</option>
          <option value="info">Informations</option>
        </Select>
        <Select aria-label="Statut" className="w-36" {...filtre('statut')}>
          <option value="">Tous statuts</option>
          <option value="nouveau">À traiter</option>
          <option value="traite">Traitées</option>
        </Select>
        {ecrireDossier && selection.length > 0 && (
          <div className="ml-auto flex gap-2">
            <Button size="sm" onClick={() => traiter.mutate('traite')} disabled={traiter.isPending}>
              <CheckCheck /> Marquer traitée(s) ({selection.length})
            </Button>
            <Button size="sm" variant="outline" onClick={() => traiter.mutate('nouveau')} disabled={traiter.isPending}>
              <RotateCcw /> Rouvrir
            </Button>
          </div>
        )}
      </Card>

      <Card className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="w-8 px-3 py-2">
                <input type="checkbox" aria-label="Tout sélectionner" checked={tout} onChange={() => setSelection(tout ? [] : lignes.map((l) => l.id))} />
              </th>
              <th className="px-3 py-2">Message</th>
              <th className="px-3 py-2">Dossier</th>
              <th className="px-3 py-2">Origine</th>
              <th className="px-3 py-2">Type</th>
              <th className="px-3 py-2">Statut</th>
              <th className="px-3 py-2">Date</th>
            </tr>
          </thead>
          <tbody className={cn(liste.isFetching && 'opacity-60')}>
            {lignes.map((l) => (
              <tr key={l.id} className="border-t border-line align-top">
                <td className="px-3 py-2">
                  <input
                    type="checkbox"
                    aria-label={`Sélectionner l’erreur ${l.id}`}
                    checked={selection.includes(l.id)}
                    onChange={() => setSelection((s) => (s.includes(l.id) ? s.filter((x) => x !== l.id) : [...s, l.id]))}
                  />
                </td>
                <td className="px-3 py-2">
                  {l.message}
                  {l.lien && (
                    <Link to={l.lien} className="ml-2 text-xs text-accent hover:underline">
                      Voir
                    </Link>
                  )}
                </td>
                <td className="px-3 py-2 text-ink-muted">{l.dossier?.raison_sociale ?? 'Cabinet'}</td>
                <td className="px-3 py-2">{l.origine_libelle}</td>
                <td className="px-3 py-2">
                  <Badge ton={l.type_message === 'erreur' ? 'neutre' : l.type_message === 'alerte' ? 'alerte' : 'accent'} className={cn(l.type_message === 'erreur' && 'bg-danger/10 text-danger')}>
                    {l.type_message === 'erreur' ? 'Erreur' : l.type_message === 'alerte' ? 'Alerte' : 'Info'}
                  </Badge>
                </td>
                <td className="px-3 py-2">{l.statut === 'traite' ? <Badge ton="succes">Traitée</Badge> : <Badge ton="alerte">À traiter</Badge>}</td>
                <td className="whitespace-nowrap px-3 py-2 text-ink-muted">{new Date(l.date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' })}</td>
              </tr>
            ))}
            {liste.data && lignes.length === 0 && (
              <tr>
                <td colSpan={7} className="px-3 py-10 text-center text-ink-muted">
                  Aucune erreur pour ces critères.
                </td>
              </tr>
            )}
          </tbody>
        </table>
        {liste.data && liste.data.meta.pages > 1 && (
          <div className="flex items-center justify-end gap-2 border-t border-line px-3 py-2 text-sm">
            <span className="text-ink-muted">
              Page {page} / {liste.data.meta.pages}
            </span>
            <Button size="sm" variant="outline" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
              Précédent
            </Button>
            <Button size="sm" variant="outline" disabled={page >= liste.data.meta.pages} onClick={() => setPage((p) => p + 1)}>
              Suivant
            </Button>
          </div>
        )}
      </Card>

      <Confirm
        ouvert={effacer}
        titre="Effacer l’historique"
        message="Les erreurs déjà marquées comme traitées seront supprimées. Les erreurs à traiter sont conservées."
        libelleAction="Effacer"
        enCours={vider.isPending}
        onConfirmer={() => vider.mutate()}
        onFermer={() => setEffacer(false)}
      />
    </div>
  )
}
