import { useQuery } from '@tanstack/react-query'
import { CloudUpload, FileText, Send, Trash2, X } from 'lucide-react'
import { useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'
import { MOIS } from '@/features/dm/api'
import { taille, type TypeDocument } from './api'

type Envoi = { id: string; fichier: File; progression: number; etat: 'attente' | 'envoi' | 'envoye' | 'doublon' | 'erreur'; message?: string }

const ACCEPTES = '.pdf,.jpg,.jpeg,.png,.tif,.tiff'

/**
 * Comptabilité générale → Envoi documents : dépôt des pièces du dossier pour un mois et un type,
 * en envoi simple (un fichier) ou multiple (glisser-déposer de plusieurs fichiers).
 */
export function EnvoiDocumentsPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const exercice = useContextStore((s) => s.exercice)
  const { ecrireDossier } = useDroits()
  const navigate = useNavigate()
  const entree = useRef<HTMLInputElement>(null)
  const [multiple, setMultiple] = useState(true)
  const [annee, setAnnee] = useState(() => Number((exercice?.date_debut ?? new Date().toISOString()).slice(0, 4)))
  const [mois, setMois] = useState(() => new Date().getMonth() + 1)
  const [typeId, setTypeId] = useState('')
  const [description, setDescription] = useState('')
  const [envois, setEnvois] = useState<Envoi[]>([])
  const [survol, setSurvol] = useState(false)
  const [enCours, setEnCours] = useState(false)

  const types = useQuery({
    queryKey: ['types-documents', 'actifs'],
    queryFn: async () => (await http.get<{ data: TypeDocument[] }>('/types-documents', { params: { per_page: 500, sort: 'libelle', 'filtre[actif]': 1 } })).data.data,
  })

  const ajouter = (liste: FileList | null) => {
    if (!liste) return
    const nouveaux = Array.from(liste).map((fichier) => ({ id: `${fichier.name}-${fichier.size}-${Math.random()}`, fichier, progression: 0, etat: 'attente' as const }))
    setEnvois((e) => (multiple ? [...e.filter((x) => x.etat !== 'envoye'), ...nouveaux] : nouveaux.slice(0, 1)))
  }
  const maj = (id: string, patch: Partial<Envoi>) => setEnvois((e) => e.map((x) => (x.id === id ? { ...x, ...patch } : x)))

  const envoyer = async () => {
    if (!typeId) {
      toast.error('Choisissez le type de document.')
      return
    }
    setEnCours(true)
    let reussis = 0
    for (const envoi of envois.filter((e) => e.etat === 'attente' || e.etat === 'erreur')) {
      maj(envoi.id, { etat: 'envoi', progression: 0, message: undefined })
      const corps = new FormData()
      corps.append('annee', String(annee))
      corps.append('mois', String(mois))
      corps.append('type_document_id', typeId)
      if (description) corps.append('description', description)
      corps.append('fichiers[]', envoi.fichier)
      try {
        const r = await http.post<{ data: { documents: { numero: string }[]; doublons: { numero: string }[] } }>('/documents', corps, {
          onUploadProgress: (p) => maj(envoi.id, { progression: p.total ? Math.round((p.loaded / p.total) * 100) : 50 }),
        })
        const doublon = r.data.data.doublons[0]
        if (doublon) {
          maj(envoi.id, { etat: 'doublon', progression: 100, message: `Déjà déposé (pièce ${doublon.numero})` })
        } else {
          reussis++
          maj(envoi.id, { etat: 'envoye', progression: 100, message: `Pièce ${r.data.data.documents[0]?.numero}` })
        }
      } catch (e) {
        maj(envoi.id, { etat: 'erreur', message: messageErreur(e) })
      }
    }
    setEnCours(false)
    if (reussis > 0) toast.success(`${reussis} document(s) envoyé(s).`)
  }

  const enAttente = envois.some((e) => e.etat === 'attente' || e.etat === 'erreur')

  return (
    <div className="mx-auto max-w-5xl space-y-4">
      <div className="flex flex-wrap items-center gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Envoi des documents</h1>
          <p className="text-sm text-ink-muted">Pièces de {entreprise.raison_sociale}. Formats : PDF, JPEG, PNG, TIFF. Le texte des PDF est lu automatiquement.</p>
        </div>
        <label className="ml-auto flex cursor-pointer items-center gap-2 text-sm">
          <input type="checkbox" checked={multiple} onChange={(e) => setMultiple(e.target.checked)} className="size-4 accent-[var(--color-accent)]" />
          Envoi multiple
        </label>
      </div>

      <Card className="grid gap-3 p-4 sm:grid-cols-4">
        <div className="space-y-1">
          <Label htmlFor="env-mois">Mois *</Label>
          <Select id="env-mois" value={mois} onChange={(e) => setMois(Number(e.target.value))}>
            {MOIS.map((m, i) => (
              <option key={m} value={i + 1}>
                {m}
              </option>
            ))}
          </Select>
        </div>
        <div className="space-y-1">
          <Label htmlFor="env-annee">Année *</Label>
          <Input id="env-annee" type="number" value={annee} onChange={(e) => setAnnee(Number(e.target.value))} />
        </div>
        <div className="space-y-1 sm:col-span-2">
          <Label htmlFor="env-type">Type de document *</Label>
          <Select id="env-type" value={typeId} onChange={(e) => setTypeId(e.target.value)}>
            <option value="">Type de document…</option>
            {(types.data ?? []).map((t) => (
              <option key={t.id} value={t.id}>
                {t.libelle}
              </option>
            ))}
          </Select>
        </div>
        <div className="space-y-1 sm:col-span-4">
          <Label htmlFor="env-desc">Description</Label>
          <Input id="env-desc" value={description} onChange={(e) => setDescription(e.target.value)} placeholder="Facultatif (ex. factures fournisseurs de la semaine)" />
        </div>
      </Card>

      <Card
        className={cn('border-2 border-dashed p-8 text-center transition-colors', survol ? 'border-accent bg-accent-soft/40' : 'border-line')}
        onDragOver={(e) => {
          e.preventDefault()
          setSurvol(true)
        }}
        onDragLeave={() => setSurvol(false)}
        onDrop={(e) => {
          e.preventDefault()
          setSurvol(false)
          ajouter(e.dataTransfer.files)
        }}
      >
        <CloudUpload className="mx-auto size-10 text-ink-muted" />
        <p className="mt-2 text-sm text-ink-muted">{multiple ? 'Faites glisser les fichiers ici' : 'Faites glisser le fichier ici'}</p>
        <Button variant="outline" className="mt-3" onClick={() => entree.current?.click()} disabled={!ecrireDossier}>
          <FileText /> {multiple ? 'Choisir plusieurs documents' : 'Choisir un document'}
        </Button>
        <input
          ref={entree}
          type="file"
          accept={ACCEPTES}
          multiple={multiple}
          className="hidden"
          aria-label="Fichiers à envoyer"
          onChange={(e) => {
            ajouter(e.target.files)
            e.target.value = ''
          }}
        />
      </Card>

      {envois.length > 0 && (
        <Card className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
              <tr>
                <th className="px-3 py-2">Nom</th>
                <th className="px-3 py-2 text-right">Taille</th>
                <th className="w-64 px-3 py-2">Progression</th>
                <th className="w-12 px-3 py-2" />
              </tr>
            </thead>
            <tbody>
              {envois.map((e) => (
                <tr key={e.id} className="border-t border-line">
                  <td className="px-3 py-2">
                    {e.fichier.name}
                    {e.message && <div className={cn('text-xs', e.etat === 'erreur' || e.etat === 'doublon' ? 'text-danger' : 'text-ink-muted')}>{e.message}</div>}
                  </td>
                  <td className="px-3 py-2 text-right text-ink-muted">{taille(e.fichier.size)}</td>
                  <td className="px-3 py-2">
                    <div className="h-2 overflow-hidden rounded-full bg-surface-muted">
                      <div
                        className={cn('h-full transition-all', e.etat === 'erreur' || e.etat === 'doublon' ? 'bg-danger' : e.etat === 'envoye' ? 'bg-emerald-500' : 'bg-accent')}
                        style={{ width: `${e.etat === 'attente' ? 0 : e.progression}%` }}
                      />
                    </div>
                  </td>
                  <td className="px-3 py-2 text-right">
                    {e.etat !== 'envoi' && (
                      <button title="Retirer" onClick={() => setEnvois((l) => l.filter((x) => x.id !== e.id))} className="rounded p-1 text-ink-muted hover:text-danger">
                        {e.etat === 'envoye' ? <X className="size-4" /> : <Trash2 className="size-4" />}
                      </button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </Card>
      )}

      <div className="flex justify-end gap-2">
        {envois.some((e) => e.etat === 'envoye') && (
          <Button variant="outline" onClick={() => navigate('/comptabilite/traitement-document')}>
            Voir les documents
          </Button>
        )}
        <Button variant="outline" onClick={() => setEnvois([])} disabled={enCours || envois.length === 0}>
          Annuler
        </Button>
        <Button onClick={() => void envoyer()} disabled={!ecrireDossier || enCours || !enAttente}>
          <Send /> Envoyer
        </Button>
      </div>
    </div>
  )
}
