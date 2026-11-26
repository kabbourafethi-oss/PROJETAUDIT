import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Loader2, Pencil, Plus, Trash2, UserRound } from 'lucide-react'
import { useMemo, useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { useMe } from '@/features/auth/api'
import { useDroits } from '@/lib/droits'
import { estErreurApi, http, messageErreur, type Paginated } from '@/lib/http'

type Utilisateur = {
  id: number
  name: string
  email: string
  statut: 'actif' | 'suspendu'
  role: string | null
  role_libelle: string | null
  voit_tous_les_dossiers: boolean
  entreprises: { id: number; code: string; raison_sociale: string }[]
  dernier_login_at: string | null
}
type Role = { value: string; libelle: string }
type Dossier = { id: number; code: string; raison_sociale: string }
type Formulaire = { name: string; email: string; role: string; statut: 'actif' | 'suspendu'; password: string; entreprises: number[] }

const date = (iso: string | null) => (iso ? new Date(iso).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }) : 'Jamais')

/**
 * Profile → Gestion profile : utilisateurs du cabinet, rôle, statut et dossiers affectés.
 * Les administrateurs et experts-comptables voient tous les dossiers ; les autres rôles
 * ne voient que les dossiers qui leur sont affectés.
 */
export function GestionProfilePage() {
  const { gererCabinet } = useDroits()
  const { data: moi } = useMe()
  const qc = useQueryClient()
  const [edition, setEdition] = useState<Utilisateur | 'nouveau' | null>(null)
  const [suppression, setSuppression] = useState<Utilisateur | null>(null)

  const liste = useQuery({
    queryKey: ['utilisateurs'],
    queryFn: async () => (await http.get<{ data: Utilisateur[]; meta: { roles: Role[] } }>('/utilisateurs')).data,
    enabled: gererCabinet,
  })
  const dossiers = useQuery({
    queryKey: ['utilisateurs', 'dossiers'],
    queryFn: async () => (await http.get<Paginated<Dossier>>('/entreprises', { params: { per_page: 200 } })).data.data,
    enabled: gererCabinet,
  })

  const supprimer = useMutation({
    mutationFn: (u: Utilisateur) => http.delete(`/utilisateurs/${u.id}`),
    onSuccess: async () => {
      toast.success('Utilisateur supprimé.')
      await qc.invalidateQueries({ queryKey: ['utilisateurs'] })
    },
    onError: (e) => toast.error(messageErreur(e)),
    onSettled: () => setSuppression(null),
  })

  if (!gererCabinet) {
    return (
      <Card className="mx-auto max-w-xl p-8 text-center text-ink-muted">
        La gestion des utilisateurs est réservée aux administrateurs et aux experts-comptables du cabinet.
      </Card>
    )
  }

  return (
    <div className="mx-auto max-w-6xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Gestion profile</h1>
          <p className="text-sm text-ink-muted">Utilisateurs du cabinet, rôles et dossiers affectés.</p>
        </div>
        <Button className="ml-auto" onClick={() => setEdition('nouveau')}>
          <Plus /> Ajouter un utilisateur
        </Button>
      </div>

      <Card className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="px-4 py-2">Utilisateur</th>
              <th className="px-4 py-2">Rôle</th>
              <th className="px-4 py-2">Dossiers</th>
              <th className="px-4 py-2">Statut</th>
              <th className="px-4 py-2">Dernière connexion</th>
              <th className="px-4 py-2 text-right">Actions</th>
            </tr>
          </thead>
          <tbody>
            {liste.isPending && (
              <tr>
                <td colSpan={6} className="py-8 text-center">
                  <Loader2 className="mx-auto animate-spin text-ink-muted" />
                </td>
              </tr>
            )}
            {liste.data?.data.map((u) => (
              <tr key={u.id} className="border-t border-line">
                <td className="px-4 py-2">
                  <div className="flex items-center gap-2">
                    <UserRound className="size-4 text-ink-muted" />
                    <div>
                      <p className="font-medium">
                        {u.name} {u.id === moi?.id && <span className="text-xs text-ink-muted">(vous)</span>}
                      </p>
                      <p className="text-xs text-ink-muted">{u.email}</p>
                    </div>
                  </div>
                </td>
                <td className="px-4 py-2">{u.role_libelle ?? '—'}</td>
                <td className="px-4 py-2">
                  {u.voit_tous_les_dossiers ? (
                    <span className="text-ink-muted">Tous les dossiers</span>
                  ) : u.entreprises.length === 0 ? (
                    <span className="text-amber-700 dark:text-amber-400">Aucun dossier</span>
                  ) : (
                    <span title={u.entreprises.map((e) => `${e.code} — ${e.raison_sociale}`).join('\n')}>{u.entreprises.length} dossier(s)</span>
                  )}
                </td>
                <td className="px-4 py-2">{u.statut === 'actif' ? <Badge ton="succes">Actif</Badge> : <Badge ton="alerte">Suspendu</Badge>}</td>
                <td className="px-4 py-2 tabular text-ink-muted">{date(u.dernier_login_at)}</td>
                <td className="px-4 py-2">
                  <div className="flex justify-end gap-1">
                    <Button variant="ghost" size="sm" aria-label={`Modifier ${u.name}`} onClick={() => setEdition(u)}>
                      <Pencil />
                    </Button>
                    {u.id !== moi?.id && (
                      <Button variant="ghost" size="sm" aria-label={`Supprimer ${u.name}`} onClick={() => setSuppression(u)}>
                        <Trash2 />
                      </Button>
                    )}
                  </div>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>

      {edition && liste.data && (
        <DialogueUtilisateur
          utilisateur={edition === 'nouveau' ? null : edition}
          roles={liste.data.meta.roles}
          dossiers={dossiers.data ?? []}
          estMoi={edition !== 'nouveau' && edition.id === moi?.id}
          onFermer={() => setEdition(null)}
        />
      )}
      <Confirm
        ouvert={suppression !== null}
        titre="Supprimer l'utilisateur"
        message={`Supprimer le compte de ${suppression?.name ?? ''} ? Ses sessions sont fermées ; ses écritures et son historique sont conservés.`}
        libelleAction="Supprimer"
        enCours={supprimer.isPending}
        onConfirmer={() => suppression && supprimer.mutate(suppression)}
        onFermer={() => setSuppression(null)}
      />
    </div>
  )
}

function DialogueUtilisateur({ utilisateur, roles, dossiers, estMoi, onFermer }: { utilisateur: Utilisateur | null; roles: Role[]; dossiers: Dossier[]; estMoi: boolean; onFermer: () => void }) {
  const qc = useQueryClient()
  const [f, setF] = useState<Formulaire>(() => ({
    name: utilisateur?.name ?? '',
    email: utilisateur?.email ?? '',
    role: utilisateur?.role ?? 'collaborateur',
    statut: utilisateur?.statut ?? 'actif',
    password: '',
    entreprises: utilisateur?.entreprises.map((e) => e.id) ?? [],
  }))
  const [erreurs, setErreurs] = useState<Record<string, string>>({})
  const [filtre, setFiltre] = useState('')
  const voitTout = roles.length > 0 && ['admin_cabinet', 'expert_comptable'].includes(f.role)
  const dossiersFiltres = useMemo(
    () => dossiers.filter((d) => `${d.code} ${d.raison_sociale}`.toLowerCase().includes(filtre.toLowerCase())),
    [dossiers, filtre],
  )

  const enregistrer = useMutation({
    mutationFn: async () => {
      const donnees = { ...f, password: f.password || undefined }
      return utilisateur ? http.put(`/utilisateurs/${utilisateur.id}`, donnees) : http.post('/utilisateurs', donnees)
    },
    onSuccess: async () => {
      toast.success(utilisateur ? 'Utilisateur modifié.' : 'Utilisateur créé.')
      await qc.invalidateQueries({ queryKey: ['utilisateurs'] })
      onFermer()
    },
    onError: (e) => {
      const errs = estErreurApi(e) ? e.response?.data?.errors : undefined
      if (errs) setErreurs(Object.fromEntries(Object.entries(errs).map(([k, v]) => [k.replace(/\.\d+$/, ''), v[0] ?? ''])))
      else toast.error(messageErreur(e))
    },
  })

  const champ = (nom: 'name' | 'email' | 'password', libelle: string, type = 'text', aide?: string) => (
    <div className="space-y-1">
      <Label htmlFor={`u-${nom}`}>{libelle}</Label>
      <Input id={`u-${nom}`} type={type} value={f[nom]} autoComplete={nom === 'password' ? 'new-password' : 'off'} aria-invalid={!!erreurs[nom]} onChange={(e) => setF((x) => ({ ...x, [nom]: e.target.value }))} />
      {erreurs[nom] ? <p className="text-xs text-danger">{erreurs[nom]}</p> : aide && <p className="text-xs text-ink-muted">{aide}</p>}
    </div>
  )

  const basculer = (id: number) => setF((x) => ({ ...x, entreprises: x.entreprises.includes(id) ? x.entreprises.filter((e) => e !== id) : [...x.entreprises, id] }))

  return (
    <Dialog open onOpenChange={(o) => !o && onFermer()}>
      <DialogContent
        taille="lg"
        titre={utilisateur ? `Modifier ${utilisateur.name}` : 'Ajouter un utilisateur'}
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button onClick={() => enregistrer.mutate()} disabled={enregistrer.isPending}>
              {enregistrer.isPending && <Loader2 className="animate-spin" />}
              Enregistrer
            </Button>
          </>
        }
      >
        <div className="grid gap-3 sm:grid-cols-2">
          {champ('name', 'Nom')}
          {champ('email', 'Email', 'email')}
          <div className="space-y-1">
            <Label htmlFor="u-role">Rôle</Label>
            <Select id="u-role" value={f.role} disabled={estMoi} aria-invalid={!!erreurs.role} onChange={(e) => setF((x) => ({ ...x, role: e.target.value }))}>
              {roles.map((r) => (
                <option key={r.value} value={r.value}>
                  {r.libelle}
                </option>
              ))}
            </Select>
            {erreurs.role && <p className="text-xs text-danger">{erreurs.role}</p>}
          </div>
          <div className="space-y-1">
            <Label htmlFor="u-statut">Statut</Label>
            <Select id="u-statut" value={f.statut} disabled={estMoi} aria-invalid={!!erreurs.statut} onChange={(e) => setF((x) => ({ ...x, statut: e.target.value as Formulaire['statut'] }))}>
              <option value="actif">Actif</option>
              <option value="suspendu">Suspendu (connexion bloquée)</option>
            </Select>
            {erreurs.statut && <p className="text-xs text-danger">{erreurs.statut}</p>}
          </div>
          {champ('password', utilisateur ? 'Nouveau mot de passe' : 'Mot de passe initial', 'password', utilisateur ? 'Laisser vide pour ne pas le changer.' : '8 caractères minimum, lettres et chiffres.')}
        </div>

        <div className="mt-4 space-y-2">
          <div className="flex items-end gap-3">
            <p className="text-sm font-medium">Dossiers affectés</p>
            {!voitTout && <span className="text-xs text-ink-muted">{f.entreprises.length} sélectionné(s)</span>}
            {!voitTout && dossiers.length > 8 && <Input placeholder="Filtrer…" value={filtre} onChange={(e) => setFiltre(e.target.value)} className="ml-auto h-8 w-48" />}
          </div>
          {voitTout ? (
            <p className="rounded-lg bg-surface-muted px-3 py-2 text-sm text-ink-muted">Ce rôle voit tous les dossiers du cabinet, sans affectation.</p>
          ) : (
            <div className="max-h-56 overflow-y-auto rounded-lg border border-line">
              {dossiersFiltres.map((d) => (
                <label key={d.id} className="flex cursor-pointer items-center gap-2 border-b border-line px-3 py-1.5 text-sm last:border-0 hover:bg-surface-muted">
                  <input type="checkbox" className="accent-[var(--accent)]" checked={f.entreprises.includes(d.id)} onChange={() => basculer(d.id)} />
                  <span className="font-mono text-xs">{d.code}</span> {d.raison_sociale}
                </label>
              ))}
              {dossiersFiltres.length === 0 && <p className="px-3 py-4 text-center text-sm text-ink-muted">Aucun dossier.</p>}
            </div>
          )}
          {erreurs.entreprises && <p className="text-xs text-danger">{erreurs.entreprises}</p>}
        </div>
      </DialogContent>
    </Dialog>
  )
}
