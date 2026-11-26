import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, ArrowRightLeft, Calculator, Ban, CheckCheck, FileDown, FilePen, FileText, Loader2, LockOpen, RefreshCw, Send } from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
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
import { MOIS, STATUTS, type Detail, type Resume } from './api'

type Mois = { mois: number; versions: number; declaration: Resume | null }

/**
 * Déclaration mensuelle → Calcul DM : les 12 mois de l'année, et le détail d'une DM
 * (calcul, saisie, clôture dans l'ordre des mois, rectificative, intégration, PDF, dépôt).
 */
export function CalculDmPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const exercice = useContextStore((s) => s.exercice)
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const [annee, setAnnee] = useState(() => Number((exercice?.date_debut ?? new Date().toISOString()).slice(0, 4)))
  const [ouverte, setOuverte] = useState<number | null>(null)

  const liste = useQuery({
    queryKey: ['dm', 'annee', entreprise.id, annee],
    queryFn: async () => (await http.get<{ data: Mois[] }>('/dm/declarations', { params: { annee } })).data.data,
  })
  const rafraichir = () => qc.invalidateQueries({ queryKey: ['dm'] })

  const calculer = useMutation({
    mutationFn: async (mois: number) => (await http.post<{ data: Detail }>('/dm/declarations/calculer', { annee, mois })).data.data,
    onSuccess: async (d) => {
      await rafraichir()
      setOuverte(d.id)
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const ignorer = useMutation({
    mutationFn: (mois: number) => http.post('/dm/declarations/ignorer', { annee, mois }),
    onSuccess: async () => {
      toast.success('Mois ignoré.')
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  return (
    <div className="mx-auto max-w-6xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Calcul DM</h1>
          <p className="text-sm text-ink-muted">Déclarations mensuelles de {entreprise.raison_sociale}. Un mois se clôture lorsque les précédents sont clôturés ou ignorés.</p>
        </div>
        <div className="ml-auto space-y-1">
          <Label htmlFor="dm-annee">Année</Label>
          <Input id="dm-annee" type="number" value={annee} onChange={(e) => setAnnee(Number(e.target.value))} className="w-28" />
        </div>
      </div>

      <Card className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="px-3 py-2">Mois</th>
              <th className="px-3 py-2">Statut</th>
              <th className="px-3 py-2 text-right">Retenues</th>
              <th className="px-3 py-2 text-right">TVA due</th>
              <th className="px-3 py-2 text-right">Taxes</th>
              <th className="px-3 py-2 text-right">Total à payer</th>
              <th className="px-3 py-2">Intégration</th>
              <th className="px-3 py-2" />
            </tr>
          </thead>
          <tbody>
            {liste.isPending && (
              <tr>
                <td colSpan={8} className="py-8">
                  <Loader2 className="mx-auto animate-spin text-ink-muted" />
                </td>
              </tr>
            )}
            {liste.data?.map(({ mois, declaration: d, versions }) => (
              <tr key={mois} className="border-t border-line">
                <td className="px-3 py-1.5 font-medium">{MOIS[mois - 1]}</td>
                <td className="px-3 py-1.5">
                  {d ? <Badge ton={STATUTS[d.statut]!.ton}>{STATUTS[d.statut]!.libelle}</Badge> : <span className="text-ink-muted">Non saisie</span>}
                  {versions > 1 && <span className="ml-1 text-xs text-ink-muted">({versions - 1} rectif.)</span>}
                  {d?.deposee_le && <span className="ml-1 text-xs text-emerald-700 dark:text-emerald-400">déposée</span>}
                </td>
                {(['total_retenues', 'tva_due', 'total_taxes', 'total_a_payer'] as const).map((k) => (
                  <td key={k} className={cn('px-3 py-1.5 text-right', k === 'total_a_payer' && 'font-semibold')}>
                    {d && d.statut !== 'ignoree' ? <Montant valeur={d[k]} /> : ''}
                  </td>
                ))}
                <td className="px-3 py-1.5">{d?.ecriture_id ? <Badge ton="succes">Oui</Badge> : <span className="text-ink-muted">Non</span>}</td>
                <td className="px-3 py-1.5">
                  <div className="flex justify-end gap-1">
                    {d && (
                      <Button size="sm" variant="ghost" onClick={() => setOuverte(d.id)} aria-label={`Ouvrir la DM de ${MOIS[mois - 1]}`}>
                        <FileText />
                      </Button>
                    )}
                    {ecrireDossier && (!d || d.statut === 'brouillon') && (
                      <>
                        <Button size="sm" variant="ghost" onClick={() => calculer.mutate(mois)} disabled={calculer.isPending} title="Calculer" aria-label={`Calculer ${MOIS[mois - 1]}`}>
                          <Calculator />
                        </Button>
                        <Button size="sm" variant="ghost" onClick={() => ignorer.mutate(mois)} title="Ignorer ce mois" aria-label={`Ignorer ${MOIS[mois - 1]}`}>
                          <Ban />
                        </Button>
                      </>
                    )}
                  </div>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>

      {ouverte && <DialogueDm id={ouverte} peutEcrire={ecrireDossier} onFermer={() => setOuverte(null)} onOuvrir={setOuverte} onChange={rafraichir} />}
    </div>
  )
}

function DialogueDm({ id, peutEcrire, onFermer, onOuvrir, onChange }: { id: number; peutEcrire: boolean; onFermer: () => void; onOuvrir: (id: number) => void; onChange: () => Promise<unknown> }) {
  const qc = useQueryClient()
  const navigate = useNavigate()
  const [confirmer, setConfirmer] = useState<'cloturer' | 'rectifier' | null>(null)
  const [depot, setDepot] = useState(false)
  const detail = useQuery({ queryKey: ['dm', 'detail', id], queryFn: async () => (await http.get<{ data: Detail }>(`/dm/declarations/${id}`)).data.data })
  const d = detail.data

  const action = useMutation({
    mutationFn: async (a: 'recalculer' | 'cloturer' | 'rouvrir' | 'rectifier') => (await http.post<{ data: Detail }>(`/dm/declarations/${id}/${a}`)).data.data,
    onSuccess: async (r, a) => {
      toast.success({ recalculer: 'DM recalculée.', cloturer: 'DM clôturée.', rouvrir: 'DM rouverte au brouillon.', rectifier: `Rectificative n° ${r.version} créée.` }[a])
      setConfirmer(null)
      await onChange()
      if (r.id !== id) onOuvrir(r.id)
      else await qc.invalidateQueries({ queryKey: ['dm', 'detail', id] })
    },
    onError: (e) => {
      setConfirmer(null)
      toast.error(messageErreur(e))
    },
  })
  const integrer = useMutation({
    mutationFn: async () => (await http.post<{ data: { ecriture_id: number; numero_piece: number } }>(`/dm/declarations/${id}/integrer`)).data.data,
    onSuccess: async (r) => {
      toast.success(`Écriture de liquidation n° ${r.numero_piece} passée au brouillard.`)
      await onChange()
      await qc.invalidateQueries({ queryKey: ['dm', 'detail', id] })
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const brouillon = d?.statut === 'brouillon'

  return (
    <Dialog open onOpenChange={(v) => !v && onFermer()}>
      <DialogContent
        taille="xl"
        titre={d ? `DM ${MOIS[d.mois - 1]} ${d.annee}${d.version ? ` — rectificative n° ${d.version}` : ''}` : 'Déclaration mensuelle'}
        pied={
          d && (
            <div className="flex w-full flex-wrap gap-2">
              <Button variant="outline" onClick={() => void telechargerEtat(`/dm/declarations/${id}/pdf`, {}, 'pdf')}>
                <FileDown /> PDF
              </Button>
              {peutEcrire && brouillon && (
                <>
                  <Button variant="outline" onClick={() => action.mutate('recalculer')} disabled={action.isPending}>
                    <RefreshCw /> Recalculer
                  </Button>
                  <Button onClick={() => setConfirmer('cloturer')} disabled={action.isPending}>
                    <CheckCheck /> Clôturer
                  </Button>
                </>
              )}
              {peutEcrire && d.statut === 'cloturee' && (
                <>
                  {!d.ecriture_id && (
                    <Button variant="outline" onClick={() => action.mutate('rouvrir')}>
                      <LockOpen /> Rouvrir
                    </Button>
                  )}
                  <Button variant="outline" onClick={() => setConfirmer('rectifier')}>
                    <FilePen /> Rectificative
                  </Button>
                  <Button variant="outline" onClick={() => setDepot(true)}>
                    <Send /> {d.deposee_le ? 'Dépôt' : 'Enregistrer le dépôt'}
                  </Button>
                  <Button onClick={() => integrer.mutate()} disabled={integrer.isPending}>
                    {integrer.isPending ? <Loader2 className="animate-spin" /> : <ArrowRightLeft />} {d.ecriture_id ? 'Réintégrer' : 'Intégrer en comptabilité'}
                  </Button>
                </>
              )}
              {d.ecriture_id && (
                <Button variant="ghost" className="ml-auto" onClick={() => navigate(`/comptabilite/saisie?ecriture=${d.ecriture_id}`)}>
                  <FileText /> Écriture
                </Button>
              )}
            </div>
          )
        }
      >
        {!d ? (
          <Loader2 className="mx-auto my-8 animate-spin text-ink-muted" />
        ) : (
          <div className="space-y-3">
            <div className="flex flex-wrap gap-2">
              <Badge ton={STATUTS[d.statut]!.ton}>{STATUTS[d.statut]!.libelle}</Badge>
              {d.versions.length > 1 &&
                d.versions.map((v) => (
                  <button key={v.id} onClick={() => onOuvrir(v.id)} className={cn('rounded-md border px-2 py-0.5 text-xs', v.id === d.id ? 'border-accent text-accent' : 'border-line text-ink-muted')}>
                    {v.version ? `Rectif. ${v.version}` : 'Principale'} · {STATUTS[v.statut]?.libelle}
                  </button>
                ))}
              {d.deposee_le && <span className="text-xs text-ink-muted">Déposée le {d.deposee_le.split('-').reverse().join('/')} {d.reference_depot && `(réf. ${d.reference_depot})`}</span>}
            </div>
            {brouillon && d.lignes_non_affectees > 0 && (
              <p className="flex items-center gap-2 rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger">
                <AlertTriangle className="size-4" /> {d.lignes_non_affectees} ligne(s) d'écriture sans rubrique : affectez-les dans le Suivi DM avant la clôture.
              </p>
            )}
            {brouillon && d.lignes_brouillard > 0 && (
              <p className="rounded-lg bg-amber-500/10 px-3 py-2 text-sm text-amber-700 dark:text-amber-400">
                {d.lignes_brouillard} écriture(s) du mois sont au brouillard : seules les écritures validées sont déclarées.
              </p>
            )}
            <TableauDm detail={d} modifiable={peutEcrire && brouillon} onSaisie={() => qc.invalidateQueries({ queryKey: ['dm'] })} />
          </div>
        )}
        <Confirm
          ouvert={confirmer !== null}
          titre={confirmer === 'cloturer' ? 'Clôturer la DM' : 'Créer une rectificative'}
          message={
            confirmer === 'cloturer'
              ? 'La DM est recalculée puis figée. Elle ne pourra plus être modifiée que par une déclaration rectificative (ou rouverte tant qu’elle n’est pas intégrée).'
              : 'Une nouvelle version est calculée à partir des écritures actuelles du mois ; les saisies manuelles sont reprises.'
          }
          libelleAction={confirmer === 'cloturer' ? 'Clôturer' : 'Créer'}
          enCours={action.isPending}
          onConfirmer={() => confirmer && action.mutate(confirmer)}
          onFermer={() => setConfirmer(null)}
        />
        {depot && d && <DialogueDepot d={d} onFermer={() => setDepot(false)} />}
      </DialogContent>
    </Dialog>
  )
}

function TableauDm({ detail: d, modifiable, onSaisie }: { detail: Detail; modifiable: boolean; onSaisie: () => void }) {
  const sections = [
    ['retenue', 'Retenues à la source'],
    ['tva', 'TVA'],
    ['taxe', 'Autres taxes'],
  ] as const

  return (
    <table className="w-full text-sm">
      <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
        <tr>
          <th className="px-2 py-1.5">Code</th>
          <th className="px-2 py-1.5">Rubrique</th>
          <th className="px-2 py-1.5 text-right">Assiette</th>
          <th className="px-2 py-1.5 text-right">Taux</th>
          <th className="px-2 py-1.5 text-right">Montant</th>
        </tr>
      </thead>
      <tbody>
        {sections.map(([cle, titre]) => (
          <SectionDm key={cle} titre={titre} lignes={d.lignes.filter((l) => l.section === cle)} detail={d} modifiable={modifiable} onSaisie={onSaisie} />
        ))}
      </tbody>
      <tfoot className="text-sm">
        <Total libelle="Total des retenues" valeur={d.total_retenues} />
        {Number(d.credit_tva_anterieur) > 0 && <Total libelle="Crédit de TVA antérieur imputé" valeur={d.credit_tva_anterieur} />}
        <Total libelle="TVA due" valeur={d.tva_due} />
        {Number(d.credit_tva_reporte) > 0 && <Total libelle="Crédit de TVA à reporter" valeur={d.credit_tva_reporte} />}
        <Total libelle="Autres taxes" valeur={d.total_taxes} />
        <Total libelle="Total à payer" valeur={d.total_a_payer} fort />
      </tfoot>
    </table>
  )
}

function SectionDm({ titre, lignes, detail, modifiable, onSaisie }: { titre: string; lignes: Detail['lignes']; detail: Detail; modifiable: boolean; onSaisie: () => void }) {
  if (lignes.length === 0) return null
  return (
    <>
      <tr className="bg-surface-muted/60">
        <td colSpan={5} className="px-2 py-1 font-medium">
          {titre}
        </td>
      </tr>
      {lignes.map((l) => (
        <tr key={l.id} className="border-t border-line">
          <td className="px-2 py-1 font-mono text-xs">{l.code_rapport ?? l.code}</td>
          <td className="px-2 py-1">{l.libelle}</td>
          <td className="px-2 py-1 text-right">
            {modifiable && detail.types_montant[l.code] === 'fixe' ? <SaisieMontant detailId={detail.id} ligneId={l.id} champ="assiette" valeur={l.assiette} onSaisie={onSaisie} /> : Number(l.assiette) ? <Montant valeur={l.assiette} /> : ''}
          </td>
          <td className="px-2 py-1 text-right tabular">{l.taux !== null ? `${Number(l.taux).toLocaleString('fr-FR')} %` : ''}</td>
          <td className="px-2 py-1 text-right">
            {modifiable && detail.types_montant[l.code] === 'fixe' ? <SaisieMontant detailId={detail.id} ligneId={l.id} champ="montant" valeur={l.montant} onSaisie={onSaisie} /> : <Montant valeur={l.montant} />}
          </td>
        </tr>
      ))}
    </>
  )
}

function SaisieMontant({ detailId, ligneId, champ, valeur, onSaisie }: { detailId: number; ligneId: number; champ: 'assiette' | 'montant'; valeur: string; onSaisie: () => void }) {
  const [v, setV] = useState(Number(valeur) ? valeur : '')
  const enregistrer = useMutation({
    mutationFn: () => http.put(`/dm/declarations/${detailId}/lignes/${ligneId}`, { [champ]: v.replace(',', '.') || '0' }),
    onSuccess: onSaisie,
    onError: (e) => toast.error(messageErreur(e)),
  })
  return (
    <Input
      aria-label={`${champ} saisi`}
      inputMode="decimal"
      value={v}
      onChange={(e) => setV(e.target.value)}
      onBlur={() => v !== (Number(valeur) ? valeur : '') && enregistrer.mutate()}
      className="ml-auto h-7 w-28 text-right tabular"
    />
  )
}

function Total({ libelle, valeur, fort = false }: { libelle: string; valeur: string; fort?: boolean }) {
  return (
    <tr className={cn('border-t border-line', fort && 'border-t-2 border-ink/40 font-semibold')}>
      <td colSpan={4} className="px-2 py-1">
        {libelle}
      </td>
      <td className="px-2 py-1 text-right">
        <Montant valeur={valeur} />
      </td>
    </tr>
  )
}

function DialogueDepot({ d, onFermer }: { d: Detail; onFermer: () => void }) {
  const qc = useQueryClient()
  const [date, setDate] = useState(() => d.deposee_le ?? new Date().toISOString().slice(0, 10))
  const [ref, setRef] = useState(d.reference_depot ?? '')
  const enregistrer = useMutation({
    mutationFn: () => http.post(`/dm/declarations/${d.id}/deposer`, { deposee_le: date, reference_depot: ref || null }),
    onSuccess: async () => {
      toast.success('Dépôt enregistré.')
      await qc.invalidateQueries({ queryKey: ['dm'] })
      onFermer()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  return (
    <Dialog open onOpenChange={(v) => !v && onFermer()}>
      <DialogContent
        titre="Dépôt de la déclaration"
        description="Date du dépôt sur le portail fiscal et référence de l'accusé de réception."
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button onClick={() => enregistrer.mutate()} disabled={enregistrer.isPending}>
              Enregistrer
            </Button>
          </>
        }
      >
        <div className="grid gap-3 sm:grid-cols-2">
          <div className="space-y-1">
            <Label htmlFor="dep-date">Déposée le</Label>
            <Input id="dep-date" type="date" value={date} onChange={(e) => setDate(e.target.value)} />
          </div>
          <div className="space-y-1">
            <Label htmlFor="dep-ref">Référence</Label>
            <Input id="dep-ref" value={ref} onChange={(e) => setRef(e.target.value)} />
          </div>
        </div>
      </DialogContent>
    </Dialog>
  )
}
