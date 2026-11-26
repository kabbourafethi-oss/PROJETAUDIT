import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Ban, FileUp, Link2, Loader2, RotateCcw, Trash2, Wand2, Zap } from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { useListe, type Ligne } from '@/lib/crud'
import { useDroits } from '@/lib/droits'
import { http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'
import { fr, useComptes, useTiers } from '../comptabilite/api'
import { useComptesBancaires, type LigneReleve } from './api'

type Releve = { id: number; fichier_nom: string; date_debut: string | null; date_fin: string | null; solde_final: string | null; nb_lignes: number; nb_doublons: number; a_traiter: number; rapprochees: number }

const STATUTS: Record<LigneReleve['statut'], { libelle: string; ton: 'alerte' | 'succes' | 'neutre' }> = {
  a_traiter: { libelle: 'À traiter', ton: 'alerte' },
  rapprochee: { libelle: 'Rapprochée', ton: 'succes' },
  ignoree: { libelle: 'Ignorée', ton: 'neutre' },
}

/**
 * Relevés bancaires : import (format de la banque, doublons écartés), affectation des lignes
 * (règles ou saisie), génération des écritures de banque — rapprochées automatiquement.
 */
export function RelevesPage() {
  const entreprise = useContextStore((s) => s.entreprise?.id)
  const { ecrireDossier } = useDroits()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const comptesBancaires = useComptesBancaires()
  const [compteId, setCompteId] = useState<string>('')
  const [releveId, setReleveId] = useState<string>('')
  const [statut, setStatut] = useState<string>('a_traiter')
  const [selection, setSelection] = useState<Set<number>>(new Set())
  const [aSupprimer, setASupprimer] = useState<Releve | null>(null)

  const compteBancaireId = compteId || (comptesBancaires.data?.[0] ? String(comptesBancaires.data[0].id) : '')
  const compteBancaire = comptesBancaires.data?.find((c) => String(c.id) === compteBancaireId)

  const releves = useQuery({
    queryKey: ['banque', 'releves', entreprise, compteBancaireId],
    queryFn: async () => (await http.get<{ data: Releve[] }>('/releves', { params: { compte_bancaire_id: compteBancaireId } })).data.data,
    enabled: !!compteBancaireId,
  })
  const lignes = useQuery({
    queryKey: ['banque', 'lignes', entreprise, compteBancaireId, releveId, statut],
    queryFn: async () => (await http.get<{ data: LigneReleve[] }>('/releves-lignes', { params: { compte_bancaire_id: compteBancaireId, releve_id: releveId || undefined, statut: statut || undefined } })).data.data,
    enabled: !!compteBancaireId,
  })

  const rafraichir = async () => {
    setSelection(new Set())
    await qc.invalidateQueries({ queryKey: ['banque'] })
  }

  const appliquerRegles = useMutation({
    mutationFn: async () => (await http.post<{ data: { affectees: number } }>('/releves/appliquer-regles', { compte_bancaire_id: compteBancaireId })).data.data,
    onSuccess: async (r) => {
      toast.success(`${r.affectees} ligne(s) affectée(s) par les règles.`)
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const generer = useMutation({
    mutationFn: async (ids: number[]) =>
      (await http.post<{ data: { creees: number; erreurs: string[] } }>('/releves/generer-ecritures', { compte_bancaire_id: compteBancaireId, ids })).data.data,
    onSuccess: async (r) => {
      if (r.creees) toast.success(`${r.creees} écriture(s) générée(s) au brouillard et rapprochée(s).`)
      r.erreurs.slice(0, 3).forEach((m) => toast.error(m))
      await rafraichir()
      await qc.invalidateQueries({ queryKey: ['ressource', '/ecritures'] })
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const supprimer = useMutation({
    mutationFn: (id: number) => http.delete(`/releves/${id}`),
    onSuccess: async () => {
      toast.success('Relevé supprimé.')
      setReleveId('')
      setASupprimer(null)
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const visibles = lignes.data ?? []
  const selectionnables = visibles.filter((l) => l.statut === 'a_traiter' && !l.ecriture_id)
  const choisies = selectionnables.filter((l) => selection.has(l.id))

  return (
    <div className="mx-auto max-w-[1500px] space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Relevés bancaires</h1>
          <p className="text-sm text-ink-muted">Importez un relevé, vérifiez les affectations proposées, puis générez les écritures de banque.</p>
        </div>
        <Button variant="outline" className="ml-auto" onClick={() => navigate('/comptabilite/rapprochement')}>
          <Link2 /> Rapprochement
        </Button>
      </div>

      {comptesBancaires.data?.length === 0 ? (
        <Card className="p-10 text-center text-ink-muted">
          Aucun compte bancaire pour ce dossier.{' '}
          <button type="button" onClick={() => navigate('/releves/comptes')} className="text-accent hover:underline">
            Créer un compte bancaire
          </button>
        </Card>
      ) : (
        <div className="grid gap-4 lg:grid-cols-[340px_1fr]">
          <div className="space-y-4">
            <Card className="space-y-3 p-4">
              <div className="space-y-1">
                <Label htmlFor="cb">Compte bancaire</Label>
                <Select id="cb" value={compteBancaireId} onChange={(e) => { setCompteId(e.target.value); setReleveId(''); setSelection(new Set()) }}>
                  {comptesBancaires.data?.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.libelle} ({c.banque})
                    </option>
                  ))}
                </Select>
              </div>
              {ecrireDossier && compteBancaire && <ImportReleve compteBancaireId={compteBancaire.id} formatParDefaut={compteBancaire.format_releve_id} onImporte={rafraichir} />}
            </Card>

            <Card className="overflow-hidden">
              <p className="border-b border-line px-4 py-2.5 text-sm font-semibold">Relevés importés</p>
              <ul className="max-h-80 overflow-y-auto text-sm">
                <li>
                  <button type="button" onClick={() => setReleveId('')} className={cn('w-full px-4 py-2 text-left hover:bg-surface-muted', !releveId && 'bg-accent-soft')}>
                    Toutes les lignes
                  </button>
                </li>
                {releves.data?.map((r) => (
                  <li key={r.id} className={cn('flex items-center border-t border-line hover:bg-surface-muted', String(r.id) === releveId && 'bg-accent-soft')}>
                    <button type="button" onClick={() => setReleveId(String(r.id))} className="min-w-0 flex-1 px-4 py-2 text-left">
                      <span className="block truncate font-medium">{r.fichier_nom}</span>
                      <span className="block text-xs text-ink-muted">
                        {fr(r.date_debut)} → {fr(r.date_fin)} · {r.nb_lignes} ligne(s){r.nb_doublons ? ` · ${r.nb_doublons} doublon(s) écarté(s)` : ''}
                      </span>
                      <span className="mt-1 flex gap-1">
                        {r.a_traiter > 0 && <Badge ton="alerte">{r.a_traiter} à traiter</Badge>}
                        {r.rapprochees > 0 && <Badge ton="succes">{r.rapprochees} rapprochées</Badge>}
                      </span>
                    </button>
                    {ecrireDossier && (
                      <button type="button" onClick={() => setASupprimer(r)} className="p-2 text-ink-muted hover:text-danger" aria-label={`Supprimer le relevé ${r.fichier_nom}`}>
                        <Trash2 className="size-4" />
                      </button>
                    )}
                  </li>
                ))}
              </ul>
            </Card>
          </div>

          <Card className="flex max-h-[80vh] flex-col overflow-hidden">
            <div className="flex flex-wrap items-center gap-2 border-b border-line p-3">
              <div className="w-40">
                <Select aria-label="Statut" value={statut} onChange={(e) => { setStatut(e.target.value); setSelection(new Set()) }} className="h-9">
                  <option value="a_traiter">À traiter</option>
                  <option value="rapprochee">Rapprochées</option>
                  <option value="ignoree">Ignorées</option>
                  <option value="">Toutes</option>
                </Select>
              </div>
              {ecrireDossier && (
                <div className="ml-auto flex flex-wrap gap-2">
                  <Button variant="outline" size="sm" onClick={() => appliquerRegles.mutate()} disabled={appliquerRegles.isPending}>
                    <Wand2 /> Appliquer les règles
                  </Button>
                  <Button size="sm" onClick={() => generer.mutate(choisies.filter((l) => l.compte_id).map((l) => l.id))} disabled={generer.isPending || !choisies.some((l) => l.compte_id)}>
                    {generer.isPending ? <Loader2 className="animate-spin" /> : <Zap />}
                    Générer les écritures ({choisies.filter((l) => l.compte_id).length})
                  </Button>
                </div>
              )}
            </div>

            <div className="flex-1 overflow-auto">
              <table className="w-full text-sm">
                <thead className="sticky top-0 z-10 bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
                  <tr>
                    <th className="w-10 px-3 py-2">
                      {ecrireDossier && selectionnables.length > 0 && (
                        <input
                          type="checkbox"
                          aria-label="Tout sélectionner"
                          checked={choisies.length === selectionnables.length}
                          onChange={(e) => setSelection(e.target.checked ? new Set(selectionnables.map((l) => l.id)) : new Set())}
                          className="accent-[var(--accent)]"
                        />
                      )}
                    </th>
                    <th className="px-3 py-2">Date</th>
                    <th className="px-3 py-2">Libellé du relevé</th>
                    <th className="px-3 py-2 text-right">Sortie</th>
                    <th className="px-3 py-2 text-right">Entrée</th>
                    <th className="px-3 py-2">Affectation</th>
                    <th className="px-3 py-2">Statut</th>
                    <th className="w-10" />
                  </tr>
                </thead>
                <tbody>
                  {lignes.isPending && (
                    <tr>
                      <td colSpan={8} className="py-6 text-center">
                        <Loader2 className="mx-auto animate-spin text-ink-muted" />
                      </td>
                    </tr>
                  )}
                  {visibles.map((l) => (
                    <LigneReleveRow
                      key={l.id}
                      ligne={l}
                      selectionnee={selection.has(l.id)}
                      selectionnable={ecrireDossier && l.statut === 'a_traiter' && !l.ecriture_id}
                      editable={ecrireDossier}
                      onSelection={() =>
                        setSelection((s) => {
                          const n = new Set(s)
                          if (n.has(l.id)) n.delete(l.id)
                          else n.add(l.id)
                          return n
                        })
                      }
                      onMaj={rafraichir}
                      onOuvrirEcriture={(id) => navigate(`/comptabilite/saisie?ecriture=${id}`)}
                    />
                  ))}
                  {!lignes.isPending && visibles.length === 0 && (
                    <tr>
                      <td colSpan={8} className="px-3 py-10 text-center text-ink-muted">
                        {statut === 'a_traiter' ? 'Aucune ligne à traiter.' : 'Aucune ligne.'}
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </Card>
        </div>
      )}

      <Confirm
        ouvert={aSupprimer !== null}
        titre="Supprimer le relevé"
        message={`Supprimer le relevé ${aSupprimer?.fichier_nom ?? ''} et ses lignes non rapprochées ? Les écritures déjà générées sont conservées.`}
        enCours={supprimer.isPending}
        onConfirmer={() => aSupprimer && supprimer.mutate(aSupprimer.id)}
        onFermer={() => setASupprimer(null)}
      />
    </div>
  )
}

function ImportReleve({ compteBancaireId, formatParDefaut, onImporte }: { compteBancaireId: number; formatParDefaut: number | null; onImporte: () => Promise<void> }) {
  const formats = useListe<Ligne & { code: string; libelle: string }>('/formats-releves', { per_page: 100 })
  const [format, setFormat] = useState(formatParDefaut ? String(formatParDefaut) : '')
  const [fichier, setFichier] = useState<File | null>(null)

  const importer = useMutation({
    mutationFn: async () => {
      const data = new FormData()
      data.append('compte_bancaire_id', String(compteBancaireId))
      if (format) data.append('format_releve_id', format)
      data.append('fichier', fichier!)
      return (await http.post<{ data: { nb_lignes: number; nb_doublons: number } }>('/releves', data)).data.data
    },
    onSuccess: async (r) => {
      toast.success(`${r.nb_lignes} ligne(s) importée(s)${r.nb_doublons ? `, ${r.nb_doublons} doublon(s) écarté(s)` : ''}.`)
      setFichier(null)
      await onImporte()
    },
    onError: (e) => toast.error(messageErreur(e), { duration: 10000 }),
  })

  return (
    <div className="space-y-3 border-t border-line pt-3">
      <div className="space-y-1">
        <Label htmlFor="fmt">Format du relevé</Label>
        <Select id="fmt" value={format} onChange={(e) => setFormat(e.target.value)}>
          <option value="">Format du compte bancaire</option>
          {formats.data?.data.map((f) => (
            <option key={f.id} value={f.id}>
              {f.code} — {f.libelle}
            </option>
          ))}
        </Select>
      </div>
      <label className="flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-line p-3 text-sm hover:border-accent/60">
        <FileUp className="size-4 shrink-0 text-accent" />
        <span className="truncate">{fichier ? fichier.name : 'Choisir un fichier CSV ou Excel'}</span>
        <input type="file" accept=".csv,.txt,.xlsx" className="sr-only" onChange={(e) => setFichier(e.target.files?.[0] ?? null)} />
      </label>
      <Button className="w-full" disabled={!fichier || importer.isPending} onClick={() => importer.mutate()}>
        {importer.isPending ? <Loader2 className="animate-spin" /> : <FileUp />}
        Importer le relevé
      </Button>
    </div>
  )
}

/** Ligne de relevé : affectation éditable (compte, tiers, libellé), ignorer / réactiver. */
function LigneReleveRow({ ligne: l, selectionnee, selectionnable, editable, onSelection, onMaj, onOuvrirEcriture }: {
  ligne: LigneReleve
  selectionnee: boolean
  selectionnable: boolean
  editable: boolean
  onSelection: () => void
  onMaj: () => Promise<void>
  onOuvrirEcriture: (id: number) => void
}) {
  const comptes = useComptes()
  const tiers = useTiers()
  const maj = useMutation({
    mutationFn: (donnees: Record<string, unknown>) => http.patch(`/releves-lignes/${l.id}`, donnees),
    onSuccess: onMaj,
    onError: (e) => toast.error(messageErreur(e)),
  })
  const modifiable = editable && l.statut === 'a_traiter' && !l.ecriture_id
  const compte = comptes.data?.find((c) => c.id === l.compte_id)

  return (
    <tr className={cn('border-t border-line align-top', selectionnee && 'bg-accent-soft/60', l.statut === 'ignoree' && 'opacity-60')}>
      <td className="px-3 py-2">
        {selectionnable && <input type="checkbox" checked={selectionnee} onChange={onSelection} aria-label={`Sélectionner ${l.libelle}`} className="accent-[var(--accent)]" />}
      </td>
      <td className="whitespace-nowrap px-3 py-2 tabular">{fr(l.date)}</td>
      <td className="max-w-72 px-3 py-2">
        <span className="block truncate" title={l.libelle}>
          {l.libelle}
        </span>
        {l.regle_id && <span className="text-xs text-accent">proposé par une règle</span>}
      </td>
      <td className="px-3 py-2 text-right"><Montant valeur={l.debit} masquerZero /></td>
      <td className="px-3 py-2 text-right"><Montant valeur={l.credit} masquerZero /></td>
      <td className="min-w-72 px-3 py-2">
        {modifiable ? (
          <div className="flex gap-1">
            <Select aria-label="Compte de contrepartie" value={l.compte_id ?? ''} onChange={(e) => maj.mutate({ compte_id: e.target.value ? Number(e.target.value) : null, tiers_id: null })} className="h-8 text-xs">
              <option value="">— compte —</option>
              {comptes.data?.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.numero} — {c.libelle}
                </option>
              ))}
            </Select>
            {compte?.collectif && (
              <Select aria-label="Tiers" value={l.tiers_id ?? ''} onChange={(e) => maj.mutate({ tiers_id: e.target.value ? Number(e.target.value) : null })} className="h-8 w-36 text-xs">
                <option value="">— tiers —</option>
                {tiers.data?.filter((t) => t.compte_id === compte.id).map((t) => (
                  <option key={t.id} value={t.id}>
                    {t.code}
                  </option>
                ))}
              </Select>
            )}
          </div>
        ) : l.ecriture_id ? (
          <button type="button" onClick={() => onOuvrirEcriture(l.ecriture_id!)} className="text-xs text-accent hover:underline">
            Écriture générée ({l.compte?.numero})
          </button>
        ) : (
          <span className="text-xs text-ink-muted">{l.compte ? `${l.compte.numero} — ${l.compte.libelle}` : '—'}</span>
        )}
      </td>
      <td className="px-3 py-2">
        <Badge ton={STATUTS[l.statut].ton}>{STATUTS[l.statut].libelle}</Badge>
      </td>
      <td className="px-1 py-2">
        {editable && l.statut === 'a_traiter' && !l.ecriture_id && (
          <button type="button" onClick={() => maj.mutate({ statut: 'ignoree' })} title="Ignorer cette ligne" aria-label="Ignorer" className="p-1 text-ink-muted hover:text-danger">
            <Ban className="size-4" />
          </button>
        )}
        {editable && l.statut === 'ignoree' && (
          <button type="button" onClick={() => maj.mutate({ statut: 'a_traiter' })} title="Réactiver" aria-label="Réactiver" className="p-1 text-ink-muted hover:text-accent">
            <RotateCcw className="size-4" />
          </button>
        )}
      </td>
    </tr>
  )
}
