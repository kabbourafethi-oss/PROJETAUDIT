import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Ban, Download, Eye, FileCog, FolderCog, Loader2, PenLine, RefreshCw, ScanText, Search, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { MOIS } from '@/features/dm/api'
import { useDroits } from '@/lib/droits'
import { nettoyer, telechargerEtat } from '@/lib/export'
import { http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'
import { STATUTS_ECRITURE, STATUTS_OCR, TON_STATUT, type Classeur, type DocumentResume } from './api'
import { VisionneuseDocument } from './VisionneuseDocument'

type Reponse = { data: DocumentResume[]; meta: { total: number; page: number; pages: number } }

/**
 * Comptabilité générale → Traitement de document (« Validation documents comptables » de Kompta) :
 * documents du dossier filtrés par période, famille, contenu lu, statuts ; traitement en saisie
 * avec la pièce à côté, rejet motivé, relance de la lecture OCR, archive du mois.
 */
export function TraitementDocumentsPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const exercice = useContextStore((s) => s.exercice)
  const { ecrireDossier } = useDroits()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const [periode, setPeriode] = useState<'mensuelle' | 'exercice' | 'periode'>('mensuelle')
  const [annee, setAnnee] = useState(() => Number((exercice?.date_debut ?? new Date().toISOString()).slice(0, 4)))
  const [mois, setMois] = useState(() => new Date().getMonth() + 1)
  const [du, setDu] = useState('')
  const [au, setAu] = useState('')
  const [familleId, setFamilleId] = useState('')
  const [contenu, setContenu] = useState('')
  const [filtres, setFiltres] = useState<Record<string, string>>({})
  const [page, setPage] = useState(1)
  const [apercu, setApercu] = useState<DocumentResume | null>(null)
  const [rejet, setRejet] = useState<DocumentResume | null>(null)
  const [suppression, setSuppression] = useState<DocumentResume | null>(null)
  const [recherche, setRecherche] = useState(0)

  const classeur = useQuery({ queryKey: ['classeur'], queryFn: async () => (await http.get<{ data: Classeur }>('/classeur')).data.data })
  const types = classeur.data ? [...classeur.data.familles.flatMap((f) => f.types), ...classeur.data.sans_famille] : []

  const params = { periode, annee, mois, du: du || undefined, au: au || undefined, famille_id: familleId || undefined, contenu: contenu || undefined, ...filtres, page, per_page: 50 }
  const liste = useQuery({
    queryKey: ['documents', entreprise.id, recherche, JSON.stringify(params)],
    queryFn: async () => (await http.get<Reponse>('/documents', { params: nettoyer(params) })).data,
    placeholderData: keepPreviousData,
  })
  const rafraichir = () => qc.invalidateQueries({ queryKey: ['documents'] })

  const analyser = useMutation({
    mutationFn: async (id?: number) => (id ? http.post(`/documents/${id}/analyser`) : http.post('/documents/analyser', { annee, mois: periode === 'mensuelle' ? mois : undefined })),
    onSuccess: async (_, id) => {
      toast.success(id ? 'Lecture relancée.' : 'Données OCR récupérées.')
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const supprimer = useMutation({
    mutationFn: (id: number) => http.delete(`/documents/${id}`),
    onSuccess: async () => {
      toast.success('Document supprimé.')
      setSuppression(null)
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const filtre = (nom: string) => ({
    value: filtres[nom] ?? '',
    onChange: (e: { target: { value: string } }) => {
      setPage(1)
      setFiltres((f) => ({ ...f, [nom]: e.target.value }))
    },
  })

  return (
    <div className="mx-auto max-w-7xl space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <div className="mr-auto">
          <h1 className="text-2xl font-semibold">Validation des documents comptables</h1>
          <p className="text-sm text-ink-muted">Pièces de {entreprise.raison_sociale} : lecture OCR locale, traitement en saisie avec la pièce à côté.</p>
        </div>
        <Button variant="outline" onClick={() => navigate('/comptabilite/types-documents')}>
          <FolderCog /> Classeur et types
        </Button>
        {ecrireDossier && (
          <Button variant="outline" onClick={() => analyser.mutate(undefined)} disabled={analyser.isPending}>
            {analyser.isPending ? <Loader2 className="animate-spin" /> : <ScanText />} Récupérer données OCR
          </Button>
        )}
        <Button variant="outline" onClick={() => telechargerArchive(annee, mois)} disabled={periode !== 'mensuelle'} title="Archive ZIP des documents du mois">
          <Download /> Tous les documents du mois
        </Button>
        <Button variant="ghost" onClick={() => setRecherche((r) => r + 1)}>
          <RefreshCw /> Actualiser
        </Button>
      </div>

      <Card className="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-[160px_160px_100px_200px_1fr_auto]">
        <div className="space-y-1">
          <Label htmlFor="doc-periode">Période *</Label>
          <Select id="doc-periode" value={periode} onChange={(e) => setPeriode(e.target.value as typeof periode)}>
            <option value="exercice">Exercice</option>
            <option value="mensuelle">Mensuelle</option>
            <option value="periode">Période (dates d’envoi)</option>
          </Select>
        </div>
        {periode === 'periode' ? (
          <>
            <div className="space-y-1">
              <Label htmlFor="doc-du">Du</Label>
              <Input id="doc-du" type="date" value={du} onChange={(e) => setDu(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="doc-au">Au</Label>
              <Input id="doc-au" type="date" value={au} onChange={(e) => setAu(e.target.value)} />
            </div>
          </>
        ) : (
          <>
            <div className="space-y-1">
              <Label htmlFor="doc-mois">Mois *</Label>
              <Select id="doc-mois" value={mois} onChange={(e) => setMois(Number(e.target.value))} disabled={periode === 'exercice'}>
                {MOIS.map((m, i) => (
                  <option key={m} value={i + 1}>
                    {m}
                  </option>
                ))}
              </Select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="doc-annee">Année</Label>
              <Input id="doc-annee" type="number" value={annee} onChange={(e) => setAnnee(Number(e.target.value))} disabled={periode === 'exercice'} />
            </div>
          </>
        )}
        <div className="space-y-1">
          <Label htmlFor="doc-famille">Famille de documents</Label>
          <Select id="doc-famille" value={familleId} onChange={(e) => setFamilleId(e.target.value)}>
            <option value="">Toutes</option>
            {(classeur.data?.familles ?? []).map((f) => (
              <option key={f.id} value={f.id}>
                {f.libelle}
              </option>
            ))}
          </Select>
        </div>
        <div className="space-y-1">
          <Label htmlFor="doc-contenu">Contenu</Label>
          <Input id="doc-contenu" placeholder="Texte lu dans le document" value={contenu} onChange={(e) => setContenu(e.target.value)} />
        </div>
        <Button className="self-end" onClick={() => setRecherche((r) => r + 1)}>
          <Search /> Afficher
        </Button>
      </Card>

      <Card className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="px-2 py-2">N° pièce</th>
              <th className="px-2 py-2">Nom fichier</th>
              <th className="px-2 py-2">Date pièce</th>
              <th className="px-2 py-2">Transfert</th>
              <th className="px-2 py-2">Statut</th>
              <th className="px-2 py-2">Type</th>
              <th className="px-2 py-2">Envoyé par</th>
              <th className="px-2 py-2">Description</th>
              <th className="px-2 py-2">S. OCR</th>
              <th className="px-2 py-2">S. écrit.</th>
              <th className="px-2 py-2 text-right">Actions</th>
            </tr>
            <tr className="normal-case">
              <th className="px-1 pb-2"><Input aria-label="Filtre n° pièce" placeholder="Pièce" className="h-8" {...filtre('numero')} /></th>
              <th className="px-1 pb-2"><Input aria-label="Filtre nom" placeholder="Nom fichier" className="h-8" {...filtre('nom_fichier')} /></th>
              <th />
              <th />
              <th className="px-1 pb-2">
                <Select aria-label="Filtre statut" className="h-8" {...filtre('statut')}>
                  <option value="">Statut…</option>
                  {Object.entries(classeur.data?.statuts ?? {}).map(([k, v]) => (
                    <option key={k} value={k}>{v}</option>
                  ))}
                </Select>
              </th>
              <th className="px-1 pb-2">
                <Select aria-label="Filtre type" className="h-8" {...filtre('type_document_id')}>
                  <option value="">Type…</option>
                  {types.map((t) => (
                    <option key={t.id} value={t.id}>{t.libelle}</option>
                  ))}
                </Select>
              </th>
              <th className="px-1 pb-2"><Input aria-label="Filtre expéditeur" placeholder="Envoyé par" className="h-8" {...filtre('envoye_par')} /></th>
              <th className="px-1 pb-2"><Input aria-label="Filtre description" placeholder="Description" className="h-8" {...filtre('description')} /></th>
              <th className="px-1 pb-2">
                <Select aria-label="Filtre OCR" className="h-8" {...filtre('statut_ocr')}>
                  <option value="">Tous</option>
                  {Object.entries(STATUTS_OCR).map(([k, v]) => (
                    <option key={k} value={k}>{v.libelle}</option>
                  ))}
                </Select>
              </th>
              <th className="px-1 pb-2">
                <Select aria-label="Filtre écriture" className="h-8" {...filtre('statut_ecriture')}>
                  <option value="">Tous</option>
                  {Object.entries(STATUTS_ECRITURE).map(([k, v]) => (
                    <option key={k} value={k}>{v.libelle}</option>
                  ))}
                </Select>
              </th>
              <th />
            </tr>
          </thead>
          <tbody className={cn(liste.isFetching && 'opacity-60')}>
            {(liste.data?.data ?? []).map((d) => (
              <tr key={d.id} className="border-t border-line align-top">
                <td className="whitespace-nowrap px-2 py-1.5 font-mono text-xs">{d.numero}</td>
                <td className="max-w-48 truncate px-2 py-1.5" title={d.nom_fichier}>{d.nom_fichier}</td>
                <td className="whitespace-nowrap px-2 py-1.5">{d.date_piece ? d.date_piece.split('-').reverse().join('/') : '—'}</td>
                <td className="whitespace-nowrap px-2 py-1.5 text-ink-muted">{d.envoye_le ? new Date(d.envoye_le).toLocaleDateString('fr-FR') : '—'}</td>
                <td className="px-2 py-1.5">
                  <Badge ton={TON_STATUT[d.statut] ?? 'neutre'} title={d.motif_rejet ?? undefined}>{d.statut_libelle}</Badge>
                </td>
                <td className="px-2 py-1.5">{d.type?.libelle ?? '—'}</td>
                <td className="px-2 py-1.5 text-ink-muted">{d.envoye_par ?? '—'}</td>
                <td className="max-w-40 truncate px-2 py-1.5 text-ink-muted" title={d.description ?? undefined}>{d.description ?? ''}</td>
                <td className="px-2 py-1.5">
                  <Badge ton={STATUTS_OCR[d.statut_ocr]?.ton ?? 'neutre'} title={d.message_ocr ?? undefined}>{STATUTS_OCR[d.statut_ocr]?.libelle}</Badge>
                </td>
                <td className="px-2 py-1.5">
                  <Badge ton={STATUTS_ECRITURE[d.statut_ecriture]?.ton ?? 'neutre'}>{STATUTS_ECRITURE[d.statut_ecriture]?.libelle}</Badge>
                </td>
                <td className="whitespace-nowrap px-2 py-1 text-right">
                  <button title="Aperçu" onClick={() => setApercu(d)} className="rounded p-1 text-ink-muted hover:bg-surface-muted hover:text-ink">
                    <Eye className="size-4" />
                  </button>
                  {ecrireDossier && d.statut !== 'rejete' && (
                    <button title="Traiter en saisie" onClick={() => navigate(`/comptabilite/saisie?document=${d.id}`)} className="rounded p-1 text-accent hover:bg-surface-muted">
                      <PenLine className="size-4" />
                    </button>
                  )}
                  {ecrireDossier && (
                    <button title="Relancer la lecture OCR" onClick={() => analyser.mutate(d.id)} className="rounded p-1 text-ink-muted hover:bg-surface-muted hover:text-ink">
                      <FileCog className="size-4" />
                    </button>
                  )}
                  {ecrireDossier && d.ecritures.length === 0 && d.statut !== 'rejete' && (
                    <button title="Rejeter" onClick={() => setRejet(d)} className="rounded p-1 text-ink-muted hover:bg-surface-muted hover:text-danger">
                      <Ban className="size-4" />
                    </button>
                  )}
                  {ecrireDossier && d.ecritures.length === 0 && (
                    <button title="Supprimer" onClick={() => setSuppression(d)} className="rounded p-1 text-ink-muted hover:bg-surface-muted hover:text-danger">
                      <Trash2 className="size-4" />
                    </button>
                  )}
                </td>
              </tr>
            ))}
            {liste.data && liste.data.data.length === 0 && (
              <tr>
                <td colSpan={11} className="px-3 py-10 text-center text-ink-muted">Aucun document pour ces critères.</td>
              </tr>
            )}
          </tbody>
        </table>
        {liste.data && liste.data.meta.pages > 1 && (
          <div className="flex items-center justify-end gap-2 border-t border-line px-3 py-2 text-sm">
            <span className="text-ink-muted">
              {liste.data.meta.total} documents — page {page} / {liste.data.meta.pages}
            </span>
            <Button size="sm" variant="outline" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>Précédent</Button>
            <Button size="sm" variant="outline" disabled={page >= liste.data.meta.pages} onClick={() => setPage((p) => p + 1)}>Suivant</Button>
          </div>
        )}
      </Card>

      {apercu && (
        <Dialog open onOpenChange={(v) => !v && setApercu(null)}>
          <DialogContent titre={`Document ${apercu.numero}`} taille="xl">
            <VisionneuseDocument document={apercu} />
          </DialogContent>
        </Dialog>
      )}
      {rejet && <DialogueRejet document={rejet} onFermer={() => setRejet(null)} onFait={rafraichir} />}
      <Confirm
        ouvert={suppression !== null}
        titre="Supprimer le document"
        message={`Le document ${suppression?.numero ?? ''} (${suppression?.nom_fichier ?? ''}) et son fichier seront supprimés définitivement.`}
        enCours={supprimer.isPending}
        onConfirmer={() => suppression && supprimer.mutate(suppression.id)}
        onFermer={() => setSuppression(null)}
      />
    </div>
  )
}

/** Archive ZIP du mois (le paramètre de format est ignoré par l'API). */
function telechargerArchive(annee: number, mois: number) {
  void telechargerEtat('/documents/archive', { annee, mois }, 'pdf')
}

function DialogueRejet({ document, onFermer, onFait }: { document: DocumentResume; onFermer: () => void; onFait: () => void }) {
  const [motif, setMotif] = useState('')
  const rejeter = useMutation({
    mutationFn: () => http.put(`/documents/${document.id}`, { statut: 'rejete', motif_rejet: motif }),
    onSuccess: () => {
      toast.success('Document rejeté.')
      onFait()
      onFermer()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  return (
    <Dialog open onOpenChange={(v) => !v && onFermer()}>
      <DialogContent
        titre={`Rejeter le document ${document.numero}`}
        description="Le motif est communiqué à l’expéditeur (pièce illisible, incomplète, hors dossier…)."
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>Annuler</Button>
            <Button onClick={() => rejeter.mutate()} disabled={rejeter.isPending || motif.trim() === ''}>Rejeter</Button>
          </>
        }
      >
        <Label htmlFor="rejet-motif">Motif *</Label>
        <Input id="rejet-motif" value={motif} onChange={(e) => setMotif(e.target.value)} autoFocus />
      </DialogContent>
    </Dialog>
  )
}
