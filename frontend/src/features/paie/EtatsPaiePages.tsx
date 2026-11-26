import { useQuery } from '@tanstack/react-query'
import { FileDown, Loader2 } from 'lucide-react'
import { useState } from 'react'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { telechargerEtat } from '@/lib/export'
import { http } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'
import { ChoixAnnee, ChoixMois, Exports } from './commun'
import { MOIS, usePeriode } from './periode'

const CUMULS = [
  ['brut', 'Brut'],
  ['cot_sal', 'CNSS'],
  ['imposable', 'Imposable'],
  ['irpp', 'IRPP'],
  ['css', 'CSS'],
  ['net', 'Net à payer'],
  ['cot_pat', 'Charges pat.'],
] as const

function Entete({ titre, description, children }: { titre: string; description: string; children?: React.ReactNode }) {
  return (
    <div className="flex flex-wrap items-end gap-3">
      <div>
        <h1 className="text-2xl font-semibold">{titre}</h1>
        <p className="text-sm text-ink-muted">{description}</p>
      </div>
      <div className="ml-auto">{children}</div>
    </div>
  )
}

const Chargement = ({ colonnes }: { colonnes: number }) => (
  <tr>
    <td colSpan={colonnes} className="py-8">
      <Loader2 className="mx-auto animate-spin text-ink-muted" />
    </td>
  </tr>
)

/* ------------------------------------------------------------------ */

type Journal = { lignes: (Record<(typeof CUMULS)[number][0], string> & { matricule: string; nom: string; statut: string })[]; totaux: Record<string, string> }
type Recap = { code: string; libelle: string; sens: string; montant: string; salaries: number }[]

/** Paie → Journal de paie (et récapitulatif par rubrique). */
export function JournalPaiePage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const { annee, setAnnee, mois, setMois } = usePeriode()
  const [vue, setVue] = useState<'journal' | 'recap'>('journal')
  const journal = useQuery({
    queryKey: ['paie', 'journal', entreprise.id, annee, mois],
    queryFn: async () => (await http.get<{ data: Journal }>('/paie/etats/journal', { params: { annee, mois } })).data.data,
  })
  const recap = useQuery({
    queryKey: ['paie', 'recap', entreprise.id, annee, mois],
    queryFn: async () => (await http.get<{ data: Recap }>('/paie/etats/recapitulatif', { params: { annee, mois } })).data.data,
    enabled: vue === 'recap',
  })
  const brouillards = journal.data?.lignes.filter((l) => l.statut !== 'valide').length ?? 0

  return (
    <div className="mx-auto max-w-7xl space-y-4">
      <Entete titre="Journal de paie" description={`${entreprise.raison_sociale} — ${MOIS[mois - 1]} ${annee}`}>
        <Exports chemin={vue === 'journal' ? '/paie/etats/journal' : '/paie/etats/recapitulatif'} params={{ annee, mois }} />
      </Entete>
      <Card className="flex flex-wrap items-end gap-3 p-4">
        <ChoixMois mois={mois} onChange={setMois} />
        <ChoixAnnee annee={annee} onChange={setAnnee} />
        <div className="ml-auto flex rounded-lg border border-line p-0.5">
          {(['journal', 'recap'] as const).map((v) => (
            <button key={v} onClick={() => setVue(v)} className={cn('rounded-md px-3 py-1.5 text-sm', vue === v ? 'bg-accent text-white' : 'text-ink-muted')}>
              {v === 'journal' ? 'Par salarié' : 'Par rubrique'}
            </button>
          ))}
        </div>
      </Card>
      {brouillards > 0 && vue === 'journal' && (
        <p className="rounded-lg bg-amber-500/10 px-3 py-2 text-sm text-amber-700 dark:text-amber-400">{brouillards} bulletin(s) au brouillard : le récapitulatif, la CNSS et l'intégration ne retiennent que les bulletins validés.</p>
      )}

      <Card className="overflow-x-auto">
        {vue === 'journal' ? (
          <table className="w-full text-sm">
            <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
              <tr>
                <th className="px-3 py-2">Salarié</th>
                {CUMULS.map(([k, l]) => (
                  <th key={k} className="px-3 py-2 text-right">
                    {l}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {journal.isPending && <Chargement colonnes={8} />}
              {journal.data?.lignes.map((l) => (
                <tr key={l.matricule} className="border-t border-line">
                  <td className="px-3 py-1.5">
                    <span className="font-mono text-xs text-ink-muted">{l.matricule}</span> {l.nom} {l.statut !== 'valide' && <Badge ton="alerte">Brouillard</Badge>}
                  </td>
                  {CUMULS.map(([k]) => (
                    <td key={k} className={cn('px-3 py-1.5 text-right', k === 'net' && 'font-semibold')}>
                      <Montant valeur={l[k]} />
                    </td>
                  ))}
                </tr>
              ))}
              {journal.data?.lignes.length === 0 && (
                <tr>
                  <td colSpan={8} className="px-3 py-8 text-center text-ink-muted">
                    Aucun bulletin ce mois-ci.
                  </td>
                </tr>
              )}
            </tbody>
            {!!journal.data?.lignes.length && (
              <tfoot>
                <tr className="border-t-2 border-ink/40 bg-surface-muted font-semibold">
                  <td className="px-3 py-2">Total</td>
                  {CUMULS.map(([k]) => (
                    <td key={k} className="px-3 py-2 text-right">
                      <Montant valeur={journal.data.totaux[k] ?? '0'} />
                    </td>
                  ))}
                </tr>
              </tfoot>
            )}
          </table>
        ) : (
          <table className="w-full text-sm">
            <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
              <tr>
                <th className="px-3 py-2">Rubrique</th>
                <th className="px-3 py-2">Sens</th>
                <th className="px-3 py-2 text-right">Salariés</th>
                <th className="px-3 py-2 text-right">Montant</th>
              </tr>
            </thead>
            <tbody>
              {recap.isPending && <Chargement colonnes={4} />}
              {recap.data?.map((r) => (
                <tr key={r.code} className={cn('border-t border-line', r.sens === 'info' && 'bg-surface-muted/60 font-medium')}>
                  <td className="px-3 py-1.5">
                    <span className="font-mono text-xs text-ink-muted">{r.code}</span> {r.libelle}
                  </td>
                  <td className="px-3 py-1.5 text-ink-muted">{{ gain: 'Gain', retenue: 'Retenue', patronal: 'Patronal', info: 'Sous-total' }[r.sens] ?? r.sens}</td>
                  <td className="px-3 py-1.5 text-right tabular">{r.salaries}</td>
                  <td className="px-3 py-1.5 text-right">
                    <Montant valeur={r.montant} />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </Card>
    </div>
  )
}

/* ------------------------------------------------------------------ */

type Cnss = { trimestre: number; mois: number[]; lignes: Record<string, string>[]; totaux: Record<string, string>; cotisations: Record<'salariale' | 'patronale' | 'accident_travail' | 'total', string> }

/** Paie → Déclaration CNSS trimestrielle. */
export function DeclarationCnssPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const { annee, setAnnee } = usePeriode()
  const [trimestre, setTrimestre] = useState(() => Math.floor(new Date().getMonth() / 3) + 1)
  const cnss = useQuery({
    queryKey: ['paie', 'cnss', entreprise.id, annee, trimestre],
    queryFn: async () => (await http.get<{ data: Cnss }>('/paie/etats/cnss', { params: { annee, trimestre } })).data.data,
  })
  const d = cnss.data

  return (
    <div className="mx-auto max-w-6xl space-y-4">
      <Entete titre="Déclaration CNSS" description="Salaires bruts déclarés par trimestre (bulletins validés) et cotisations dues.">
        <Exports chemin="/paie/etats/cnss" params={{ annee, trimestre }} />
      </Entete>
      <Card className="flex flex-wrap items-end gap-3 p-4">
        <div className="space-y-1">
          <Label htmlFor="c-trim">Trimestre</Label>
          <Select id="c-trim" value={trimestre} onChange={(e) => setTrimestre(Number(e.target.value))} className="w-44">
            {[1, 2, 3, 4].map((t) => (
              <option key={t} value={t}>
                {t}e trimestre
              </option>
            ))}
          </Select>
        </div>
        <ChoixAnnee annee={annee} onChange={setAnnee} />
      </Card>
      {d && (
        <div className="grid gap-3 sm:grid-cols-4">
          {(
            [
              ['salariale', 'Part salariale'],
              ['patronale', 'Part patronale'],
              ['accident_travail', 'Accident de travail'],
              ['total', 'Total à payer'],
            ] as const
          ).map(([k, l]) => (
            <Card key={k} className="p-3">
              <p className="text-xs text-ink-muted">{l}</p>
              <p className={cn('text-lg', k === 'total' ? 'font-semibold' : 'font-medium')}>
                <Montant valeur={d.cotisations[k]} />
              </p>
            </Card>
          ))}
        </div>
      )}
      <Card className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="px-3 py-2">Matricule CNSS</th>
              <th className="px-3 py-2">CIN</th>
              <th className="px-3 py-2">Nom et prénom</th>
              {(d?.mois ?? [1, 2, 3]).map((m, i) => (
                <th key={i} className="px-3 py-2 text-right">
                  {MOIS[m - 1]}
                </th>
              ))}
              <th className="px-3 py-2 text-right">Total</th>
            </tr>
          </thead>
          <tbody>
            {cnss.isPending && <Chargement colonnes={7} />}
            {d?.lignes.map((l, i) => (
              <tr key={i} className="border-t border-line">
                <td className={cn('px-3 py-1.5 font-mono text-xs', !l.matricule_cnss && 'text-danger')}>{l.matricule_cnss || 'à renseigner'}</td>
                <td className="px-3 py-1.5 font-mono text-xs">{l.cin}</td>
                <td className="px-3 py-1.5">{l.nom}</td>
                {['m1', 'm2', 'm3', 'total'].map((k) => (
                  <td key={k} className={cn('px-3 py-1.5 text-right', k === 'total' && 'font-semibold')}>
                    <Montant valeur={l[k] ?? '0'} masquerZero />
                  </td>
                ))}
              </tr>
            ))}
            {d?.lignes.length === 0 && (
              <tr>
                <td colSpan={7} className="px-3 py-8 text-center text-ink-muted">
                  Aucun bulletin validé sur ce trimestre.
                </td>
              </tr>
            )}
          </tbody>
          {!!d?.lignes.length && (
            <tfoot>
              <tr className="border-t-2 border-ink/40 bg-surface-muted font-semibold">
                <td colSpan={3} className="px-3 py-2">
                  Total
                </td>
                {['m1', 'm2', 'm3', 'total'].map((k) => (
                  <td key={k} className="px-3 py-2 text-right">
                    <Montant valeur={d.totaux[k] ?? '0'} />
                  </td>
                ))}
              </tr>
            </tfoot>
          )}
        </table>
      </Card>
      <p className="text-xs text-ink-muted">Le fichier de télédéclaration au format officiel de la CNSS sera ajouté une fois son gabarit confirmé ; l'export Excel reprend les mêmes données.</p>
    </div>
  )
}

/* ------------------------------------------------------------------ */

type Virement = { virements: Record<string, string>[]; autres: Record<string, string>[]; total_virements: string; rib_manquants: number }

/** Paie → Ordre de virement des salaires du mois. */
export function OrdreVirementPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const { annee, setAnnee, mois, setMois } = usePeriode()
  const v = useQuery({
    queryKey: ['paie', 'virement', entreprise.id, annee, mois],
    queryFn: async () => (await http.get<{ data: Virement }>('/paie/etats/virement', { params: { annee, mois } })).data.data,
  })
  const d = v.data

  return (
    <div className="mx-auto max-w-5xl space-y-4">
      <Entete titre="Ordre de virement" description={`Salaires nets de ${MOIS[mois - 1]?.toLowerCase()} ${annee} (bulletins validés), à transmettre à la banque.`}>
        <Exports chemin="/paie/etats/virement" params={{ annee, mois }} />
      </Entete>
      <Card className="flex flex-wrap items-end gap-3 p-4">
        <ChoixMois mois={mois} onChange={setMois} />
        <ChoixAnnee annee={annee} onChange={setAnnee} />
        {d && (
          <div className="ml-auto text-right">
            <p className="text-xs text-ink-muted">Total des virements</p>
            <p className="text-xl font-semibold">
              <Montant valeur={d.total_virements} />
            </p>
          </div>
        )}
      </Card>
      {!!d?.rib_manquants && <p className="rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger">{d.rib_manquants} salarié(s) payé(s) par virement sans RIB : complétez leur fiche.</p>}
      <Card className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="px-3 py-2">Bénéficiaire</th>
              <th className="px-3 py-2">Banque</th>
              <th className="px-3 py-2">RIB</th>
              <th className="px-3 py-2 text-right">Montant</th>
            </tr>
          </thead>
          <tbody>
            {v.isPending && <Chargement colonnes={4} />}
            {d?.virements.map((l) => (
              <tr key={l.matricule} className="border-t border-line">
                <td className="px-3 py-1.5">
                  <span className="font-mono text-xs text-ink-muted">{l.matricule}</span> {l.nom}
                </td>
                <td className="px-3 py-1.5">{l.banque || '—'}</td>
                <td className={cn('px-3 py-1.5 font-mono text-xs', !l.rib && 'text-danger')}>{l.rib || 'RIB manquant'}</td>
                <td className="px-3 py-1.5 text-right font-medium">
                  <Montant valeur={l.net ?? '0'} />
                </td>
              </tr>
            ))}
            {d?.virements.length === 0 && (
              <tr>
                <td colSpan={4} className="px-3 py-8 text-center text-ink-muted">
                  Aucun salaire à virer ce mois-ci.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </Card>
      {!!d?.autres.length && (
        <Card className="p-3 text-sm">
          <p className="mb-1 font-medium">Payés autrement (chèque, espèces)</p>
          {d.autres.map((l) => (
            <p key={l.matricule} className="text-ink-muted">
              {l.nom} — <Montant valeur={l.net ?? '0'} /> ({l.mode})
            </p>
          ))}
        </Card>
      )}
    </div>
  )
}

/* ------------------------------------------------------------------ */

type SalarieLigne = { id: number; matricule: string; nom: string; prenom: string; date_sortie: string | null }

/** Paie → Attestation de salaire / Certificat IRPP : document annuel par salarié. */
export function DocumentsSalariesPage({ type }: { type: 'attestation' | 'certificat' }) {
  const entreprise = useContextStore((s) => s.entreprise)!
  const { annee, setAnnee } = usePeriode()
  const salaries = useQuery({
    queryKey: ['paie', 'salaries-liste', entreprise.id],
    queryFn: async () => (await http.get<{ data: SalarieLigne[] }>('/paie/salaries', { params: { per_page: 500, sort: 'matricule' } })).data.data,
  })
  const titre = type === 'certificat' ? 'Certificat de retenue IRPP' : 'Attestation de salaire'

  return (
    <div className="mx-auto max-w-4xl space-y-4">
      <Entete
        titre={titre}
        description={
          type === 'certificat'
            ? "Cumuls annuels des bulletins validés : revenu brut, net imposable, IRPP et CSS retenus, à remettre au salarié."
            : "Attestation des rémunérations de l'année, établie à partir des bulletins validés."
        }
      />
      <Card className="flex flex-wrap items-end gap-3 p-4">
        <ChoixAnnee annee={annee} onChange={setAnnee} />
      </Card>
      <Card className="overflow-hidden">
        <table className="w-full text-sm">
          <tbody>
            {salaries.isPending && <Chargement colonnes={2} />}
            {salaries.data?.map((s) => (
              <tr key={s.id} className="border-t border-line first:border-0">
                <td className="px-4 py-2">
                  <span className="font-mono text-xs text-ink-muted">{s.matricule}</span> {s.nom} {s.prenom}
                  {s.date_sortie && <Badge className="ml-2">sorti(e)</Badge>}
                </td>
                <td className="px-4 py-2 text-right">
                  <Button variant="outline" size="sm" onClick={() => void telechargerEtat(`/paie/etats/salaries/${s.id}/${type}`, { annee }, 'pdf')}>
                    <FileDown /> {type === 'certificat' ? 'Certificat' : 'Attestation'} {annee}
                  </Button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>
    </div>
  )
}
