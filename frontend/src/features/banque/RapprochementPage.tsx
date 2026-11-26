import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, FileDown, FileSpreadsheet, Link2, Link2Off, Loader2, Sparkles, XCircle } from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { telechargerEtat } from '@/lib/export'
import { http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'
import { fr } from '../comptabilite/api'
import { useComptesBancaires, type LigneReleve } from './api'

type LigneComptable = { id: number; ecriture_id: number; date: string; journal: string; numero_piece: number; libelle: string | null; reference: string | null; statut: string; debit: string; credit: string }
type Candidats = {
  releve: LigneReleve[]
  comptables: LigneComptable[]
  rapprochees: (LigneReleve & { ligne_ecriture?: { ecriture?: { numero_piece: number; date: string } } })[]
}
type Etat = {
  date: string
  solde_comptable: string
  solde_releve: string | null
  non_passees_en_banque: string
  non_comptabilisees: string
  solde_theorique: string
  ecart: string | null
  suspens_comptables: (LigneComptable & { rapprochee: boolean })[]
  suspens_bancaires: { id: number; date: string; libelle: string; debit: string; credit: string; rapprochee: boolean }[]
}

/** Une entrée au relevé (crédit banque) correspond à un débit du 532, et inversement. */
const concordent = (r: LigneReleve, c: LigneComptable) => (Number(r.credit) > 0 ? r.credit === c.debit && Number(c.credit) === 0 : r.debit === c.credit && Number(c.debit) === 0)

/**
 * Rapprochement bancaire : relevé non rapproché ↔ écritures de banque non rapprochées,
 * rapprochement automatique (montant + tolérance de dates) et état de rapprochement.
 */
export function RapprochementPage() {
  const entreprise = useContextStore((s) => s.entreprise?.id)
  const exercice = useContextStore((s) => s.exercice)!
  const { ecrireDossier } = useDroits()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const comptesBancaires = useComptesBancaires()
  const [compteChoisi, setCompteChoisi] = useState('')
  const [jours, setJours] = useState('5')
  const [dateEtat, setDateEtat] = useState(exercice.date_fin)
  const [choixReleve, setChoixReleve] = useState<number | null>(null)
  const [choixCompta, setChoixCompta] = useState<number | null>(null)

  const compteId = compteChoisi || (comptesBancaires.data?.[0] ? String(comptesBancaires.data[0].id) : '')

  const candidats = useQuery({
    queryKey: ['banque', 'rapprochement', entreprise, compteId],
    queryFn: async () => (await http.get<{ data: Candidats }>('/rapprochement', { params: { compte_bancaire_id: compteId } })).data.data,
    enabled: !!compteId,
  })
  const etat = useQuery({
    queryKey: ['banque', 'etat', entreprise, exercice.id, compteId, dateEtat],
    queryFn: async () => (await http.get<{ data: Etat }>('/rapprochement/etat', { params: { compte_bancaire_id: compteId, date: dateEtat } })).data.data,
    enabled: !!compteId && !!dateEtat,
  })

  const rafraichir = async () => {
    setChoixReleve(null)
    setChoixCompta(null)
    await qc.invalidateQueries({ queryKey: ['banque'] })
  }
  const rapprocher = useActionBanque('/rapprochement', compteId, rafraichir, () => 'Lignes rapprochées.')
  const delier = useActionBanque('/rapprochement/delier', compteId, rafraichir, () => 'Rapprochement annulé.')
  const auto = useActionBanque('/rapprochement/auto', compteId, rafraichir, (d) => `${d.rapprochees ?? 0} ligne(s) rapprochée(s) automatiquement.`)

  const releve = candidats.data?.releve ?? []
  const comptables = candidats.data?.comptables ?? []
  const ligneReleve = releve.find((r) => r.id === choixReleve)
  const ligneCompta = comptables.find((c) => c.id === choixCompta)
  const compatibles = ligneReleve ? new Set(comptables.filter((c) => concordent(ligneReleve, c)).map((c) => c.id)) : null

  return (
    <div className="mx-auto max-w-[1500px] space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Rapprochement bancaire</h1>
          <p className="text-sm text-ink-muted">Associez chaque mouvement du relevé à l'écriture de banque correspondante.</p>
        </div>
        <div className="ml-auto flex flex-wrap items-end gap-2">
          <div className="w-64 space-y-1">
            <Label htmlFor="rb-compte">Compte bancaire</Label>
            <Select id="rb-compte" value={compteId} onChange={(e) => { setCompteChoisi(e.target.value); setChoixReleve(null); setChoixCompta(null) }}>
              {comptesBancaires.data?.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.libelle} ({c.banque})
                </option>
              ))}
            </Select>
          </div>
          {ecrireDossier && (
            <>
              <div className="w-28 space-y-1">
                <Label htmlFor="rb-jours">Tolérance (j)</Label>
                <Input id="rb-jours" type="number" min={0} max={60} value={jours} onChange={(e) => setJours(e.target.value)} />
              </div>
              <Button variant="outline" onClick={() => auto.mutate({ jours: Number(jours) })} disabled={auto.isPending || !compteId}>
                {auto.isPending ? <Loader2 className="animate-spin" /> : <Sparkles />}
                Rapprochement automatique
              </Button>
            </>
          )}
        </div>
      </div>

      {comptesBancaires.data?.length === 0 && <Card className="p-10 text-center text-ink-muted">Aucun compte bancaire pour ce dossier.</Card>}

      {compteId && (
        <>
          <div className="grid gap-4 xl:grid-cols-2">
            <Colonne titre={`Relevé — non rapproché (${releve.length})`} chargement={candidats.isPending}>
              {releve.map((r) => (
                <tr key={r.id} onClick={() => setChoixReleve(r.id === choixReleve ? null : r.id)} className={cn('cursor-pointer border-t border-line hover:bg-surface-muted/60', choixReleve === r.id && 'bg-accent-soft')}>
                  <td className="px-3 py-1.5 tabular">{fr(r.date)}</td>
                  <td className="max-w-64 truncate px-3 py-1.5" title={r.libelle}>{r.libelle}</td>
                  <td className="px-3 py-1.5 text-right"><Montant valeur={r.debit} masquerZero /></td>
                  <td className="px-3 py-1.5 text-right"><Montant valeur={r.credit} masquerZero /></td>
                </tr>
              ))}
            </Colonne>
            <Colonne titre={`Comptabilité — écritures non rapprochées (${comptables.length})`} chargement={candidats.isPending} entetes={['Débit', 'Crédit']}>
              {comptables.map((c) => (
                <tr
                  key={c.id}
                  onClick={() => setChoixCompta(c.id === choixCompta ? null : c.id)}
                  className={cn('cursor-pointer border-t border-line hover:bg-surface-muted/60', choixCompta === c.id && 'bg-accent-soft', compatibles && !compatibles.has(c.id) && 'opacity-40')}
                >
                  <td className="px-3 py-1.5 tabular">{fr(c.date)}</td>
                  <td className="max-w-64 truncate px-3 py-1.5" title={c.libelle ?? ''}>
                    <span className="mr-1 font-mono text-xs text-ink-muted">{c.journal} {c.numero_piece}</span>
                    {c.libelle}
                  </td>
                  <td className="px-3 py-1.5 text-right"><Montant valeur={c.debit} masquerZero /></td>
                  <td className="px-3 py-1.5 text-right"><Montant valeur={c.credit} masquerZero /></td>
                </tr>
              ))}
            </Colonne>
          </div>

          {ecrireDossier && (
            <Card className="flex flex-wrap items-center gap-3 p-3 text-sm">
              <span className="text-ink-muted">
                {ligneReleve ? `Relevé : ${fr(ligneReleve.date)} ${ligneReleve.libelle}` : 'Sélectionnez une ligne du relevé'}
                {' ↔ '}
                {ligneCompta ? `Écriture ${ligneCompta.journal} ${ligneCompta.numero_piece}` : 'et une écriture'}
              </span>
              {ligneReleve && ligneCompta && !concordent(ligneReleve, ligneCompta) && <span className="text-danger">Montants ou sens différents.</span>}
              <Button className="ml-auto" disabled={!ligneReleve || !ligneCompta || !concordent(ligneReleve, ligneCompta) || rapprocher.isPending} onClick={() => rapprocher.mutate({ ligne_releve_id: choixReleve, ligne_ecriture_id: choixCompta })}>
                <Link2 /> Rapprocher
              </Button>
            </Card>
          )}

          <EtatRapprochement
            etat={etat.data}
            chargement={etat.isPending}
            date={dateEtat}
            onDate={setDateEtat}
            exporter={(format) => void telechargerEtat('/rapprochement/etat', { compte_bancaire_id: compteId, date: dateEtat }, format)}
            onOuvrirEcriture={(id) => navigate(`/comptabilite/saisie?ecriture=${id}`)}
          />

          {(candidats.data?.rapprochees.length ?? 0) > 0 && (
            <Card className="overflow-hidden">
              <p className="border-b border-line px-4 py-2.5 text-sm font-semibold">Derniers rapprochements</p>
              <div className="max-h-72 overflow-y-auto">
                <table className="w-full text-sm">
                  <tbody>
                    {candidats.data!.rapprochees.map((r) => (
                      <tr key={r.id} className="border-t border-line">
                        <td className="px-3 py-1.5 tabular">{fr(r.date)}</td>
                        <td className="max-w-80 truncate px-3 py-1.5">{r.libelle}</td>
                        <td className="px-3 py-1.5 text-right"><Montant valeur={Number(r.credit) ? r.credit : `-${r.debit}`} /></td>
                        <td className="px-3 py-1.5 text-ink-muted">↔ pièce n° {r.ligne_ecriture?.ecriture?.numero_piece ?? '?'}</td>
                        <td className="w-10 px-2">
                          {ecrireDossier && (
                            <button type="button" onClick={() => delier.mutate({ ligne_releve_id: r.id })} title="Annuler le rapprochement" aria-label="Délier" className="p-1 text-ink-muted hover:text-danger">
                              <Link2Off className="size-4" />
                            </button>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </Card>
          )}
        </>
      )}
    </div>
  )
}

/** Action POST sur le rapprochement du compte bancaire, avec notification et rafraîchissement. */
function useActionBanque(url: string, compteId: string, rafraichir: () => Promise<void>, succes: (d: Record<string, number>) => string) {
  return useMutation({
    mutationFn: async (donnees: Record<string, unknown>) => (await http.post<{ data: Record<string, number> }>(url, { compte_bancaire_id: compteId, ...donnees })).data.data,
    onSuccess: async (d) => {
      toast.success(succes(d))
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
}

function Colonne({ titre, chargement, entetes = ['Sortie', 'Entrée'], children }: { titre: string; chargement: boolean; entetes?: [string, string] | string[]; children: React.ReactNode }) {
  return (
    <Card className="flex max-h-[50vh] flex-col overflow-hidden">
      <p className="border-b border-line px-4 py-2.5 text-sm font-semibold">{titre}</p>
      <div className="flex-1 overflow-y-auto">
        <table className="w-full text-sm">
          <thead className="sticky top-0 bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="px-3 py-1.5">Date</th>
              <th className="px-3 py-1.5">Libellé</th>
              <th className="px-3 py-1.5 text-right">{entetes[0]}</th>
              <th className="px-3 py-1.5 text-right">{entetes[1]}</th>
            </tr>
          </thead>
          <tbody>
            {chargement ? (
              <tr>
                <td colSpan={4} className="py-6 text-center">
                  <Loader2 className="mx-auto animate-spin text-ink-muted" />
                </td>
              </tr>
            ) : (
              children
            )}
          </tbody>
        </table>
      </div>
    </Card>
  )
}

function EtatRapprochement({ etat, chargement, date, onDate, exporter, onOuvrirEcriture }: {
  etat?: Etat
  chargement: boolean
  date: string
  onDate: (d: string) => void
  exporter: (f: 'xlsx' | 'pdf') => void
  onOuvrirEcriture: (id: number) => void
}) {
  const ligne = (libelle: string, valeur: string | null | undefined, fort = false) => (
    <div className={cn('flex justify-between gap-4 py-1', fort && 'border-t border-line pt-2 font-semibold')}>
      <span>{libelle}</span>
      {valeur === null || valeur === undefined ? <span className="text-ink-muted">—</span> : <Montant valeur={valeur} />}
    </div>
  )
  const ecartNul = etat?.ecart !== null && etat?.ecart !== undefined && Number(etat.ecart) === 0

  return (
    <Card className="p-4">
      <div className="mb-3 flex flex-wrap items-end gap-3">
        <h2 className="font-semibold">État de rapprochement</h2>
        <div className="space-y-1">
          <Label htmlFor="etat-date">Au</Label>
          <Input id="etat-date" type="date" value={date} onChange={(e) => onDate(e.target.value)} className="w-40" />
        </div>
        {etat && etat.ecart !== null && (
          <span className={cn('flex items-center gap-1.5 text-sm font-medium', ecartNul ? 'text-emerald-600 dark:text-emerald-400' : 'text-danger')}>
            {ecartNul ? <CheckCircle2 className="size-4" /> : <XCircle className="size-4" />}
            {ecartNul ? 'Rapprochement justifié' : 'Écart à expliquer'}
          </span>
        )}
        <div className="ml-auto flex gap-2">
          <Button variant="outline" size="sm" onClick={() => exporter('xlsx')}>
            <FileSpreadsheet /> Excel
          </Button>
          <Button variant="outline" size="sm" onClick={() => exporter('pdf')}>
            <FileDown /> PDF
          </Button>
        </div>
      </div>

      {chargement || !etat ? (
        <Loader2 className="mx-auto animate-spin text-ink-muted" />
      ) : (
        <div className="grid gap-6 lg:grid-cols-[360px_1fr]">
          <div className="text-sm">
            {ligne('Solde comptable', etat.solde_comptable)}
            {ligne('− Écritures non passées en banque', etat.non_passees_en_banque)}
            {ligne('+ Mouvements bancaires non comptabilisés', etat.non_comptabilisees)}
            {ligne('Solde bancaire théorique', etat.solde_theorique, true)}
            {ligne('Solde du relevé', etat.solde_releve)}
            {ligne('Écart', etat.ecart, true)}
            {etat.solde_releve === null && <p className="mt-2 text-xs text-ink-muted">Le relevé ne comporte pas de colonne solde à cette date : l'écart ne peut pas être calculé.</p>}
          </div>
          <div className="grid gap-4 md:grid-cols-2">
            <Suspens titre={`Suspens comptables (${etat.suspens_comptables.length})`}>
              {etat.suspens_comptables.map((s) => (
                <li key={s.id} className="flex cursor-pointer gap-2 py-1 hover:text-accent" onClick={() => onOuvrirEcriture(s.ecriture_id)}>
                  <span className="tabular text-ink-muted">{fr(s.date)}</span>
                  <span className="min-w-0 flex-1 truncate">{s.libelle}</span>
                  <Montant valeur={Number(s.debit) ? s.debit : `-${s.credit}`} />
                </li>
              ))}
            </Suspens>
            <Suspens titre={`Suspens bancaires (${etat.suspens_bancaires.length})`}>
              {etat.suspens_bancaires.map((s) => (
                <li key={s.id} className="flex gap-2 py-1">
                  <span className="tabular text-ink-muted">{fr(s.date)}</span>
                  <span className="min-w-0 flex-1 truncate">{s.libelle}</span>
                  <Montant valeur={Number(s.credit) ? s.credit : `-${s.debit}`} />
                </li>
              ))}
            </Suspens>
          </div>
        </div>
      )}
    </Card>
  )
}

function Suspens({ titre, children }: { titre: string; children: React.ReactNode }) {
  return (
    <div>
      <p className="mb-1 text-xs font-semibold uppercase tracking-wide text-ink-muted">{titre}</p>
      <ul className="max-h-56 divide-y divide-line overflow-y-auto text-sm">{children}</ul>
    </div>
  )
}
