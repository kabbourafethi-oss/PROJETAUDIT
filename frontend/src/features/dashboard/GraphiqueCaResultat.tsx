import { useState } from 'react'
import { Bar, BarChart, CartesianGrid, ReferenceLine, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { Montant } from '@/components/money/Montant'
import { formatMontant } from '@/lib/money'
import { cn } from '@/lib/utils'
import { moisCourt, type CaResultat } from './api'

type Mesure = 'ca' | 'resultat'

/** Axe : valeurs rondes, compactes au-delà de 10 000 (10 k, 250 k, 1,2 M). */
function tickCompact(v: number): string {
  const abs = Math.abs(v)
  if (abs >= 1_000_000) return `${(v / 1_000_000).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} M`
  if (abs >= 10_000) return `${Math.round(v / 1000).toLocaleString('fr-FR')} k`
  return v.toLocaleString('fr-FR')
}

/**
 * Chiffre d'affaires ou résultat mensuel, exercice N comparé à N−1.
 * Une seule mesure à la fois (une seule échelle), colonnes groupées, légende + infobulle + tableau.
 * Les montants restent des chaînes exactes ; la conversion en nombre ne sert qu'au tracé.
 */
export function GraphiqueCaResultat({ donnees }: { donnees: CaResultat }) {
  const [mesure, setMesure] = useState<Mesure>('ca')
  const [tableau, setTableau] = useState(false)
  const avecN1 = donnees.exercice_precedent !== null

  const points = donnees.mois.map((m) => ({
    mois: moisCourt(m.mois),
    n: Number(m[mesure]),
    n1: m[`${mesure}_n1`] !== null ? Number(m[`${mesure}_n1`]) : null,
    brut: m,
  }))

  const totalN = donnees.totaux[mesure]
  const totalN1 = donnees.totaux[`${mesure}_n1`]

  return (
    <div className="flex h-full flex-col gap-3">
      <div className="flex flex-wrap items-center gap-3">
        <div className="flex rounded-lg border border-line p-0.5 text-xs" role="tablist" aria-label="Mesure">
          {(['ca', 'resultat'] as const).map((m) => (
            <button key={m} type="button" role="tab" aria-selected={mesure === m} onClick={() => setMesure(m)} className={cn('rounded-md px-2.5 py-1', mesure === m ? 'bg-accent text-white' : 'text-ink-muted hover:text-ink')}>
              {m === 'ca' ? "Chiffre d'affaires" : 'Résultat'}
            </button>
          ))}
        </div>
        {/* Légende : identité portée par la pastille, texte en encre normale */}
        <div className="flex items-center gap-4 text-xs text-ink-muted">
          <span className="flex items-center gap-1.5">
            <span className="size-2.5 rounded-sm bg-serie-1" aria-hidden /> {donnees.exercice}
            <strong className="text-ink">{formatMontant(totalN)}</strong>
          </span>
          {avecN1 && (
            <span className="flex items-center gap-1.5">
              <span className="size-2.5 rounded-sm bg-serie-2" aria-hidden /> {donnees.exercice_precedent}
              <strong className="text-ink">{totalN1 ? formatMontant(totalN1) : '—'}</strong>
            </span>
          )}
        </div>
        <button type="button" onClick={() => setTableau((t) => !t)} className="ml-auto text-xs text-accent hover:underline">
          {tableau ? 'Voir le graphique' : 'Voir le tableau'}
        </button>
      </div>

      {tableau ? (
        <div className="min-h-0 flex-1 overflow-auto">
          <table className="w-full text-sm">
            <thead className="text-left text-xs uppercase text-ink-muted">
              <tr>
                <th className="py-1">Mois</th>
                <th className="py-1 text-right">{donnees.exercice}</th>
                {avecN1 && <th className="py-1 text-right">{donnees.exercice_precedent}</th>}
              </tr>
            </thead>
            <tbody>
              {donnees.mois.map((m) => (
                <tr key={m.mois} className="border-t border-line">
                  <td className="py-1 capitalize">{moisCourt(m.mois)}</td>
                  <td className="py-1 text-right"><Montant valeur={m[mesure]} /></td>
                  {avecN1 && <td className="py-1 text-right"><Montant valeur={m[`${mesure}_n1`]} /></td>}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : (
        <div className="min-h-0 flex-1" role="img" aria-label={`${mesure === 'ca' ? "Chiffre d'affaires" : 'Résultat'} mensuel ${donnees.exercice}${avecN1 ? ` comparé à ${donnees.exercice_precedent}` : ''}`}>
          <ResponsiveContainer width="100%" height="100%">
            <BarChart data={points} barGap={2} barCategoryGap="22%" margin={{ top: 8, right: 8, bottom: 0, left: 0 }}>
              <CartesianGrid vertical={false} stroke="var(--grille)" strokeWidth={1} />
              <XAxis dataKey="mois" tickLine={false} axisLine={{ stroke: 'var(--line)' }} tick={{ fill: 'var(--ink-muted)', fontSize: 11 }} />
              <YAxis tickFormatter={tickCompact} tickLine={false} axisLine={false} width={52} tick={{ fill: 'var(--ink-muted)', fontSize: 11 }} />
              {mesure === 'resultat' && <ReferenceLine y={0} stroke="var(--ink-muted)" strokeWidth={1} />}
              <Tooltip cursor={{ fill: 'var(--surface-muted)' }} content={<Infobulle n={donnees.exercice} n1={donnees.exercice_precedent} mesure={mesure} />} />
              <Bar dataKey="n" name={donnees.exercice} fill="var(--serie-1)" radius={[4, 4, 0, 0]} maxBarSize={18} isAnimationActive={false} />
              {avecN1 && <Bar dataKey="n1" name={donnees.exercice_precedent ?? ''} fill="var(--serie-2)" radius={[4, 4, 0, 0]} maxBarSize={18} isAnimationActive={false} />}
            </BarChart>
          </ResponsiveContainer>
        </div>
      )}
    </div>
  )
}

type InfobulleProps = {
  active?: boolean
  payload?: { payload: { mois: string; brut: CaResultat['mois'][number] } }[]
  n: string
  n1: string | null
  mesure: Mesure
}

/** Infobulle : valeurs exactes (chaînes de l'API), pas les nombres arrondis du tracé. */
function Infobulle({ active, payload, n, n1, mesure }: InfobulleProps) {
  const p = payload?.[0]?.payload
  if (!active || !p) return null
  return (
    <div className="rounded-lg border border-line bg-surface px-3 py-2 text-xs shadow-lg">
      <p className="mb-1 font-medium capitalize">{p.mois}</p>
      <p className="flex items-center gap-1.5">
        <span className="size-2 rounded-sm bg-serie-1" aria-hidden /> {n} : <strong><Montant valeur={p.brut[mesure]} /></strong>
      </p>
      {n1 && (
        <p className="flex items-center gap-1.5">
          <span className="size-2 rounded-sm bg-serie-2" aria-hidden /> {n1} : <strong><Montant valeur={p.brut[`${mesure}_n1`]} /></strong>
        </p>
      )}
    </div>
  )
}
