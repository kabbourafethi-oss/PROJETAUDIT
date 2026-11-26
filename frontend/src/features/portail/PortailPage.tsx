import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CloudUpload, Eye, FileText, Loader2, LogOut, Moon, Send, Sun, Trash2 } from 'lucide-react'
import { useRef, useState } from 'react'
import { toast } from 'sonner'
import { MenuNotifications } from '@/components/layout/MenuNotifications'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { useLogout, useMe } from '@/features/auth/api'
import { MOIS } from '@/features/dm/api'
import { taille, TON_STATUT } from '@/features/documents/api'
import { http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useUiStore } from '@/stores/uiStore'

type Dossier = { id: number; code: string; raison_sociale: string; pieces: Record<string, number> }
type TypePortail = { id: number; libelle: string; famille: { libelle: string } | null }
type Piece = {
  id: number
  numero: string
  annee: number
  mois: number
  nom_fichier: string
  mime: string
  taille: number
  description: string | null
  type: string | null
  statut: string
  statut_libelle: string
  motif_rejet: string | null
  envoye_le: string | null
  retirable: boolean
}

const boutonIcone = 'rounded-lg p-2 text-white/80 hover:bg-white/10 hover:text-white [&_svg]:size-5'

/**
 * Portail client : un compte « client » dépose les pièces de ses dossiers et suit leur traitement
 * par le cabinet. C'est le seul écran de ce compte (l'API lui refuse tout le reste).
 */
export function PortailPage() {
  const { data: user } = useMe()
  const logout = useLogout()
  const { theme, basculerTheme } = useUiStore()
  const [choix, setChoix] = useState<number | null>(null)

  const dossiers = useQuery({ queryKey: ['portail', 'dossiers'], queryFn: async () => (await http.get<{ data: Dossier[] }>('/portail/dossiers')).data.data })
  const dossier = dossiers.data?.find((d) => d.id === choix) ?? dossiers.data?.[0] ?? null

  return (
    <div className="flex h-full flex-col">
      <header className="flex h-14 shrink-0 items-center gap-3 bg-topbar px-4 text-white">
        <span className="text-lg font-semibold tracking-tight">ComptaPro</span>
        <span className="hidden text-sm text-white/70 sm:inline">Espace client — {user?.cabinet.nom}</span>
        <div className="ml-auto flex items-center gap-1">
          <MenuNotifications className={boutonIcone} />
          <button type="button" className={boutonIcone} onClick={basculerTheme} aria-label="Changer de thème">
            {theme === 'clair' ? <Moon /> : <Sun />}
          </button>
          <span className="mx-2 hidden text-sm text-white/80 md:inline">{user?.name}</span>
          <button type="button" className={boutonIcone} onClick={() => logout.mutate()} aria-label="Se déconnecter" title="Se déconnecter">
            <LogOut />
          </button>
        </div>
      </header>

      <main className="min-h-0 flex-1 overflow-y-auto p-4 sm:p-6">
        {dossiers.isLoading ? (
          <Loader2 className="mx-auto mt-24 animate-spin text-ink-muted" />
        ) : !dossier ? (
          <Card className="mx-auto max-w-xl p-8 text-center text-sm text-ink-muted">
            Aucun dossier ne vous est encore ouvert. Contactez votre cabinet pour qu’il vous donne accès à votre dossier.
          </Card>
        ) : (
          <EspaceDossier
            key={dossier.id}
            dossier={dossier}
            dossiers={dossiers.data ?? []}
            onChoix={setChoix}
          />
        )}
      </main>
    </div>
  )
}

function EspaceDossier({ dossier, dossiers, onChoix }: { dossier: Dossier; dossiers: Dossier[]; onChoix: (id: number) => void }) {
  const qc = useQueryClient()
  const entree = useRef<HTMLInputElement>(null)
  const [annee, setAnnee] = useState(() => new Date().getFullYear())
  const [mois, setMois] = useState(() => new Date().getMonth() + 1)
  const [typeId, setTypeId] = useState('')
  const [description, setDescription] = useState('')
  const [fichiers, setFichiers] = useState<File[]>([])
  const [survol, setSurvol] = useState(false)
  const [progression, setProgression] = useState<number | null>(null)
  const [filtre, setFiltre] = useState('')

  const types = useQuery({ queryKey: ['portail', 'types'], queryFn: async () => (await http.get<{ data: TypePortail[] }>('/portail/types')).data.data })
  const pieces = useQuery({
    queryKey: ['portail', 'documents', dossier.id, filtre],
    queryFn: async () => (await http.get<{ data: Piece[] }>('/portail/documents', { params: { entreprise_id: dossier.id, statut: filtre || undefined } })).data.data,
  })
  const rafraichir = () => qc.invalidateQueries({ queryKey: ['portail'] })

  const envoyer = useMutation({
    mutationFn: async () => {
      const corps = new FormData()
      corps.append('entreprise_id', String(dossier.id))
      corps.append('annee', String(annee))
      corps.append('mois', String(mois))
      corps.append('type_document_id', typeId)
      if (description) corps.append('description', description)
      fichiers.forEach((f) => corps.append('fichiers[]', f))
      return (
        await http.post<{ data: { documents: Piece[]; doublons: { fichier: string; numero: string }[] } }>('/portail/documents', corps, {
          onUploadProgress: (p) => setProgression(p.total ? Math.round((p.loaded / p.total) * 100) : 50),
        })
      ).data.data
    },
    onSuccess: async (r) => {
      if (r.documents.length) toast.success(`${r.documents.length} pièce(s) envoyée(s) à votre cabinet.`)
      r.doublons.forEach((d) => toast.warning(`« ${d.fichier} » a déjà été envoyé (pièce ${d.numero}).`))
      setFichiers([])
      setDescription('')
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
    onSettled: () => setProgression(null),
  })
  const retirer = useMutation({
    mutationFn: (id: number) => http.delete(`/portail/documents/${id}`),
    onSuccess: async () => {
      toast.success('Pièce retirée.')
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const ouvrir = async (p: Piece) => {
    try {
      const fichier = (await http.get<Blob>(`/portail/documents/${p.id}/fichier`, { responseType: 'blob' })).data
      const url = URL.createObjectURL(fichier)
      window.open(url, '_blank', 'noopener')
      setTimeout(() => URL.revokeObjectURL(url), 60_000)
    } catch (e) {
      toast.error(messageErreur(e))
    }
  }

  const compteurs = [
    { cle: 'envoye', libelle: 'Envoyées', ton: 'text-accent' },
    { cle: 'en_traitement', libelle: 'En traitement', ton: 'text-amber-600 dark:text-amber-400' },
    { cle: 'comptabilise', libelle: 'Comptabilisées', ton: 'text-emerald-600 dark:text-emerald-400' },
    { cle: 'rejete', libelle: 'Rejetées', ton: 'text-danger' },
  ]

  return (
    <div className="mx-auto max-w-5xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Mes pièces</h1>
          <p className="text-sm text-ink-muted">Envoyez vos factures et justificatifs à votre cabinet et suivez leur traitement.</p>
        </div>
        {dossiers.length > 1 && (
          <div className="ml-auto space-y-1">
            <Label htmlFor="portail-dossier">Dossier</Label>
            <Select id="portail-dossier" value={dossier.id} onChange={(e) => onChoix(Number(e.target.value))} className="w-72">
              {dossiers.map((d) => (
                <option key={d.id} value={d.id}>
                  {d.raison_sociale}
                </option>
              ))}
            </Select>
          </div>
        )}
      </div>

      <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        {compteurs.map((c) => (
          <button
            key={c.cle}
            onClick={() => setFiltre(filtre === c.cle ? '' : c.cle)}
            className={cn('rounded-xl border bg-surface p-3 text-left transition-colors', filtre === c.cle ? 'border-accent' : 'border-line hover:border-ink-muted')}
          >
            <span className="text-xs text-ink-muted">{c.libelle}</span>
            <span className={cn('block text-2xl font-semibold', c.ton)}>{dossier.pieces[c.cle] ?? 0}</span>
          </button>
        ))}
      </div>

      <Card className="space-y-3 p-4">
        <h2 className="font-semibold">Envoyer des pièces — {dossier.raison_sociale}</h2>
        <div className="grid gap-3 sm:grid-cols-4">
          <div className="space-y-1">
            <Label htmlFor="p-mois">Mois *</Label>
            <Select id="p-mois" value={mois} onChange={(e) => setMois(Number(e.target.value))}>
              {MOIS.map((m, i) => (
                <option key={m} value={i + 1}>
                  {m}
                </option>
              ))}
            </Select>
          </div>
          <div className="space-y-1">
            <Label htmlFor="p-annee">Année *</Label>
            <Input id="p-annee" type="number" value={annee} onChange={(e) => setAnnee(Number(e.target.value))} />
          </div>
          <div className="space-y-1 sm:col-span-2">
            <Label htmlFor="p-type">Type de pièce *</Label>
            <Select id="p-type" value={typeId} onChange={(e) => setTypeId(e.target.value)}>
              <option value="">Choisir…</option>
              {(types.data ?? []).map((t) => (
                <option key={t.id} value={t.id}>
                  {t.libelle}
                  {t.famille ? ` (${t.famille.libelle})` : ''}
                </option>
              ))}
            </Select>
          </div>
          <div className="space-y-1 sm:col-span-4">
            <Label htmlFor="p-desc">Commentaire pour le cabinet</Label>
            <Input id="p-desc" value={description} onChange={(e) => setDescription(e.target.value)} placeholder="Facultatif" />
          </div>
        </div>
        <div
          className={cn('rounded-xl border-2 border-dashed p-6 text-center transition-colors', survol ? 'border-accent bg-accent-soft/40' : 'border-line')}
          onDragOver={(e) => {
            e.preventDefault()
            setSurvol(true)
          }}
          onDragLeave={() => setSurvol(false)}
          onDrop={(e) => {
            e.preventDefault()
            setSurvol(false)
            const deposes = Array.from(e.dataTransfer.files)
            setFichiers((f) => [...f, ...deposes])
          }}
        >
          <CloudUpload className="mx-auto size-9 text-ink-muted" />
          <p className="mt-1 text-sm text-ink-muted">Glissez vos fichiers ici (PDF, JPEG, PNG, TIFF)</p>
          <Button variant="outline" size="sm" className="mt-2" onClick={() => entree.current?.click()}>
            <FileText /> Choisir des fichiers
          </Button>
          <input
            ref={entree}
            type="file"
            multiple
            accept=".pdf,.jpg,.jpeg,.png,.tif,.tiff"
            className="hidden"
            aria-label="Pièces à envoyer"
            onChange={(e) => {
              // Lire la liste avant de vider le champ : la mise à jour d'état s'exécute plus tard
              const choisis = Array.from(e.target.files ?? [])
              setFichiers((f) => [...f, ...choisis])
              e.target.value = ''
            }}
          />
        </div>
        {fichiers.length > 0 && (
          <ul className="divide-y divide-line rounded-lg border border-line text-sm">
            {fichiers.map((f, i) => (
              <li key={`${f.name}-${i}`} className="flex items-center gap-2 px-3 py-1.5">
                <span className="truncate">{f.name}</span>
                <span className="ml-auto text-xs text-ink-muted">{taille(f.size)}</span>
                <button title="Retirer" onClick={() => setFichiers((l) => l.filter((_, j) => j !== i))} className="rounded p-1 text-ink-muted hover:text-danger">
                  <Trash2 className="size-4" />
                </button>
              </li>
            ))}
          </ul>
        )}
        <div className="flex items-center justify-end gap-3">
          {progression !== null && (
            <div className="h-2 w-40 overflow-hidden rounded-full bg-surface-muted">
              <div className="h-full bg-accent transition-all" style={{ width: `${progression}%` }} />
            </div>
          )}
          <Button onClick={() => envoyer.mutate()} disabled={envoyer.isPending || fichiers.length === 0 || !typeId}>
            {envoyer.isPending ? <Loader2 className="animate-spin" /> : <Send />} Envoyer au cabinet
          </Button>
        </div>
      </Card>

      <Card className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="px-3 py-2">Pièce</th>
              <th className="px-3 py-2">Fichier</th>
              <th className="px-3 py-2">Type</th>
              <th className="px-3 py-2">Période</th>
              <th className="px-3 py-2">Envoyée le</th>
              <th className="px-3 py-2">Statut</th>
              <th className="w-20 px-3 py-2" />
            </tr>
          </thead>
          <tbody>
            {(pieces.data ?? []).map((p) => (
              <tr key={p.id} className="border-t border-line align-top">
                <td className="whitespace-nowrap px-3 py-2 font-mono text-xs">{p.numero}</td>
                <td className="max-w-56 px-3 py-2">
                  <span className="block truncate" title={p.nom_fichier}>
                    {p.nom_fichier}
                  </span>
                  {p.description && <span className="block truncate text-xs text-ink-muted">{p.description}</span>}
                </td>
                <td className="px-3 py-2">{p.type ?? '—'}</td>
                <td className="whitespace-nowrap px-3 py-2">
                  {MOIS[p.mois - 1]} {p.annee}
                </td>
                <td className="whitespace-nowrap px-3 py-2 text-ink-muted">{p.envoye_le ? new Date(p.envoye_le).toLocaleDateString('fr-FR') : '—'}</td>
                <td className="px-3 py-2">
                  <Badge ton={TON_STATUT[p.statut] ?? 'neutre'}>{p.statut_libelle}</Badge>
                  {p.motif_rejet && <span className="mt-1 block text-xs text-danger">Motif : {p.motif_rejet}</span>}
                </td>
                <td className="whitespace-nowrap px-3 py-2 text-right">
                  <button title="Voir" onClick={() => void ouvrir(p)} className="rounded p-1 text-ink-muted hover:bg-surface-muted hover:text-ink">
                    <Eye className="size-4" />
                  </button>
                  {p.retirable && (
                    <button title="Retirer (pas encore pris en charge)" onClick={() => retirer.mutate(p.id)} className="rounded p-1 text-ink-muted hover:bg-surface-muted hover:text-danger">
                      <Trash2 className="size-4" />
                    </button>
                  )}
                </td>
              </tr>
            ))}
            {pieces.data && pieces.data.length === 0 && (
              <tr>
                <td colSpan={7} className="px-3 py-8 text-center text-ink-muted">
                  {filtre ? 'Aucune pièce avec ce statut.' : 'Vous n’avez encore envoyé aucune pièce pour ce dossier.'}
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </Card>
    </div>
  )
}
