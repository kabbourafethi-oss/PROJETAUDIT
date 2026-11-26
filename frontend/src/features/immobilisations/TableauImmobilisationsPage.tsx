import { useQuery } from '@tanstack/react-query'
import { FileDown, FileSpreadsheet, Loader2 } from 'lucide-react'
import { Fragment } from 'react'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Badge } from '@/components/ui/select'
import { telechargerEtat } from '@/lib/export'
import { http } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'
import { fr } from '../comptabilite/api'

type Valeurs = { valeur_origine: string; anterieurs: string; dotation: string; cumul: string; vnc: string; comptabilise: string; sorties: string }
type Tableau = {
  exercice: string
  familles: { id: number; code: string; libelle: string; totaux: Valeurs; lignes: (Valeurs & { id: number; code: string; libelle: string; date_mise_en_service: string; methode: string; duree_annees: number; date_cession: string | null })[] }[]
  totaux: Valeurs
}

const COLONNES: [keyof Valeurs, string][] = [
  ['valeur_origine', "Valeur d'origine"],
  ['anterieurs', 'Amort. antérieurs'],
  ['dotation', "Dotation de l'exercice"],
  ['cumul', 'Amort. cumulés'],
  ['vnc', 'VNC'],
  ['comptabilise', 'Dotation comptabilisée'],
]

/** Tableau des immobilisations et des amortissements de l'exercice, par famille. */
export function TableauImmobilisationsPage() {
  const exercice = useContextStore((s) => s.exercice)!
  const entreprise = useContextStore((s) => s.entreprise)!
  const tableau = useQuery({
    queryKey: ['immobilisations', 'tableau', entreprise.id, exercice.id],
    queryFn: async () => (await http.get<{ data: Tableau }>('/immobilisations-tableau')).data.data,
  })
  const t = tableau.data

  return (
    <div className="mx-auto max-w-[1400px] space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Tableau des immobilisations et des amortissements</h1>
          <p className="text-sm text-ink-muted">
            {entreprise.raison_sociale} — exercice {exercice.code}
          </p>
        </div>
        <div className="ml-auto flex gap-2">
          <Button variant="outline" onClick={() => void telechargerEtat('/immobilisations-tableau', {}, 'xlsx')}>
            <FileSpreadsheet /> Excel
          </Button>
          <Button variant="outline" onClick={() => void telechargerEtat('/immobilisations-tableau', {}, 'pdf')}>
            <FileDown /> PDF
          </Button>
        </div>
      </div>

      {t && t.totaux.comptabilise !== t.totaux.dotation && (
        <p className="rounded-lg bg-amber-500/10 px-3 py-2 text-sm text-amber-700 dark:text-amber-400">
          Dotations de l'exercice non entièrement comptabilisées : <Montant valeur={t.totaux.comptabilise} /> passées sur <Montant valeur={t.totaux.dotation} />.
        </p>
      )}

      <Card className="overflow-x-auto">
        {!t ? (
          <Loader2 className="mx-auto my-8 animate-spin text-ink-muted" />
        ) : (
          <table className="w-full text-sm">
            <thead className="bg-surface-muted text-xs uppercase tracking-wide text-ink-muted">
              <tr>
                <th className="px-3 py-2 text-left">Immobilisation</th>
                <th className="px-3 py-2 text-left">Mise en service</th>
                {COLONNES.map(([, l]) => (
                  <th key={l} className="px-3 py-2 text-right">
                    {l}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {t.familles.map((f) => (
                <Fragment key={f.id}>
                  <tr className="border-t border-line bg-surface-muted/50">
                    <td colSpan={2 + COLONNES.length} className="px-3 py-1.5 font-semibold">
                      {f.libelle}
                    </td>
                  </tr>
                  {f.lignes.map((l) => (
                    <tr key={l.id} className="border-t border-line">
                      <td className="px-3 py-1.5">
                        <span className="font-mono">{l.code}</span> {l.libelle}
                        {l.date_cession && (
                          <Badge className="ml-2" ton="alerte">
                            cédée {fr(l.date_cession)}
                          </Badge>
                        )}
                      </td>
                      <td className="px-3 py-1.5 tabular text-ink-muted">{fr(l.date_mise_en_service)}</td>
                      {COLONNES.map(([k]) => (
                        <td key={k} className="px-3 py-1.5 text-right">
                          <Montant valeur={l[k]} />
                        </td>
                      ))}
                    </tr>
                  ))}
                  <tr className="border-t border-line font-semibold">
                    <td colSpan={2} className="px-3 py-1.5">
                      Total {f.libelle}
                    </td>
                    {COLONNES.map(([k]) => (
                      <td key={k} className="px-3 py-1.5 text-right">
                        <Montant valeur={f.totaux[k]} />
                      </td>
                    ))}
                  </tr>
                </Fragment>
              ))}
              {t.familles.length === 0 && (
                <tr>
                  <td colSpan={2 + COLONNES.length} className="px-3 py-10 text-center text-ink-muted">
                    Aucune immobilisation sur l'exercice.
                  </td>
                </tr>
              )}
            </tbody>
            <tfoot>
              <tr className="border-t-2 border-ink/40 bg-surface-muted font-semibold">
                <td colSpan={2} className="px-3 py-2">
                  Total général
                </td>
                {COLONNES.map(([k]) => (
                  <td key={k} className="px-3 py-2 text-right">
                    <Montant valeur={t.totaux[k]} />
                  </td>
                ))}
              </tr>
            </tfoot>
          </table>
        )}
      </Card>
    </div>
  )
}
