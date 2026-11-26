import { Loader2 } from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Montant } from '@/components/money/Montant'
import { Card } from '@/components/ui/card'
import { BarreFiltres, EnTeteEtat } from './commun'
import { filtresParDefaut, useEtat } from './donnees'

type Ligne = { journal_id: number; journal: string; libelle: string; mois: string; pieces: number; debit: string; credit: string }

const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
const libelleMois = (m: string) => `${MOIS[Number(m.slice(5, 7)) - 1]} ${m.slice(0, 4)}`

/** Journal centralisateur : totaux par journal et par mois. Clic → pièces du journal dans la saisie. */
export function JournauxPage() {
  const navigate = useNavigate()
  const [filtres, setFiltres] = useState(filtresParDefaut)
  const etat = useEtat<{ lignes: Ligne[]; totaux: { debit: string; credit: string } }>('/etats/journaux', filtres)

  const parJournal = new Map<string, Ligne[]>()
  for (const l of etat.data?.lignes ?? []) parJournal.set(l.journal, [...(parJournal.get(l.journal) ?? []), l])

  return (
    <div className="mx-auto max-w-5xl space-y-4">
      <EnTeteEtat titre="Journal centralisateur" />
      <BarreFiltres valeurs={filtres} onAppliquer={setFiltres} chemin="/etats/journaux" plageComptes={false} />

      <Card className="overflow-x-auto">
        {etat.isPending ? (
          <div className="flex h-40 items-center justify-center text-ink-muted">
            <Loader2 className="animate-spin" />
          </div>
        ) : (
          <table className="w-full text-sm">
            <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
              <tr>
                <th className="px-3 py-2">Journal</th>
                <th className="px-3 py-2">Mois</th>
                <th className="px-3 py-2 text-right">Pièces</th>
                <th className="px-3 py-2 text-right">Débit</th>
                <th className="px-3 py-2 text-right">Crédit</th>
              </tr>
            </thead>
            <tbody>
              {[...parJournal.entries()].map(([code, lignes]) => (
                <BlocJournal key={code} lignes={lignes} onOuvrir={() => navigate('/comptabilite/saisie')} />
              ))}
            </tbody>
            {etat.data && (
              <tfoot>
                <tr className="border-t-2 border-ink/40 bg-surface-muted font-semibold">
                  <td colSpan={3} className="px-3 py-2.5">
                    Total général
                  </td>
                  <td className="px-3 py-2.5 text-right">
                    <Montant valeur={etat.data.totaux.debit} />
                  </td>
                  <td className="px-3 py-2.5 text-right">
                    <Montant valeur={etat.data.totaux.credit} />
                  </td>
                </tr>
              </tfoot>
            )}
          </table>
        )}
      </Card>
    </div>
  )
}

function BlocJournal({ lignes, onOuvrir }: { lignes: Ligne[]; onOuvrir: () => void }) {
  const premiere = lignes[0]!
  return (
    <>
      <tr className="border-t border-line bg-surface-muted/50">
        <td colSpan={5} className="px-3 py-1.5 font-semibold">
          <span className="font-mono">{premiere.journal}</span> — {premiere.libelle}
        </td>
      </tr>
      {lignes.map((l) => (
        <tr key={l.mois} className="cursor-pointer border-t border-line hover:bg-surface-muted/60" onClick={onOuvrir}>
          <td />
          <td className="px-3 py-1.5 capitalize">{libelleMois(l.mois)}</td>
          <td className="px-3 py-1.5 text-right tabular">{l.pieces}</td>
          <td className="px-3 py-1.5 text-right">
            <Montant valeur={l.debit} />
          </td>
          <td className="px-3 py-1.5 text-right">
            <Montant valeur={l.credit} />
          </td>
        </tr>
      ))}
    </>
  )
}
