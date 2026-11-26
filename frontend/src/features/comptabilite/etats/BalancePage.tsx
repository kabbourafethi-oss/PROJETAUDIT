import { CheckCircle2, Loader2, XCircle } from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Montant } from '@/components/money/Montant'
import { Card } from '@/components/ui/card'
import { Label } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { cn } from '@/lib/utils'
import { BarreFiltres, EnTeteEtat } from './commun'
import { filtresParDefaut, useEtat, type FiltresBase } from './donnees'

type FiltresBalance = FiltresBase & { type: 'generale' | 'auxiliaire'; colonnes: '4' | '6' | '8' }
type Ligne = { id: number; numero: string; libelle: string; classe: number; compte: string | null } & Record<CleMontant, string>
type CleMontant = 'ouv_d' | 'ouv_c' | 'mvt_d' | 'mvt_c' | 'cum_d' | 'cum_c' | 'solde_d' | 'solde_c'
type Resultat = { lignes: Ligne[]; totaux: Record<CleMontant, string>; equilibree: boolean }

const GROUPES: { cles: [CleMontant, CleMontant]; titre: string; min: number }[] = [
  { cles: ['ouv_d', 'ouv_c'], titre: 'Ouverture', min: 8 },
  { cles: ['mvt_d', 'mvt_c'], titre: 'Mouvements', min: 4 },
  { cles: ['cum_d', 'cum_c'], titre: 'Cumuls', min: 6 },
  { cles: ['solde_d', 'solde_c'], titre: 'Soldes', min: 4 },
]

const LIBELLES_CLASSES: Record<number, string> = {
  1: 'Capitaux propres et passifs non courants',
  2: 'Actifs non courants',
  3: 'Stocks',
  4: 'Comptes de tiers',
  5: 'Comptes financiers',
  6: 'Charges',
  7: 'Produits',
}

/** Balance générale ou auxiliaire, 4 / 6 / 8 colonnes, avec sous-totaux par classe. */
export function BalancePage() {
  const navigate = useNavigate()
  const [filtres, setFiltres] = useState<FiltresBalance>(() => ({ ...filtresParDefaut(), type: 'generale', colonnes: '6' }))
  const balance = useEtat<Resultat>('/etats/balance', filtres)
  const groupes = GROUPES.filter((g) => Number(filtres.colonnes) >= g.min)

  // Lignes regroupées par classe (intertitres)
  const parClasse = new Map<number, Ligne[]>()
  for (const l of balance.data?.lignes ?? []) parClasse.set(l.classe, [...(parClasse.get(l.classe) ?? []), l])

  return (
    <div className="mx-auto max-w-[1400px] space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <EnTeteEtat titre={filtres.type === 'auxiliaire' ? 'Balance auxiliaire' : 'Balance générale'} />
        {balance.data && (
          <span className={cn('ml-auto flex items-center gap-1.5 text-sm font-medium', balance.data.equilibree ? 'text-emerald-600 dark:text-emerald-400' : 'text-danger')}>
            {balance.data.equilibree ? <CheckCircle2 className="size-4" /> : <XCircle className="size-4" />}
            {balance.data.equilibree ? 'Balance équilibrée' : 'Balance déséquilibrée'}
          </span>
        )}
      </div>

      <BarreFiltres valeurs={filtres} onAppliquer={setFiltres} chemin="/etats/balance">
        {(f, maj) => (
          <>
            <div className="space-y-1">
              <Label htmlFor="f-type">Type</Label>
              <Select id="f-type" value={f.type} onChange={(e) => maj({ type: e.target.value as FiltresBalance['type'] })} className="w-40">
                <option value="generale">Générale</option>
                <option value="auxiliaire">Auxiliaire (tiers)</option>
              </Select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="f-col">Colonnes</Label>
              <Select id="f-col" value={f.colonnes} onChange={(e) => maj({ colonnes: e.target.value as FiltresBalance['colonnes'] })} className="w-28">
                <option value="4">4</option>
                <option value="6">6</option>
                <option value="8">8</option>
              </Select>
            </div>
          </>
        )}
      </BarreFiltres>

      <Card className="overflow-x-auto">
        {balance.isPending ? (
          <div className="flex h-40 items-center justify-center text-ink-muted">
            <Loader2 className="animate-spin" />
          </div>
        ) : (
          <table className="w-full text-sm">
            <thead className="bg-surface-muted text-xs uppercase tracking-wide text-ink-muted">
              <tr>
                <th rowSpan={2} className="px-3 py-2 text-left">
                  {filtres.type === 'auxiliaire' ? 'Tiers' : 'Compte'}
                </th>
                <th rowSpan={2} className="px-3 py-2 text-left">
                  Libellé
                </th>
                {groupes.map((g) => (
                  <th key={g.titre} colSpan={2} className="border-l border-line px-3 pt-2 text-center">
                    {g.titre}
                  </th>
                ))}
              </tr>
              <tr>
                {groupes.map((g) => (
                  <th key={g.titre} colSpan={2} className="border-l border-line p-0">
                    <div className="grid grid-cols-2">
                      <span className="px-3 pb-2 text-right">Débit</span>
                      <span className="px-3 pb-2 text-right">Crédit</span>
                    </div>
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {[...parClasse.entries()].map(([classe, lignes]) => (
                <BlocClasse
                  key={classe}
                  classe={classe}
                  lignes={lignes}
                  groupes={groupes}
                  auxiliaire={filtres.type === 'auxiliaire'}
                  onOuvrir={(l) =>
                    navigate(`/comptabilite/etats/interrogation?compte_id=${filtres.type === 'auxiliaire' ? '' : l.id}&du=${filtres.du}&au=${filtres.au}`)
                  }
                />
              ))}
              {balance.data?.lignes.length === 0 && (
                <tr>
                  <td colSpan={2 + groupes.length * 2} className="px-3 py-10 text-center text-ink-muted">
                    Aucun mouvement sur la période.
                  </td>
                </tr>
              )}
            </tbody>
            {balance.data && (
              <tfoot>
                <tr className="border-t-2 border-ink/40 bg-surface-muted font-semibold">
                  <td colSpan={2} className="px-3 py-2.5">
                    Total général
                  </td>
                  {groupes.flatMap((g) =>
                    g.cles.map((c) => (
                      <td key={c} className="border-l border-line px-3 py-2.5 text-right">
                        <Montant valeur={balance.data.totaux[c]} />
                      </td>
                    )),
                  )}
                </tr>
              </tfoot>
            )}
          </table>
        )}
      </Card>
    </div>
  )
}

function BlocClasse({ classe, lignes, groupes, auxiliaire, onOuvrir }: {
  classe: number
  lignes: Ligne[]
  groupes: typeof GROUPES
  auxiliaire: boolean
  onOuvrir: (l: Ligne) => void
}) {
  return (
    <>
      <tr className="border-t border-line bg-surface-muted/50">
        <td colSpan={2 + groupes.length * 2} className="px-3 py-1.5 text-xs font-semibold uppercase tracking-wide text-ink-muted">
          Classe {classe} — {LIBELLES_CLASSES[classe] ?? ''}
        </td>
      </tr>
      {lignes.map((l) => (
        <tr key={`${l.compte ?? ''}-${l.id}`} className={cn('border-t border-line hover:bg-surface-muted/60', !auxiliaire && 'cursor-pointer')} onClick={() => !auxiliaire && onOuvrir(l)}>
          <td className="px-3 py-1.5 font-mono">
            {l.numero}
            {auxiliaire && <span className="ml-2 text-xs text-ink-muted">{l.compte}</span>}
          </td>
          <td className="max-w-72 truncate px-3 py-1.5">{l.libelle}</td>
          {groupes.flatMap((g) =>
            g.cles.map((c) => (
              <td key={c} className="border-l border-line px-3 py-1.5 text-right">
                <Montant valeur={l[c]} masquerZero />
              </td>
            )),
          )}
        </tr>
      ))}
    </>
  )
}
