import { useQuery } from '@tanstack/react-query'
import { CheckCircle2, FileDown, FileSpreadsheet, Loader2, XCircle } from 'lucide-react'
import { useState } from 'react'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { telechargerEtat } from '@/lib/export'
import { http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'

type LigneEtat = { code: string; libelle: string; niveau: number; type: string; gras: boolean; note: string | null; n: string | null; n1: string | null }
type Etat = { exercice: string; exercice_precedent: string | null; lignes: LigneEtat[]; controle?: { variation: string; ecart: string } }
type Bilan = { actif: Etat; passif: Etat; controle: { total_actif: string | null; total_passif: string | null; equilibre: boolean } }

const TITRES = { bilan: 'Bilan', resultat: 'État de résultat', flux: 'État des flux de trésorerie' } as const

/**
 * États financiers SCE (bilan, état de résultat, flux de trésorerie) du dossier ouvert,
 * colonnes N et N−1, avec contrôle de cohérence et export PDF / Excel.
 */
export function EtatFinancierPage({ type }: { type: keyof typeof TITRES }) {
  const entreprise = useContextStore((s) => s.entreprise)!
  const exercice = useContextStore((s) => s.exercice)!
  const [modeleFlux, setModeleFlux] = useState<'autorise' | 'reference'>('autorise')
  const chemin = `/etats-financiers/${type}`
  const params = type === 'flux' ? { modele: modeleFlux } : {}

  const etat = useQuery({
    queryKey: ['etats-financiers', type, entreprise.id, exercice.id, modeleFlux],
    queryFn: async () => (await http.get<{ data: Bilan | Etat }>(chemin, { params })).data.data,
  })

  const controle = (() => {
    if (!etat.data) return null
    if (type === 'bilan') {
      const c = (etat.data as Bilan).controle
      return { ok: c.equilibre, texte: c.equilibre ? 'Bilan équilibré' : `Bilan déséquilibré : actif ${c.total_actif} ≠ passif ${c.total_passif}` }
    }
    if (type === 'flux') {
      const c = (etat.data as Etat).controle!
      const ok = Number(c.ecart) === 0
      return { ok, texte: ok ? 'Variation de trésorerie conciliée' : `Écart de conciliation : ${c.ecart}` }
    }
    return null
  })()

  return (
    <div className="mx-auto max-w-5xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">{TITRES[type]}</h1>
          <p className="text-sm text-ink-muted">
            {entreprise.raison_sociale} — exercice clos le {exercice.date_fin.split('-').reverse().join('/')} · montants en dinars
          </p>
        </div>
        <div className="ml-auto flex flex-wrap items-center gap-2">
          {type === 'flux' && (
            <div className="flex rounded-lg border border-line bg-surface p-0.5 text-sm" role="tablist" aria-label="Modèle">
              {(['autorise', 'reference'] as const).map((m) => (
                <button key={m} type="button" role="tab" aria-selected={modeleFlux === m} onClick={() => setModeleFlux(m)} className={cn('rounded-md px-3 py-1.5', modeleFlux === m ? 'bg-accent text-white' : 'text-ink-muted hover:text-ink')}>
                  {m === 'autorise' ? 'Modèle autorisé (indirect)' : 'Modèle de référence (direct)'}
                </button>
              ))}
            </div>
          )}
          <Button variant="outline" onClick={() => void telechargerEtat(chemin, params, 'xlsx')}>
            <FileSpreadsheet /> Excel
          </Button>
          <Button variant="outline" onClick={() => void telechargerEtat(chemin, params, 'pdf')}>
            <FileDown /> PDF
          </Button>
        </div>
      </div>

      {controle && (
        <p className={cn('flex items-center gap-1.5 text-sm font-medium', controle.ok ? 'text-emerald-600 dark:text-emerald-400' : 'text-danger')}>
          {controle.ok ? <CheckCircle2 className="size-4" /> : <XCircle className="size-4" />}
          {controle.texte}
        </p>
      )}

      {etat.isPending && (
        <Card className="flex h-40 items-center justify-center text-ink-muted">
          <Loader2 className="animate-spin" />
        </Card>
      )}
      {etat.isError && <p className="rounded-lg bg-danger/10 px-4 py-3 text-sm text-danger">{messageErreur(etat.error)}</p>}

      {etat.data &&
        (type === 'bilan' ? (
          <>
            <TableEtat titre="Actifs" etat={(etat.data as Bilan).actif} />
            <TableEtat titre="Capitaux propres et passifs" etat={(etat.data as Bilan).passif} />
          </>
        ) : (
          <TableEtat etat={etat.data as Etat} />
        ))}
    </div>
  )
}

function TableEtat({ etat, titre }: { etat: Etat; titre?: string }) {
  return (
    <Card className="overflow-hidden">
      {titre && <p className="border-b border-line px-4 py-2.5 font-semibold">{titre}</p>}
      <table className="w-full text-sm">
        <thead className="bg-surface-muted text-xs uppercase tracking-wide text-ink-muted">
          <tr>
            <th className="px-4 py-2 text-left">Rubriques</th>
            <th className="w-16 px-2 py-2 text-center">Notes</th>
            <th className="w-40 px-4 py-2 text-right">{etat.exercice}</th>
            <th className="w-40 px-4 py-2 text-right">{etat.exercice_precedent ?? '—'}</th>
          </tr>
        </thead>
        <tbody>
          {etat.lignes.map((l) => (
            <tr
              key={l.code}
              className={cn(
                'border-t border-line',
                l.niveau === 0 && 'bg-surface-muted/60 uppercase tracking-wide',
                l.gras && 'font-semibold',
                l.type === 'total' && l.niveau === 0 && 'border-t-2 border-ink/40',
              )}
            >
              <td className={cn('px-4 py-1.5', l.niveau === 1 && 'pl-7', l.niveau === 2 && 'pl-10')}>{l.libelle}</td>
              <td className="px-2 py-1.5 text-center text-ink-muted">{l.note}</td>
              <td className="px-4 py-1.5 text-right">{l.type !== 'titre' && <Montant valeur={l.n} />}</td>
              <td className="px-4 py-1.5 text-right text-ink-muted">{l.type !== 'titre' && <Montant valeur={l.n1} />}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </Card>
  )
}
