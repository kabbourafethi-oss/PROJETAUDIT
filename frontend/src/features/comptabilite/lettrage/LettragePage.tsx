import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link2, Link2Off, Loader2, Search, Sparkles } from 'lucide-react'
import { useMemo, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { normaliser } from '@/components/layout/menu'
import { useDroits } from '@/lib/droits'
import { http, messageErreur } from '@/lib/http'
import { depuisMillimes, formatMontant, sommeMillimes } from '@/lib/money'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'
import { fr } from '../api'

type CompteLettrable = { id: number; numero: string; libelle: string; collectif: boolean; type: string; lignes_non_lettrees: number; solde_non_lettre: string }
type LigneLettrage = {
  id: number
  ecriture_id: number
  date: string
  journal: string
  numero_piece: number
  reference: string | null
  libelle: string | null
  tiers_id: number | null
  tiers_code: string | null
  tiers_nom: string | null
  debit: string
  credit: string
  lettrage_id: number | null
  lettrage_code: string | null
  lettrage_type: string | null
  statut: string
}

/**
 * Lettrage : comptes lettrables à gauche, lignes du compte à droite.
 * Sélectionner des lignes dont le solde est nul → « Lettrer » (code AA, AB…).
 */
export function LettragePage() {
  const entreprise = useContextStore((s) => s.entreprise?.id)
  const { ecrireDossier } = useDroits()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const [compteId, setCompteId] = useState<number | null>(null)
  const [filtreComptes, setFiltreComptes] = useState('')
  const [etat, setEtat] = useState<'non_lettrees' | 'lettrees' | 'toutes'>('non_lettrees')
  const [tiers, setTiers] = useState('')
  const [selection, setSelection] = useState<Set<number>>(new Set())
  const [auto, setAuto] = useState(false)

  const comptes = useQuery({
    queryKey: ['lettrage', 'comptes', entreprise],
    queryFn: async () => (await http.get<{ data: CompteLettrable[] }>('/lettrage/comptes')).data.data,
  })

  const lignes = useQuery({
    queryKey: ['lettrage', 'lignes', entreprise, compteId, etat],
    queryFn: async () => (await http.get<{ data: { lignes: LigneLettrage[] } }>(`/lettrage/comptes/${compteId}/lignes`, { params: { etat } })).data.data.lignes,
    enabled: compteId !== null,
  })

  const rafraichir = async () => {
    setSelection(new Set())
    await qc.invalidateQueries({ queryKey: ['lettrage'] })
  }

  const lettrer = useMutation({
    mutationFn: async (partiel: boolean) => (await http.post<{ data: { code: string; type: string } }>('/lettrage', { ligne_ids: [...selection], partiel })).data.data,
    onSuccess: async (l) => {
      toast.success(`Lettrage ${l.code} ${l.type === 'partiel' ? '(partiel) ' : ''}créé.`)
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const delettrer = useMutation({
    mutationFn: async (ids: number[]) => Promise.all(ids.map((id) => http.delete(`/lettrage/${id}`))),
    onSuccess: async () => {
      toast.success('Délettrage effectué.')
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const comptesFiltres = useMemo(() => {
    const t = normaliser(filtreComptes.trim())
    return (comptes.data ?? []).filter((c) => !t || c.numero.startsWith(t) || normaliser(c.libelle).includes(t))
  }, [comptes.data, filtreComptes])

  const lignesAffichees = (lignes.data ?? []).filter((l) => !tiers || String(l.tiers_id) === tiers)
  const tiersDuCompte = [...new Map((lignes.data ?? []).filter((l) => l.tiers_id).map((l) => [l.tiers_id, `${l.tiers_code} — ${l.tiers_nom}`])).entries()]
  const lignesChoisies = lignesAffichees.filter((l) => selection.has(l.id))
  const soldeSelection = sommeMillimes(lignesChoisies.map((l) => l.debit)) - sommeMillimes(lignesChoisies.map((l) => l.credit))
  const lettragesChoisis = [...new Set(lignesChoisies.map((l) => l.lettrage_id).filter((x): x is number => x !== null))]
  const choixNonLettres = lignesChoisies.length >= 2 && lignesChoisies.every((l) => l.lettrage_id === null)
  const compte = comptes.data?.find((c) => c.id === compteId)

  const basculer = (id: number) =>
    setSelection((s) => {
      const n = new Set(s)
      if (n.has(id)) n.delete(id)
      else n.add(id)
      return n
    })

  return (
    <div className="mx-auto max-w-[1500px] space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Lettrage</h1>
          <p className="text-sm text-ink-muted">Rapprochez factures et règlements des comptes de tiers. Tous les exercices du dossier sont pris en compte.</p>
        </div>
        {ecrireDossier && (
          <Button variant="outline" className="ml-auto" onClick={() => setAuto(true)}>
            <Sparkles /> Lettrage automatique
          </Button>
        )}
      </div>

      <div className="grid gap-4 lg:grid-cols-[320px_1fr]">
        <Card className="flex max-h-[75vh] flex-col overflow-hidden">
          <div className="relative border-b border-line p-3">
            <Search className="pointer-events-none absolute left-5.5 top-1/2 size-4 -translate-y-1/2 text-ink-muted" />
            <input value={filtreComptes} onChange={(e) => setFiltreComptes(e.target.value)} placeholder="Filtrer les comptes…" aria-label="Filtrer les comptes" className="h-9 w-full rounded-lg border border-line bg-surface pl-8 pr-3 text-sm outline-none focus:border-accent" />
          </div>
          <ul className="flex-1 overflow-y-auto">
            {comptes.isPending && <Loader2 className="mx-auto my-6 animate-spin text-ink-muted" />}
            {comptesFiltres.map((c) => (
              <li key={c.id}>
                <button
                  type="button"
                  onClick={() => {
                    setCompteId(c.id)
                    setTiers('')
                    setSelection(new Set())
                  }}
                  className={cn('flex w-full items-center gap-3 border-b border-line px-3 py-2.5 text-left text-sm hover:bg-surface-muted', compteId === c.id && 'bg-accent-soft')}
                >
                  <span className="font-mono">{c.numero}</span>
                  <span className="min-w-0 flex-1 truncate text-ink-muted">{c.libelle}</span>
                  <span className="text-right">
                    {c.lignes_non_lettrees > 0 ? <Badge ton="alerte">{c.lignes_non_lettrees}</Badge> : <Badge ton="succes">0</Badge>}
                  </span>
                </button>
              </li>
            ))}
          </ul>
        </Card>

        <Card className="flex max-h-[75vh] flex-col overflow-hidden">
          {!compte ? (
            <p className="p-10 text-center text-ink-muted">Choisissez un compte à gauche.</p>
          ) : (
            <>
              <div className="flex flex-wrap items-center gap-2 border-b border-line p-3">
                <span className="font-semibold">
                  <span className="font-mono">{compte.numero}</span> — {compte.libelle}
                </span>
                <span className="text-sm text-ink-muted">
                  Reste à lettrer : <Montant valeur={compte.solde_non_lettre} />
                </span>
                <div className="ml-auto flex gap-2">
                  {compte.collectif && (
                    <div className="w-56">
                      <Select aria-label="Tiers" value={tiers} onChange={(e) => { setTiers(e.target.value); setSelection(new Set()) }} className="h-9">
                        <option value="">Tous les tiers</option>
                        {tiersDuCompte.map(([id, l]) => (
                          <option key={id} value={String(id)}>
                            {l}
                          </option>
                        ))}
                      </Select>
                    </div>
                  )}
                  <div className="w-40">
                    <Select aria-label="État" value={etat} onChange={(e) => { setEtat(e.target.value as typeof etat); setSelection(new Set()) }} className="h-9">
                      <option value="non_lettrees">Non lettrées</option>
                      <option value="lettrees">Lettrées</option>
                      <option value="toutes">Toutes</option>
                    </Select>
                  </div>
                </div>
              </div>

              <div className="flex-1 overflow-y-auto">
                <table className="w-full text-sm">
                  <thead className="sticky top-0 bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
                    <tr>
                      <th className="w-10 px-3 py-2" />
                      <th className="px-3 py-2">Date</th>
                      <th className="px-3 py-2">Pièce</th>
                      {compte.collectif && <th className="px-3 py-2">Tiers</th>}
                      <th className="px-3 py-2">Libellé</th>
                      <th className="px-3 py-2 text-right">Débit</th>
                      <th className="px-3 py-2 text-right">Crédit</th>
                      <th className="px-3 py-2">Lettre</th>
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
                    {lignesAffichees.map((l) => (
                      <tr key={l.id} className={cn('cursor-pointer border-t border-line hover:bg-surface-muted/60', selection.has(l.id) && 'bg-accent-soft/60')} onClick={() => basculer(l.id)}>
                        <td className="px-3 py-1.5">
                          <input type="checkbox" checked={selection.has(l.id)} onChange={() => basculer(l.id)} onClick={(e) => e.stopPropagation()} aria-label={`Sélectionner la ligne du ${fr(l.date)}`} className="accent-[var(--accent)]" />
                        </td>
                        <td className="px-3 py-1.5 tabular">{fr(l.date)}</td>
                        <td className="px-3 py-1.5">
                          <button type="button" onClick={(e) => { e.stopPropagation(); navigate(`/comptabilite/saisie?ecriture=${l.ecriture_id}`) }} className="font-mono text-accent hover:underline">
                            {l.journal} {l.numero_piece}
                          </button>
                          {l.reference && <span className="ml-1 text-xs text-ink-muted">{l.reference}</span>}
                        </td>
                        {compte.collectif && <td className="px-3 py-1.5" title={l.tiers_nom ?? ''}>{l.tiers_code}</td>}
                        <td className="max-w-72 truncate px-3 py-1.5">{l.libelle}</td>
                        <td className="px-3 py-1.5 text-right"><Montant valeur={l.debit} masquerZero /></td>
                        <td className="px-3 py-1.5 text-right"><Montant valeur={l.credit} masquerZero /></td>
                        <td className="px-3 py-1.5">
                          {l.lettrage_code && <Badge ton={l.lettrage_type === 'partiel' ? 'alerte' : 'accent'}>{l.lettrage_code}</Badge>}
                        </td>
                      </tr>
                    ))}
                    {!lignes.isPending && lignesAffichees.length === 0 && (
                      <tr>
                        <td colSpan={8} className="px-3 py-10 text-center text-ink-muted">
                          {etat === 'non_lettrees' ? 'Tout est lettré sur ce compte.' : 'Aucune ligne.'}
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>

              <div className="flex flex-wrap items-center gap-3 border-t border-line p-3 text-sm">
                <span>{lignesChoisies.length} ligne(s) sélectionnée(s)</span>
                {lignesChoisies.length > 0 && (
                  <span className={cn('font-medium', soldeSelection === 0n ? 'text-emerald-600 dark:text-emerald-400' : 'text-danger')}>
                    Solde de la sélection : {formatMontant(depuisMillimes(soldeSelection))}
                  </span>
                )}
                {ecrireDossier && (
                  <div className="ml-auto flex gap-2">
                    {lettragesChoisis.length > 0 && (
                      <Button variant="outline" onClick={() => delettrer.mutate(lettragesChoisis)} disabled={delettrer.isPending}>
                        <Link2Off /> Délettrer
                      </Button>
                    )}
                    {choixNonLettres && soldeSelection !== 0n && (
                      <Button variant="outline" onClick={() => lettrer.mutate(true)} disabled={lettrer.isPending}>
                        <Link2 /> Lettrage partiel
                      </Button>
                    )}
                    <Button onClick={() => lettrer.mutate(false)} disabled={!choixNonLettres || soldeSelection !== 0n || lettrer.isPending}>
                      {lettrer.isPending ? <Loader2 className="animate-spin" /> : <Link2 />}
                      Lettrer
                    </Button>
                  </div>
                )}
              </div>
            </>
          )}
        </Card>
      </div>

      {auto && <DialogueAuto compteId={compteId} onFermer={() => setAuto(false)} onFait={rafraichir} />}
    </div>
  )
}

function DialogueAuto({ compteId, onFermer, onFait }: { compteId: number | null; onFermer: () => void; onFait: () => Promise<void> }) {
  const [strategies, setStrategies] = useState({ reference: true, montant: true, combinaison: true })
  const [tousLesComptes, setTousLesComptes] = useState(compteId === null)
  const [maxLignes, setMaxLignes] = useState('4')
  const [jours, setJours] = useState('90')

  const lancer = useMutation({
    mutationFn: async () =>
      (await http.post<{ data: { lettrages: number; lignes: number } }>('/lettrage/auto', {
        compte_id: tousLesComptes ? null : compteId,
        strategies: Object.entries(strategies).filter(([, v]) => v).map(([k]) => k),
        max_lignes: Number(maxLignes),
        jours: Number(jours),
      })).data.data,
    onSuccess: async (r) => {
      toast.success(`${r.lettrages} lettrage(s) créé(s) sur ${r.lignes} ligne(s).`)
      await onFait()
      onFermer()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const case_ = (cle: keyof typeof strategies, titre: string, detail: string) => (
    <label className="flex items-start gap-3 rounded-lg border border-line p-3 text-sm">
      <input type="checkbox" checked={strategies[cle]} onChange={(e) => setStrategies((s) => ({ ...s, [cle]: e.target.checked }))} className="mt-0.5 size-4 accent-[var(--accent)]" />
      <span>
        <span className="font-medium">{titre}</span>
        <span className="block text-ink-muted">{detail}</span>
      </span>
    </label>
  )

  return (
    <Dialog open onOpenChange={(o) => !o && onFermer()}>
      <DialogContent
        titre="Lettrage automatique"
        description="Seuls des groupes exactement soldés sont lettrés, toujours pour un même tiers."
        taille="lg"
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button onClick={() => lancer.mutate()} disabled={lancer.isPending || !Object.values(strategies).some(Boolean)}>
              {lancer.isPending ? <Loader2 className="animate-spin" /> : <Sparkles />}
              Lancer
            </Button>
          </>
        }
      >
        <div className="space-y-3">
          {case_('reference', 'Par référence', 'Lignes partageant la même référence de pièce.')}
          {case_('montant', 'Par montant exact', 'Une facture et un règlement de même montant.')}
          {case_('combinaison', 'Par combinaison', 'Un règlement qui solde plusieurs factures (ou l’inverse).')}
          <div className="grid gap-3 sm:grid-cols-2">
            <div className="space-y-1">
              <Label htmlFor="auto-max">Lignes maximum par combinaison</Label>
              <Input id="auto-max" type="number" min={2} max={6} value={maxLignes} onChange={(e) => setMaxLignes(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="auto-jours">Écart de dates maximum (jours)</Label>
              <Input id="auto-jours" type="number" min={0} max={366} value={jours} onChange={(e) => setJours(e.target.value)} />
            </div>
          </div>
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={tousLesComptes} disabled={compteId === null} onChange={(e) => setTousLesComptes(e.target.checked)} className="size-4 accent-[var(--accent)]" />
            Tous les comptes lettrables du dossier
          </label>
        </div>
      </DialogContent>
    </Dialog>
  )
}
