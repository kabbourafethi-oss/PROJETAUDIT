import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { FileDown, FileSpreadsheet, Loader2, Save } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { telechargerEtat } from '@/lib/export'
import { http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'
import { MOIS, STATUTS, type Resume } from './api'

function useAnneeMois() {
  const exercice = useContextStore((s) => s.exercice)
  const [annee, setAnnee] = useState(() => Number((exercice?.date_debut ?? new Date().toISOString()).slice(0, 4)))
  const [mois, setMois] = useState(() => new Date().getMonth() + 1)
  return { annee, setAnnee, mois, setMois }
}

function Periode({ annee, setAnnee, mois, setMois }: { annee: number; setAnnee: (a: number) => void; mois?: number; setMois?: (m: number) => void }) {
  return (
    <>
      {setMois && (
        <div className="space-y-1">
          <Label htmlFor="dm-mois">Mois</Label>
          <Select id="dm-mois" value={mois} onChange={(e) => setMois(Number(e.target.value))} className="w-40">
            {MOIS.map((m, i) => (
              <option key={m} value={i + 1}>
                {m}
              </option>
            ))}
          </Select>
        </div>
      )}
      <div className="space-y-1">
        <Label htmlFor="dm-an">Année</Label>
        <Input id="dm-an" type="number" value={annee} onChange={(e) => setAnnee(Number(e.target.value))} className="w-28" />
      </div>
    </>
  )
}

/* ------------------------------------------------------------------ */

type LigneSuivi = {
  id: number
  date: string
  journal: string
  numero_piece: number
  reference: string | null
  compte: string
  libelle: string | null
  debit: string
  credit: string
  taux_taxe: string | null
  rubrique_id: number | null
  rubrique_code: string | null
  exclue: boolean
  explicite: boolean
  montant: string
}

/** Déclaration mensuelle → Suivi DM : lignes d'écriture du mois sur les comptes DM et leur rubrique. */
export function SuiviDmPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const p = useAnneeMois()
  const suivi = useQuery({
    queryKey: ['dm', 'suivi', entreprise.id, p.annee, p.mois],
    queryFn: async () => (await http.get<{ data: { lignes: LigneSuivi[]; rubriques: { id: number; code: string; libelle: string; comptes: string[] }[] } }>('/dm/suivi', { params: { annee: p.annee, mois: p.mois } })).data.data,
  })
  const affecter = useMutation({
    mutationFn: ({ ligne, rubrique }: { ligne: number; rubrique: string }) =>
      http.post('/dm/suivi/affecter', { ligne_ecriture_id: ligne, rubrique_dm_id: rubrique === 'exclue' ? null : rubrique === 'auto' ? 'auto' : Number(rubrique) }),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['dm'] })
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const lignes = suivi.data?.lignes ?? []
  const nonAffectees = lignes.filter((l) => !l.rubrique_id && !l.exclue).length

  return (
    <div className="mx-auto max-w-7xl space-y-4">
      <div>
        <h1 className="text-2xl font-semibold">Suivi DM</h1>
        <p className="text-sm text-ink-muted">Lignes validées du mois sur les comptes des rubriques DM. Le rattachement automatique (taux de taxe, puis rubrique par défaut) peut être modifié ligne par ligne.</p>
      </div>
      <Card className="flex flex-wrap items-end gap-3 p-4">
        <Periode {...p} />
        {nonAffectees > 0 && <Badge ton="alerte">{nonAffectees} ligne(s) à affecter</Badge>}
      </Card>
      <Card className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="px-3 py-2">Date</th>
              <th className="px-3 py-2">Pièce</th>
              <th className="px-3 py-2">Compte</th>
              <th className="px-3 py-2">Libellé</th>
              <th className="px-3 py-2 text-right">Débit</th>
              <th className="px-3 py-2 text-right">Crédit</th>
              <th className="px-3 py-2">Code DM</th>
            </tr>
          </thead>
          <tbody>
            {suivi.isPending && (
              <tr>
                <td colSpan={7} className="py-8">
                  <Loader2 className="mx-auto animate-spin text-ink-muted" />
                </td>
              </tr>
            )}
            {lignes.map((l) => (
              <tr key={l.id} className={cn('border-t border-line', !l.rubrique_id && !l.exclue && 'bg-danger/5')}>
                <td className="px-3 py-1.5 tabular">{l.date.split('-').reverse().join('/')}</td>
                <td className="px-3 py-1.5 font-mono text-xs">
                  {l.journal} {l.numero_piece}
                  {l.reference && <span className="block text-ink-muted">{l.reference}</span>}
                </td>
                <td className="px-3 py-1.5 font-mono">{l.compte}</td>
                <td className="max-w-72 truncate px-3 py-1.5">{l.libelle}</td>
                <td className="px-3 py-1.5 text-right">
                  <Montant valeur={l.debit} masquerZero />
                </td>
                <td className="px-3 py-1.5 text-right">
                  <Montant valeur={l.credit} masquerZero />
                </td>
                <td className="px-3 py-1.5">
                  <Select
                    aria-label={`Code DM de la ligne ${l.id}`}
                    value={l.exclue ? 'exclue' : l.explicite && l.rubrique_id ? String(l.rubrique_id) : 'auto'}
                    disabled={!ecrireDossier || affecter.isPending}
                    onChange={(e) => affecter.mutate({ ligne: l.id, rubrique: e.target.value })}
                    className={cn('h-8 w-56 text-xs', !l.rubrique_id && !l.exclue && 'border-danger')}
                  >
                    <option value="auto">{l.explicite || l.exclue ? 'Automatique' : `Auto : ${l.rubrique_code ?? 'non affectée'}`}</option>
                    {suivi.data?.rubriques
                      .filter((r) => r.comptes.some((c) => l.compte.startsWith(c)))
                      .map((r) => (
                        <option key={r.id} value={r.id}>
                          {r.code} — {r.libelle.slice(0, 40)}
                        </option>
                      ))}
                    <option value="exclue">Exclue de la DM</option>
                  </Select>
                </td>
              </tr>
            ))}
            {!suivi.isPending && lignes.length === 0 && (
              <tr>
                <td colSpan={7} className="px-3 py-8 text-center text-ink-muted">
                  Aucune ligne validée sur les comptes DM ce mois-ci.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </Card>
    </div>
  )
}

/* ------------------------------------------------------------------ */

type Recap = { lignes: (Record<string, string> & { code: string; libelle: string; total: string })[]; total_paye: string; mois_clotures: number[] }

/** Déclaration mensuelle → Récapitulatif DM : montants par rubrique et par mois (DM clôturées). */
export function RecapDmPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const p = useAnneeMois()
  const recap = useQuery({
    queryKey: ['dm', 'recap', entreprise.id, p.annee],
    queryFn: async () => (await http.get<{ data: Recap }>('/dm/recapitulatif', { params: { annee: p.annee } })).data.data,
  })

  return (
    <div className="mx-auto max-w-[1400px] space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Récapitulatif DM</h1>
          <p className="text-sm text-ink-muted">Dernière version clôturée de chaque mois.</p>
        </div>
        <div className="ml-auto flex gap-2">
          <Button variant="outline" onClick={() => void telechargerEtat('/dm/recapitulatif', { annee: p.annee }, 'xlsx')}>
            <FileSpreadsheet /> Excel
          </Button>
          <Button variant="outline" onClick={() => void telechargerEtat('/dm/recapitulatif', { annee: p.annee }, 'pdf')}>
            <FileDown /> PDF
          </Button>
        </div>
      </div>
      <Card className="flex flex-wrap items-end gap-3 p-4">
        <Periode annee={p.annee} setAnnee={p.setAnnee} />
        {recap.data && (
          <div className="ml-auto text-right">
            <p className="text-xs text-ink-muted">Total payé ({recap.data.mois_clotures.length} mois clôturés)</p>
            <p className="text-xl font-semibold">
              <Montant valeur={recap.data.total_paye} />
            </p>
          </div>
        )}
      </Card>
      <Card className="overflow-x-auto">
        <table className="w-full text-xs">
          <thead className="bg-surface-muted text-left uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="px-2 py-2">Rubrique</th>
              {MOIS.map((m) => (
                <th key={m} className="px-2 py-2 text-right">
                  {m.slice(0, 4)}
                </th>
              ))}
              <th className="px-2 py-2 text-right">Total</th>
            </tr>
          </thead>
          <tbody>
            {recap.isPending && (
              <tr>
                <td colSpan={14} className="py-8">
                  <Loader2 className="mx-auto animate-spin text-ink-muted" />
                </td>
              </tr>
            )}
            {recap.data?.lignes.map((l) => (
              <tr key={l.code} className="border-t border-line">
                <td className="px-2 py-1.5">
                  <span className="font-mono">{l.code}</span> <span className="text-ink-muted">{l.libelle.slice(0, 40)}</span>
                </td>
                {MOIS.map((_, i) => (
                  <td key={i} className="px-2 py-1.5 text-right">
                    <Montant valeur={l[`m${i + 1}`] ?? '0'} masquerZero />
                  </td>
                ))}
                <td className="px-2 py-1.5 text-right font-semibold">
                  <Montant valeur={l.total} />
                </td>
              </tr>
            ))}
            {recap.data?.lignes.length === 0 && (
              <tr>
                <td colSpan={14} className="px-3 py-8 text-center text-ink-muted">
                  Aucune DM clôturée cette année.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </Card>
    </div>
  )
}

/* ------------------------------------------------------------------ */

type Mois = { mois: number; versions: number; declaration: Resume | null }

/** Déclaration mensuelle → États DM : DM clôturées, dépôts et documents. */
export function EtatsDmPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const p = useAnneeMois()
  const liste = useQuery({
    queryKey: ['dm', 'annee', entreprise.id, p.annee],
    queryFn: async () => (await http.get<{ data: Mois[] }>('/dm/declarations', { params: { annee: p.annee } })).data.data,
  })

  return (
    <div className="mx-auto max-w-5xl space-y-4">
      <div>
        <h1 className="text-2xl font-semibold">États DM</h1>
        <p className="text-sm text-ink-muted">Situation des déclarations de l'année : clôture, dépôt, intégration et document PDF.</p>
      </div>
      <Card className="flex flex-wrap items-end gap-3 p-4">
        <Periode annee={p.annee} setAnnee={p.setAnnee} />
      </Card>
      <Card className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="px-3 py-2">Mois</th>
              <th className="px-3 py-2">Déclaration</th>
              <th className="px-3 py-2">Dépôt</th>
              <th className="px-3 py-2 text-right">Total à payer</th>
              <th className="px-3 py-2" />
            </tr>
          </thead>
          <tbody>
            {liste.data?.map(({ mois, declaration: d }) => (
              <tr key={mois} className="border-t border-line">
                <td className="px-3 py-1.5 font-medium">{MOIS[mois - 1]}</td>
                <td className="px-3 py-1.5">
                  {d ? (
                    <>
                      <Badge ton={STATUTS[d.statut]!.ton}>{STATUTS[d.statut]!.libelle}</Badge> <span className="text-xs text-ink-muted">{d.version ? `rectificative n° ${d.version}` : 'principale'}</span>
                    </>
                  ) : (
                    <span className="text-ink-muted">Non saisie</span>
                  )}
                </td>
                <td className="px-3 py-1.5 text-xs">
                  {d?.deposee_le ? `${d.deposee_le.split('-').reverse().join('/')} ${d.reference_depot ?? ''}` : d?.statut === 'cloturee' ? <span className="text-amber-700 dark:text-amber-400">à déposer</span> : '—'}
                </td>
                <td className="px-3 py-1.5 text-right">{d && d.statut !== 'ignoree' ? <Montant valeur={d.total_a_payer} /> : ''}</td>
                <td className="px-3 py-1.5 text-right">
                  {d && d.statut !== 'ignoree' && (
                    <Button size="sm" variant="ghost" onClick={() => void telechargerEtat(`/dm/declarations/${d.id}/pdf`, {}, 'pdf')} aria-label={`PDF de ${MOIS[mois - 1]}`}>
                      <FileDown />
                    </Button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>
    </div>
  )
}

/* ------------------------------------------------------------------ */

type Parametres = { journal_code: string; compte_paiement: string; compte_credit_tva: string; jour_echeance: number }

/** Déclaration mensuelle → Modèle intégration DM. */
export function ModeleIntegrationDmPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const param = useQuery({
    queryKey: ['dm', 'parametres', entreprise.id],
    queryFn: async () => (await http.get<{ data: Parametres }>('/dm/parametres')).data.data,
  })
  return (
    <div className="mx-auto max-w-3xl space-y-4">
      <div>
        <h1 className="text-2xl font-semibold">Modèle intégration DM</h1>
        <p className="text-sm text-ink-muted">
          L'écriture de liquidation solde chaque compte de dette fiscale du montant déclaré, impute la TVA déductible et le crédit antérieur, reporte un éventuel crédit de TVA, et paie le total par le compte de paiement.
        </p>
      </div>
      {param.data ? <FormulaireIntegration key={JSON.stringify(param.data)} initial={param.data} /> : <Loader2 className="mx-auto my-8 animate-spin text-ink-muted" />}
    </div>
  )
}

function FormulaireIntegration({ initial }: { initial: Parametres }) {
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const [p, setP] = useState(initial)
  const enregistrer = useMutation({
    mutationFn: () => http.put('/dm/parametres', p),
    onSuccess: async () => {
      toast.success('Modèle d’intégration enregistré.')
      await qc.invalidateQueries({ queryKey: ['dm', 'parametres'] })
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const champ = (k: keyof Parametres, libelle: string, aide: string) => (
    <div className="space-y-1">
      <Label htmlFor={`p-${k}`}>{libelle}</Label>
      <Input id={`p-${k}`} value={p[k]} disabled={!ecrireDossier} onChange={(e) => setP((x) => ({ ...x, [k]: k === 'jour_echeance' ? Number(e.target.value) : e.target.value.toUpperCase() }))} />
      <p className="text-xs text-ink-muted">{aide}</p>
    </div>
  )
  return (
    <Card className="space-y-4 p-4">
      <div className="grid gap-4 sm:grid-cols-2">
        {champ('journal_code', 'Journal', 'Code du journal de l’écriture (ex. OD ou BQ1).')}
        {champ('compte_paiement', 'Compte de paiement', 'Compte crédité du total à payer (ex. 532 Banques).')}
        {champ('compte_credit_tva', 'Compte de crédit de TVA', 'Compte du crédit de TVA à reporter (ex. 43668).')}
        {champ('jour_echeance', "Jour d'échéance", 'Jour du mois suivant où est datée l’écriture (28 par défaut).')}
      </div>
      {ecrireDossier && (
        <Button onClick={() => enregistrer.mutate()} disabled={enregistrer.isPending}>
          <Save /> Enregistrer
        </Button>
      )}
    </Card>
  )
}
