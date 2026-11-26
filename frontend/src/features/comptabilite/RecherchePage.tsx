import { useQuery } from '@tanstack/react-query'
import { ChevronLeft, ChevronRight, Loader2, RotateCcw, Search } from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { nettoyer } from '@/lib/export'
import { http, type Paginated } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'
import { fr, useComptes, useJournaux, useTiers } from './api'

type Resultat = {
  id: number
  ecriture_id: number
  date: string
  exercice: string
  journal: string
  numero_piece: number
  reference: string | null
  libelle: string
  compte: string
  compte_libelle: string
  tiers: string | null
  debit: string
  credit: string
  statut: string
}

const VIDE = { montant: '', montant_min: '', montant_max: '', libelle: '', compte_id: '', tiers_id: '', journal_id: '', du: '', au: '', piece: '', reference: '', statut: '', tous_exercices: false }
type Criteres = typeof VIDE

/** Recherche multicritère des lignes d'écriture (montant exact ou plage, libellé, compte, tiers, journal, dates, pièce). */
export function RecherchePage() {
  const navigate = useNavigate()
  const entreprise = useContextStore((s) => s.entreprise?.id)
  const exercice = useContextStore((s) => s.exercice?.id)
  const comptes = useComptes()
  const tiers = useTiers()
  const journaux = useJournaux()
  const [saisie, setSaisie] = useState<Criteres>(VIDE)
  const [criteres, setCriteres] = useState<Criteres | null>(null)
  const [page, setPage] = useState(1)

  const resultats = useQuery({
    queryKey: ['recherche-ecritures', entreprise, exercice, criteres, page],
    queryFn: async () => (await http.get<Paginated<Resultat>>('/ecritures/recherche', { params: { ...nettoyer(criteres ?? {}), page, per_page: 50 } })).data,
    enabled: criteres !== null,
  })

  const champ = (nom: keyof Criteres, libelle: string, props: React.ComponentProps<'input'> = {}) => (
    <div className="space-y-1">
      <Label htmlFor={`r-${nom}`}>{libelle}</Label>
      <Input id={`r-${nom}`} value={saisie[nom] as string} onChange={(e) => setSaisie((s) => ({ ...s, [nom]: e.target.value }))} {...props} />
    </div>
  )

  const liste = (nom: 'compte_id' | 'tiers_id' | 'journal_id' | 'statut', libelle: string, options: { v: string; l: string }[]) => (
    <div className="space-y-1">
      <Label htmlFor={`r-${nom}`}>{libelle}</Label>
      <Select id={`r-${nom}`} value={saisie[nom]} onChange={(e) => setSaisie((s) => ({ ...s, [nom]: e.target.value }))}>
        <option value="">Tous</option>
        {options.map((o) => (
          <option key={o.v} value={o.v}>
            {o.l}
          </option>
        ))}
      </Select>
    </div>
  )

  return (
    <div className="mx-auto max-w-[1400px] space-y-4">
      <h1 className="text-2xl font-semibold">Recherche d'écritures</h1>

      <Card className="p-4">
        <form
          className="space-y-4"
          onSubmit={(e) => {
            e.preventDefault()
            setPage(1)
            setCriteres({ ...saisie })
          }}
        >
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            {champ('montant', 'Montant exact', { inputMode: 'decimal', className: 'text-right tabular', placeholder: '1 190,000' })}
            {champ('montant_min', 'Montant minimum', { inputMode: 'decimal', className: 'text-right tabular' })}
            {champ('montant_max', 'Montant maximum', { inputMode: 'decimal', className: 'text-right tabular' })}
            {champ('libelle', 'Libellé contient')}
            {liste('compte_id', 'Compte', (comptes.data ?? []).map((c) => ({ v: String(c.id), l: `${c.numero} — ${c.libelle}` })))}
            {liste('tiers_id', 'Tiers', (tiers.data ?? []).map((t) => ({ v: String(t.id), l: `${t.code} — ${t.nom}` })))}
            {liste('journal_id', 'Journal', (journaux.data ?? []).map((j) => ({ v: String(j.id), l: `${j.code} — ${j.libelle}` })))}
            {liste('statut', 'Statut', [
              { v: 'brouillard', l: 'Brouillard' },
              { v: 'validee', l: 'Validée' },
            ])}
            {champ('du', 'Du', { type: 'date' })}
            {champ('au', 'Au', { type: 'date' })}
            {champ('piece', 'N° de pièce', { inputMode: 'numeric' })}
            {champ('reference', 'Référence')}
          </div>
          <div className="flex flex-wrap items-center gap-3">
            <label className="flex items-center gap-2 text-sm">
              <input type="checkbox" checked={saisie.tous_exercices} onChange={(e) => setSaisie((s) => ({ ...s, tous_exercices: e.target.checked }))} className="size-4 accent-[var(--accent)]" />
              Rechercher dans tous les exercices
            </label>
            <div className="ml-auto flex gap-2">
              <Button type="button" variant="outline" onClick={() => { setSaisie(VIDE); setCriteres(null) }}>
                <RotateCcw /> Effacer
              </Button>
              <Button type="submit">
                <Search /> Rechercher
              </Button>
            </div>
          </div>
        </form>
      </Card>

      {criteres && (
        <Card className="overflow-x-auto">
          {resultats.isPending ? (
            <div className="flex h-32 items-center justify-center text-ink-muted">
              <Loader2 className="animate-spin" />
            </div>
          ) : (
            <>
              <table className="w-full text-sm">
                <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
                  <tr>
                    <th className="px-3 py-2">Date</th>
                    <th className="px-3 py-2">Jnl</th>
                    <th className="px-3 py-2 text-right">Pièce</th>
                    <th className="px-3 py-2">Compte</th>
                    <th className="px-3 py-2">Tiers</th>
                    <th className="px-3 py-2">Libellé</th>
                    <th className="px-3 py-2 text-right">Débit</th>
                    <th className="px-3 py-2 text-right">Crédit</th>
                    <th className="px-3 py-2">Statut</th>
                  </tr>
                </thead>
                <tbody>
                  {resultats.data?.data.map((r) => (
                    <tr key={r.id} className="cursor-pointer border-t border-line hover:bg-surface-muted/60" onClick={() => navigate(`/comptabilite/saisie?ecriture=${r.ecriture_id}`)}>
                      <td className="px-3 py-1.5 tabular">
                        {fr(r.date)}
                        {criteres.tous_exercices && <span className="ml-1 text-xs text-ink-muted">({r.exercice})</span>}
                      </td>
                      <td className="px-3 py-1.5 font-mono">{r.journal}</td>
                      <td className="px-3 py-1.5 text-right tabular">{r.numero_piece}</td>
                      <td className="px-3 py-1.5 font-mono" title={r.compte_libelle}>
                        {r.compte}
                      </td>
                      <td className="px-3 py-1.5 text-ink-muted">{r.tiers}</td>
                      <td className="max-w-80 truncate px-3 py-1.5">{r.libelle}</td>
                      <td className="px-3 py-1.5 text-right">
                        <Montant valeur={r.debit} masquerZero />
                      </td>
                      <td className="px-3 py-1.5 text-right">
                        <Montant valeur={r.credit} masquerZero />
                      </td>
                      <td className="px-3 py-1.5">{r.statut === 'validee' ? <Badge ton="succes">Validée</Badge> : <Badge ton="alerte">Brouillard</Badge>}</td>
                    </tr>
                  ))}
                  {resultats.data?.data.length === 0 && (
                    <tr>
                      <td colSpan={9} className="px-3 py-10 text-center text-ink-muted">
                        Aucune ligne ne correspond.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
              {resultats.data && (
                <div className="flex items-center justify-between border-t border-line px-3 py-2 text-sm text-ink-muted">
                  <span>{resultats.data.meta.total} ligne(s)</span>
                  <div className="flex items-center gap-2">
                    <button type="button" disabled={page <= 1} onClick={() => setPage(page - 1)} className="rounded p-1 hover:bg-surface-muted disabled:opacity-40" aria-label="Page précédente">
                      <ChevronLeft className="size-4" />
                    </button>
                    <span>
                      {resultats.data.meta.current_page} / {Math.max(1, resultats.data.meta.last_page)}
                    </span>
                    <button type="button" disabled={page >= resultats.data.meta.last_page} onClick={() => setPage(page + 1)} className="rounded p-1 hover:bg-surface-muted disabled:opacity-40" aria-label="Page suivante">
                      <ChevronRight className="size-4" />
                    </button>
                  </div>
                </div>
              )}
            </>
          )}
        </Card>
      )}
    </div>
  )
}
