import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Ban, Copy, Download, KeyRound, Loader2, PlayCircle, RefreshCw, ScanSearch, Trash2, Upload } from 'lucide-react'
import { useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { toast } from 'sonner'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label } from '@/components/ui/input'
import { Badge } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { telechargerEtat } from '@/lib/export'
import { http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'
import { STATUTS_PIECE, type Piece } from './api'

type Reponse = { data: Piece[]; meta: { total: number; page: number; pages: number; totaux: Record<string, { nombre: number; ttc: string }> } }
type Cle = { id: number; nom: string; prefixe: string; derniere_utilisation_le: string | null; revoquee_le: string | null; created_at: string }
type Rapport = { creees: number; doublons: { ligne: number; numero: string }[]; erreurs: { ligne: number; numero: string | null; message: string }[] }

const ONGLETS = [
  ['facture_client', 'États factures clients'],
  ['facture_fournisseur', 'États factures fournisseurs'],
  ['paiement_client', 'Paiements clients'],
  ['paiement_fournisseur', 'Paiements fournisseurs'],
] as const

/**
 * Génération écriture → Vérification intégration : pièces reçues d'une source externe (fichier ou API),
 * totaux par statut, détection des anomalies, génération des écritures, clés de l'API.
 */
export function VerificationIntegrationPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const { ecrireDossier, gererCabinet } = useDroits()
  const qc = useQueryClient()
  const fichier = useRef<HTMLInputElement>(null)
  const [categorie, setCategorie] = useState<string>('facture_client')
  const [filtres, setFiltres] = useState({ statut: '', du: '', au: '', search: '' })
  const [page, setPage] = useState(1)
  const [selection, setSelection] = useState<number[]>([])
  const [rapport, setRapport] = useState<Rapport | null>(null)
  const [cles, setCles] = useState(false)

  const cle = ['integration', 'pieces', entreprise.id]
  const liste = useQuery({
    queryKey: [...cle, categorie, filtres, page],
    queryFn: async () => (await http.get<Reponse>('/integration/pieces', { params: { categorie, ...Object.fromEntries(Object.entries(filtres).filter(([, v]) => v)), page } })).data,
    placeholderData: keepPreviousData,
  })
  const rafraichir = () => qc.invalidateQueries({ queryKey: cle })

  const importer = useMutation({
    mutationFn: async (f: File) => {
      const corps = new FormData()
      corps.append('fichier', f)
      return (await http.post<{ data: Rapport }>('/integration/pieces/importer', corps)).data.data
    },
    onSuccess: async (r) => {
      setRapport(r)
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const detecter = useMutation({
    mutationFn: async () => (await http.post<{ data: { analysees: number; anomalies: number } }>('/integration/pieces/detecter')).data.data,
    onSuccess: async (r) => {
      toast[r.anomalies ? 'warning' : 'success'](`${r.analysees} pièce(s) analysée(s), ${r.anomalies} anomalie(s).`)
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const generer = useMutation({
    mutationFn: async (ids: number[] | null) =>
      (await http.post<{ data: { integrees: number; erreurs: { numero: string; message: string }[] } }>('/integration/pieces/generer', ids ? { ids } : { categorie })).data.data,
    onSuccess: async (r) => {
      setSelection([])
      if (r.integrees) toast.success(`${r.integrees} écriture(s) générée(s) au brouillard.`)
      if (r.erreurs.length) toast.error(`${r.erreurs.length} pièce(s) en erreur : ${r.erreurs[0]!.numero} — ${r.erreurs[0]!.message}`)
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const ignorer = useMutation({
    mutationFn: (ignorer: boolean) => http.post('/integration/pieces/ignorer', { ids: selection, ignorer }),
    onSuccess: async () => {
      setSelection([])
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const lignes = liste.data?.data ?? []
  const tout = lignes.length > 0 && lignes.every((l) => selection.includes(l.id))
  const totaux = liste.data?.meta.totaux ?? {}
  const filtre = (nom: keyof typeof filtres) => ({
    value: filtres[nom],
    onChange: (e: { target: { value: string } }) => {
      setPage(1)
      setFiltres((f) => ({ ...f, [nom]: e.target.value }))
    },
  })

  return (
    <div className="mx-auto max-w-7xl space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <div className="mr-auto">
          <h1 className="text-2xl font-semibold">Vérification intégration</h1>
          <p className="text-sm text-ink-muted">Factures et paiements reçus d’une source externe (fichier ou API), à vérifier puis intégrer en comptabilité.</p>
        </div>
        <Button variant="ghost" onClick={() => void rafraichir()}>
          <RefreshCw /> Actualiser
        </Button>
        <Button variant="outline" onClick={() => telechargerEtat('/integration/pieces/gabarit', {}, 'xlsx')}>
          <Download /> Gabarit
        </Button>
        {ecrireDossier && (
          <>
            <Button variant="outline" onClick={() => fichier.current?.click()} disabled={importer.isPending}>
              {importer.isPending ? <Loader2 className="animate-spin" /> : <Upload />} Importer un fichier
            </Button>
            <input
              ref={fichier}
              type="file"
              accept=".csv,.xlsx"
              className="hidden"
              aria-label="Fichier de pièces"
              onChange={(e) => {
                const f = e.target.files?.[0]
                if (f) importer.mutate(f)
                e.target.value = ''
              }}
            />
            <Button variant="outline" onClick={() => detecter.mutate()} disabled={detecter.isPending}>
              <ScanSearch /> Détection
            </Button>
          </>
        )}
        {gererCabinet && (
          <Button variant="outline" onClick={() => setCles(true)}>
            <KeyRound /> API
          </Button>
        )}
      </div>

      <div className="flex flex-wrap gap-1 border-b border-line">
        {ONGLETS.map(([k, l]) => (
          <button
            key={k}
            onClick={() => {
              setCategorie(k)
              setPage(1)
              setSelection([])
            }}
            className={cn('-mb-px border-b-2 px-3 py-2 text-sm', k === categorie ? 'border-accent font-medium text-accent' : 'border-transparent text-ink-muted hover:text-ink')}
          >
            {l}
          </button>
        ))}
      </div>

      <div className="grid gap-3 sm:grid-cols-4">
        {Object.entries(STATUTS_PIECE).map(([k, s]) => (
          <button
            key={k}
            onClick={() => setFiltres((f) => ({ ...f, statut: f.statut === k ? '' : k }))}
            className={cn('rounded-xl border bg-surface p-3 text-left', filtres.statut === k ? 'border-accent' : 'border-line')}
          >
            <span className="text-xs text-ink-muted">{s.libelle}</span>
            <span className="block text-xl font-semibold">{totaux[k]?.nombre ?? 0}</span>
            <span className="text-xs text-ink-muted">
              <Montant valeur={totaux[k]?.ttc ?? '0'} /> TTC
            </span>
          </button>
        ))}
      </div>

      <Card className="flex flex-wrap items-end gap-2 p-3">
        <Input placeholder="N° ou tiers…" className="w-56" {...filtre('search')} />
        <div className="space-y-1">
          <Label htmlFor="vi-du">Du</Label>
          <Input id="vi-du" type="date" {...filtre('du')} />
        </div>
        <div className="space-y-1">
          <Label htmlFor="vi-au">Au</Label>
          <Input id="vi-au" type="date" {...filtre('au')} />
        </div>
        {ecrireDossier && (
          <div className="ml-auto flex flex-wrap gap-2">
            {selection.length > 0 ? (
              <>
                <Button onClick={() => generer.mutate(selection)} disabled={generer.isPending}>
                  <PlayCircle /> Générer ({selection.length})
                </Button>
                <Button variant="outline" onClick={() => ignorer.mutate(true)}>
                  <Ban /> Ignorer
                </Button>
                <Button variant="ghost" onClick={() => ignorer.mutate(false)}>
                  Rétablir
                </Button>
              </>
            ) : (
              <Button onClick={() => generer.mutate(null)} disabled={generer.isPending || !(totaux.a_integrer?.nombre || totaux.erreur?.nombre)}>
                {generer.isPending ? <Loader2 className="animate-spin" /> : <PlayCircle />} Générer toutes les pièces à intégrer
              </Button>
            )}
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
              <th className="px-3 py-2">Tiers</th>
              <th className="px-3 py-2">Numéro</th>
              <th className="px-3 py-2">Type</th>
              <th className="px-3 py-2">Date</th>
              <th className="px-3 py-2 text-right">Total TTC</th>
              <th className="px-3 py-2 text-right">Paiement</th>
              <th className="px-3 py-2 text-right">Solde</th>
              <th className="px-3 py-2">Devise</th>
              <th className="px-3 py-2">Statut</th>
              <th className="px-3 py-2">Détection</th>
            </tr>
          </thead>
          <tbody className={cn(liste.isFetching && 'opacity-60')}>
            {lignes.map((p) => (
              <tr key={p.id} className="border-t border-line align-top">
                <td className="px-3 py-1.5">
                  <input
                    type="checkbox"
                    aria-label={`Sélectionner ${p.numero}`}
                    checked={selection.includes(p.id)}
                    onChange={() => setSelection((s) => (s.includes(p.id) ? s.filter((x) => x !== p.id) : [...s, p.id]))}
                  />
                </td>
                <td className="px-3 py-1.5">
                  {p.tiers ?? '—'}
                  {!p.tiers_rapproche && <span className="ml-1 text-xs text-amber-600 dark:text-amber-400">(à créer)</span>}
                </td>
                <td className="px-3 py-1.5 font-mono text-xs">
                  {p.ecriture ? (
                    <Link to={`/comptabilite/saisie?ecriture=${p.ecriture.id}`} className="text-accent hover:underline">
                      {p.numero}
                    </Link>
                  ) : (
                    p.numero
                  )}
                </td>
                <td className="px-3 py-1.5 text-xs text-ink-muted">{p.type_modele_code ?? 'Par défaut'}</td>
                <td className="whitespace-nowrap px-3 py-1.5">{p.date.split('-').reverse().join('/')}</td>
                <td className="px-3 py-1.5 text-right">
                  <Montant valeur={p.total_ttc} />
                </td>
                <td className="px-3 py-1.5 text-right">
                  <Montant valeur={p.total_paiement} masquerZero />
                </td>
                <td className="px-3 py-1.5 text-right">
                  <Montant valeur={p.solde} masquerZero />
                </td>
                <td className="px-3 py-1.5 text-xs">{p.devise}</td>
                <td className="px-3 py-1.5">
                  <Badge ton={STATUTS_PIECE[p.statut]?.ton ?? 'neutre'} title={p.message ?? undefined}>
                    {STATUTS_PIECE[p.statut]?.libelle}
                  </Badge>
                  {p.message && <span className="mt-0.5 block max-w-64 text-xs text-danger">{p.message}</span>}
                </td>
                <td className="max-w-64 px-3 py-1.5 text-xs text-amber-700 dark:text-amber-400">{p.detection ?? ''}</td>
              </tr>
            ))}
            {liste.data && lignes.length === 0 && (
              <tr>
                <td colSpan={11} className="px-3 py-10 text-center text-ink-muted">
                  Aucune pièce. Importez un fichier (gabarit fourni) ou connectez votre logiciel de facturation par l’API.
                </td>
              </tr>
            )}
          </tbody>
        </table>
        {liste.data && liste.data.meta.pages > 1 && (
          <div className="flex items-center justify-end gap-2 border-t border-line px-3 py-2 text-sm">
            <Button size="sm" variant="outline" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
              Précédent
            </Button>
            <span className="text-ink-muted">
              {page} / {liste.data.meta.pages}
            </span>
            <Button size="sm" variant="outline" disabled={page >= liste.data.meta.pages} onClick={() => setPage((p) => p + 1)}>
              Suivant
            </Button>
          </div>
        )}
      </Card>

      {rapport && (
        <Dialog open onOpenChange={(v) => !v && setRapport(null)}>
          <DialogContent titre="Import des pièces" taille="lg" pied={<Button onClick={() => setRapport(null)}>Fermer</Button>}>
            <p className="text-sm">
              <strong>{rapport.creees}</strong> pièce(s) importée(s), <strong>{rapport.doublons.length}</strong> doublon(s) ignoré(s), <strong>{rapport.erreurs.length}</strong> ligne(s) en erreur.
            </p>
            {rapport.erreurs.length > 0 && (
              <ul className="mt-2 max-h-64 space-y-1 overflow-y-auto text-sm text-danger">
                {rapport.erreurs.map((e) => (
                  <li key={e.ligne}>
                    Ligne {e.ligne}
                    {e.numero ? ` (${e.numero})` : ''} : {e.message}
                  </li>
                ))}
              </ul>
            )}
          </DialogContent>
        </Dialog>
      )}
      {cles && <DialogueCles onFermer={() => setCles(false)} />}
    </div>
  )
}

/** Clés de l'API d'intégration du dossier : création (jeton montré une seule fois) et révocation. */
function DialogueCles({ onFermer }: { onFermer: () => void }) {
  const entreprise = useContextStore((s) => s.entreprise)!
  const qc = useQueryClient()
  const [nom, setNom] = useState('')
  const [jeton, setJeton] = useState<string | null>(null)
  const [revocation, setRevocation] = useState<Cle | null>(null)
  const cle = ['integration', 'cles', entreprise.id]
  const cles = useQuery({ queryKey: cle, queryFn: async () => (await http.get<{ data: Cle[] }>('/integration/cles')).data.data })
  const creer = useMutation({
    mutationFn: async () => (await http.post<{ data: Cle & { jeton: string } }>('/integration/cles', { nom })).data.data,
    onSuccess: async (r) => {
      setJeton(r.jeton)
      setNom('')
      await qc.invalidateQueries({ queryKey: cle })
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const revoquer = useMutation({
    mutationFn: (id: number) => http.delete(`/integration/cles/${id}`),
    onSuccess: async () => {
      setRevocation(null)
      await qc.invalidateQueries({ queryKey: cle })
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const url = `${window.location.origin}/api/v1/integration/api/pieces`

  return (
    <Dialog open onOpenChange={(v) => !v && onFermer()}>
      <DialogContent titre={`API d’intégration — ${entreprise.raison_sociale}`} taille="xl" pied={<Button onClick={onFermer}>Fermer</Button>}>
        <div className="space-y-4 text-sm">
          <p className="text-ink-muted">
            Un logiciel de facturation peut envoyer ses factures et paiements par <code className="rounded bg-surface-muted px-1">POST {url}</code>, avec l’en-tête{' '}
            <code className="rounded bg-surface-muted px-1">Authorization: Bearer &lt;clé&gt;</code> et un corps <code className="rounded bg-surface-muted px-1">{'{ "pieces": [ … ] }'}</code> au format du gabarit
            (500 pièces au plus par envoi, 60 envois par minute).
          </p>
          {jeton && (
            <div className="rounded-lg border border-accent bg-accent-soft/40 p-3">
              <p className="font-medium">Nouvelle clé : copiez-la maintenant, elle ne sera plus affichée.</p>
              <div className="mt-2 flex gap-2">
                <code className="flex-1 break-all rounded bg-surface px-2 py-1 text-xs">{jeton}</code>
                <Button
                  size="sm"
                  variant="outline"
                  onClick={() => {
                    void navigator.clipboard?.writeText(jeton)
                    toast.success('Clé copiée.')
                  }}
                >
                  <Copy /> Copier
                </Button>
              </div>
            </div>
          )}
          <div className="flex gap-2">
            <Input placeholder="Nom de la clé (ex. logiciel de facturation)" value={nom} onChange={(e) => setNom(e.target.value)} />
            <Button onClick={() => creer.mutate()} disabled={creer.isPending || nom.trim() === ''}>
              <KeyRound /> Créer une clé
            </Button>
          </div>
          <table className="w-full">
            <thead className="text-left text-xs uppercase tracking-wide text-ink-muted">
              <tr>
                <th className="py-1">Nom</th>
                <th className="py-1">Préfixe</th>
                <th className="py-1">Dernière utilisation</th>
                <th className="py-1">État</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {(cles.data ?? []).map((c) => (
                <tr key={c.id} className="border-t border-line">
                  <td className="py-1.5">{c.nom}</td>
                  <td className="py-1.5 font-mono text-xs">{c.prefixe}…</td>
                  <td className="py-1.5 text-ink-muted">{c.derniere_utilisation_le ? new Date(c.derniere_utilisation_le).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }) : 'Jamais'}</td>
                  <td className="py-1.5">{c.revoquee_le ? <Badge>Révoquée</Badge> : <Badge ton="succes">Active</Badge>}</td>
                  <td className="py-1.5 text-right">
                    {!c.revoquee_le && (
                      <button title="Révoquer" onClick={() => setRevocation(c)} className="rounded p-1 text-ink-muted hover:text-danger">
                        <Trash2 className="size-4" />
                      </button>
                    )}
                  </td>
                </tr>
              ))}
              {cles.data?.length === 0 && (
                <tr>
                  <td colSpan={5} className="py-3 text-center text-ink-muted">
                    Aucune clé.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
        <Confirm
          ouvert={revocation !== null}
          titre="Révoquer la clé"
          message={`La clé « ${revocation?.nom ?? ''} » ne permettra plus d’envoyer de pièces. Cette action est définitive.`}
          libelleAction="Révoquer"
          enCours={revoquer.isPending}
          onConfirmer={() => revocation && revoquer.mutate(revocation.id)}
          onFermer={() => setRevocation(null)}
        />
      </DialogContent>
    </Dialog>
  )
}
