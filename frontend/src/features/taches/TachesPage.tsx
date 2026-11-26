import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CalendarClock, ExternalLink, Loader2, MessageSquare, Plus, Send, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { useMe } from '@/features/auth/api'
import { useDroits } from '@/lib/droits'
import { http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'

export type Tache = {
  id: number
  titre: string
  description: string | null
  priorite: 'basse' | 'normale' | 'haute' | 'urgente'
  statut: 'ouverte' | 'en_cours' | 'terminee' | 'annulee'
  echeance: string | null
  en_retard: boolean
  origine: string
  lien: string | null
  dossier: { id: number; code: string; raison_sociale: string } | null
  assignee: { id: number; name: string } | null
  auteur: { id: number; name: string } | null
  commentaires_count: number | null
  created_at: string
}
type Detail = Tache & { commentaires: { id: number; texte: string; auteur: string | null; date: string }[] }
type Liste = { data: Tache[]; references: { priorites: Record<string, string>; statuts: Record<string, string>; utilisateurs: { id: number; name: string }[] } }
type Dossier = { id: number; code: string; raison_sociale: string }

const TON_PRIORITE: Record<string, 'neutre' | 'succes' | 'alerte' | 'accent'> = { basse: 'neutre', normale: 'accent', haute: 'alerte', urgente: 'alerte' }
const date = (d: string | null) => (d ? d.split('-').reverse().join('/') : '—')

/** Mes tâches : tâches du cabinet (assignées, toutes, créées par moi), suivi et commentaires. */
export function TachesPage() {
  const qc = useQueryClient()
  const [params, setParams] = useSearchParams()
  const [vue, setVue] = useState<'mes' | 'toutes' | 'creees'>('mes')
  const [statut, setStatut] = useState<'a_faire' | 'terminees' | 'toutes'>('a_faire')
  const [recherche, setRecherche] = useState('')
  const [creation, setCreation] = useState(false)
  const ouverte = params.get('tache')

  const liste = useQuery({
    queryKey: ['taches', vue, statut, recherche],
    queryFn: async () => (await http.get<Liste>('/taches', { params: { vue, statut, search: recherche || undefined } })).data,
  })
  const maj = useMutation({
    mutationFn: ({ id, donnees }: { id: number; donnees: Record<string, unknown> }) => http.put(`/taches/${id}`, donnees),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['taches'] }),
    onError: (e) => toast.error(messageErreur(e)),
  })
  const refs = liste.data?.references

  return (
    <div className="mx-auto max-w-6xl space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <div className="mr-auto">
          <h1 className="text-2xl font-semibold">Mes tâches</h1>
          <p className="text-sm text-ink-muted">Tâches du cabinet : échéances, priorités, suivi et commentaires.</p>
        </div>
        <Button onClick={() => setCreation(true)}>
          <Plus /> Nouvelle tâche
        </Button>
      </div>

      <Card className="flex flex-wrap items-center gap-2 p-3">
        <div className="flex rounded-lg border border-line p-0.5">
          {(
            [
              ['mes', 'Assignées à moi'],
              ['creees', 'Créées par moi'],
              ['toutes', 'Toutes'],
            ] as const
          ).map(([k, l]) => (
            <button key={k} onClick={() => setVue(k)} className={cn('rounded-md px-3 py-1 text-sm', vue === k ? 'bg-accent text-white' : 'text-ink-muted hover:text-ink')}>
              {l}
            </button>
          ))}
        </div>
        <Select aria-label="Statut" value={statut} onChange={(e) => setStatut(e.target.value as typeof statut)} className="w-40">
          <option value="a_faire">À faire</option>
          <option value="terminees">Terminées</option>
          <option value="toutes">Toutes</option>
        </Select>
        <Input placeholder="Rechercher…" value={recherche} onChange={(e) => setRecherche(e.target.value)} className="ml-auto w-64" />
      </Card>

      <Card className="overflow-x-auto">
        {liste.isLoading ? (
          <Loader2 className="mx-auto my-10 animate-spin text-ink-muted" />
        ) : (
          <table className="w-full text-sm">
            <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
              <tr>
                <th className="px-3 py-2">Priorité</th>
                <th className="px-3 py-2">Tâche</th>
                <th className="px-3 py-2">Dossier</th>
                <th className="px-3 py-2">Assignée à</th>
                <th className="px-3 py-2">Échéance</th>
                <th className="px-3 py-2">Statut</th>
              </tr>
            </thead>
            <tbody>
              {(liste.data?.data ?? []).map((t) => (
                <tr key={t.id} className="cursor-pointer border-t border-line hover:bg-surface-muted/50" onClick={() => setParams({ tache: String(t.id) })}>
                  <td className="px-3 py-2">
                    <Badge ton={TON_PRIORITE[t.priorite]} className={cn(t.priorite === 'urgente' && 'bg-danger/10 text-danger')}>
                      {refs?.priorites[t.priorite]}
                    </Badge>
                  </td>
                  <td className="px-3 py-2">
                    <span className={cn('font-medium', !['ouverte', 'en_cours'].includes(t.statut) && 'text-ink-muted line-through')}>{t.titre}</span>
                    {(t.commentaires_count ?? 0) > 0 && (
                      <span className="ml-2 inline-flex items-center gap-0.5 text-xs text-ink-muted">
                        <MessageSquare className="size-3" /> {t.commentaires_count}
                      </span>
                    )}
                    {t.origine === 'controle' && <span className="ml-2 text-xs text-ink-muted">· contrôle général</span>}
                  </td>
                  <td className="px-3 py-2 text-ink-muted">{t.dossier?.raison_sociale ?? 'Cabinet'}</td>
                  <td className="px-3 py-2">{t.assignee?.name ?? '—'}</td>
                  <td className={cn('whitespace-nowrap px-3 py-2', t.en_retard && 'font-medium text-danger')}>{date(t.echeance)}</td>
                  <td className="px-3 py-2" onClick={(e) => e.stopPropagation()}>
                    <Select aria-label={`Statut de ${t.titre}`} value={t.statut} onChange={(e) => maj.mutate({ id: t.id, donnees: { statut: e.target.value } })} className="h-8 w-32">
                      {Object.entries(refs?.statuts ?? {}).map(([k, v]) => (
                        <option key={k} value={k}>
                          {v}
                        </option>
                      ))}
                    </Select>
                  </td>
                </tr>
              ))}
              {liste.data?.data.length === 0 && (
                <tr>
                  <td colSpan={6} className="px-3 py-10 text-center text-ink-muted">
                    Aucune tâche.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        )}
      </Card>

      {creation && refs && <EditeurTache references={refs} onFermer={() => setCreation(false)} />}
      {ouverte && refs && <DetailTache id={Number(ouverte)} references={refs} onFermer={() => setParams({})} />}
    </div>
  )
}

function useDossiers() {
  return useQuery({ queryKey: ['entreprises', 'liste-taches'], queryFn: async () => (await http.get<{ data: Dossier[] }>('/entreprises', { params: { per_page: 200, sort: 'raison_sociale' } })).data.data })
}

function EditeurTache({ references, tache, onFermer }: { references: Liste['references']; tache?: Detail; onFermer: () => void }) {
  const qc = useQueryClient()
  const { data: moi } = useMe()
  const dossiers = useDossiers()
  const [f, setF] = useState({
    titre: tache?.titre ?? '',
    description: tache?.description ?? '',
    entreprise_id: tache?.dossier ? String(tache.dossier.id) : '',
    assignee_id: tache?.assignee ? String(tache.assignee.id) : String(moi?.id ?? ''),
    echeance: tache?.echeance ?? '',
    priorite: tache?.priorite ?? 'normale',
  })
  const champ = (k: keyof typeof f) => ({ value: f[k], onChange: (e: { target: { value: string } }) => setF({ ...f, [k]: e.target.value }) })
  const enregistrer = useMutation({
    mutationFn: () => {
      const corps = { ...f, description: f.description || null, entreprise_id: f.entreprise_id ? Number(f.entreprise_id) : null, assignee_id: f.assignee_id ? Number(f.assignee_id) : null, echeance: f.echeance || null }
      return tache ? http.put(`/taches/${tache.id}`, corps) : http.post('/taches', corps)
    },
    onSuccess: async () => {
      toast.success(tache ? 'Tâche mise à jour.' : 'Tâche créée.')
      await qc.invalidateQueries({ queryKey: ['taches'] })
      onFermer()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  return (
    <Dialog open onOpenChange={(v) => !v && onFermer()}>
      <DialogContent
        titre={tache ? 'Modifier la tâche' : 'Nouvelle tâche'}
        taille="lg"
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button onClick={() => enregistrer.mutate()} disabled={enregistrer.isPending || f.titre.trim() === ''}>
              Enregistrer
            </Button>
          </>
        }
      >
        <div className="grid gap-3 sm:grid-cols-2">
          <div className="space-y-1 sm:col-span-2">
            <Label htmlFor="t-titre">Titre *</Label>
            <Input id="t-titre" {...champ('titre')} autoFocus />
          </div>
          <div className="space-y-1 sm:col-span-2">
            <Label htmlFor="t-desc">Description</Label>
            <textarea id="t-desc" rows={4} {...champ('description')} className="w-full rounded-lg border border-line bg-surface px-3 py-2 text-sm" />
          </div>
          <div className="space-y-1">
            <Label htmlFor="t-dossier">Dossier</Label>
            <Select id="t-dossier" {...champ('entreprise_id')}>
              <option value="">Cabinet (aucun dossier)</option>
              {(dossiers.data ?? []).map((d) => (
                <option key={d.id} value={d.id}>
                  {d.raison_sociale}
                </option>
              ))}
            </Select>
          </div>
          <div className="space-y-1">
            <Label htmlFor="t-assignee">Assignée à</Label>
            <Select id="t-assignee" {...champ('assignee_id')}>
              <option value="">—</option>
              {references.utilisateurs.map((u) => (
                <option key={u.id} value={u.id}>
                  {u.name}
                </option>
              ))}
            </Select>
          </div>
          <div className="space-y-1">
            <Label htmlFor="t-echeance">Échéance</Label>
            <Input id="t-echeance" type="date" {...champ('echeance')} />
          </div>
          <div className="space-y-1">
            <Label htmlFor="t-priorite">Priorité</Label>
            <Select id="t-priorite" {...champ('priorite')}>
              {Object.entries(references.priorites).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </Select>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  )
}

function DetailTache({ id, references, onFermer }: { id: number; references: Liste['references']; onFermer: () => void }) {
  const qc = useQueryClient()
  const { data: moi } = useMe()
  const { gererCabinet } = useDroits()
  const [texte, setTexte] = useState('')
  const [edition, setEdition] = useState(false)
  const [suppression, setSuppression] = useState(false)
  const detail = useQuery({ queryKey: ['taches', 'detail', id], queryFn: async () => (await http.get<{ data: Detail }>(`/taches/${id}`)).data.data })
  const commenter = useMutation({
    mutationFn: async () => (await http.post<{ data: Detail }>(`/taches/${id}/commentaires`, { texte })).data.data,
    onSuccess: async (d) => {
      qc.setQueryData(['taches', 'detail', id], d)
      setTexte('')
      await qc.invalidateQueries({ queryKey: ['taches'], exact: false })
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const supprimer = useMutation({
    mutationFn: () => http.delete(`/taches/${id}`),
    onSuccess: async () => {
      toast.success('Tâche supprimée.')
      await qc.invalidateQueries({ queryKey: ['taches'] })
      onFermer()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const t = detail.data

  if (edition && t) return <EditeurTache references={references} tache={t} onFermer={() => setEdition(false)} />

  return (
    <Dialog open onOpenChange={(v) => !v && onFermer()}>
      <DialogContent
        titre={t?.titre ?? 'Tâche'}
        taille="lg"
        pied={
          t && (
            <>
              {(t.auteur?.id === moi?.id || gererCabinet) && (
                <Button variant="ghost" className="mr-auto text-danger" onClick={() => setSuppression(true)}>
                  <Trash2 /> Supprimer
                </Button>
              )}
              <Button variant="outline" onClick={() => setEdition(true)}>
                Modifier
              </Button>
              <Button onClick={onFermer}>Fermer</Button>
            </>
          )
        }
      >
        {!t ? (
          <Loader2 className="mx-auto my-8 animate-spin text-ink-muted" />
        ) : (
          <div className="space-y-4 text-sm">
            <div className="flex flex-wrap gap-2">
              <Badge ton={TON_PRIORITE[t.priorite]}>{references.priorites[t.priorite]}</Badge>
              <Badge>{references.statuts[t.statut]}</Badge>
              {t.echeance && (
                <span className={cn('inline-flex items-center gap-1 text-xs', t.en_retard ? 'text-danger' : 'text-ink-muted')}>
                  <CalendarClock className="size-3.5" /> {date(t.echeance)}
                  {t.en_retard && ' (en retard)'}
                </span>
              )}
              <span className="text-xs text-ink-muted">
                {t.dossier?.raison_sociale ?? 'Cabinet'} · assignée à {t.assignee?.name ?? '—'} · créée par {t.auteur?.name ?? 'le système'}
              </span>
            </div>
            {t.description && <p className="whitespace-pre-line rounded-lg bg-surface-muted p-3">{t.description}</p>}
            {t.lien && (
              <Link to={t.lien} className="inline-flex items-center gap-1 text-accent hover:underline">
                <ExternalLink className="size-3.5" /> Ouvrir l’écran concerné
              </Link>
            )}
            <div className="space-y-2">
              <h3 className="font-semibold">Commentaires</h3>
              {t.commentaires.map((c) => (
                <div key={c.id} className="rounded-lg border border-line p-2">
                  <p className="text-xs text-ink-muted">
                    {c.auteur ?? '—'} · {new Date(c.date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' })}
                  </p>
                  <p className="whitespace-pre-line">{c.texte}</p>
                </div>
              ))}
              {t.commentaires.length === 0 && <p className="text-ink-muted">Aucun commentaire.</p>}
              <div className="flex gap-2">
                <Input placeholder="Ajouter un commentaire…" value={texte} onChange={(e) => setTexte(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && texte.trim() && commenter.mutate()} />
                <Button onClick={() => commenter.mutate()} disabled={commenter.isPending || texte.trim() === ''} aria-label="Envoyer le commentaire">
                  <Send />
                </Button>
              </div>
            </div>
          </div>
        )}
        <Confirm
          ouvert={suppression}
          titre="Supprimer la tâche"
          message="La tâche et ses commentaires seront supprimés définitivement."
          enCours={supprimer.isPending}
          onConfirmer={() => supprimer.mutate()}
          onFermer={() => setSuppression(false)}
        />
      </DialogContent>
    </Dialog>
  )
}
