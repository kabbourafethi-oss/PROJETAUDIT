import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCheck, Loader2, RefreshCw } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router-dom'
import { toast } from 'sonner'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Input, Label } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'

type Ecriture = { id: number; journal: { code: string } | null; numero_piece: number; date: string; libelle: string; reference: string | null; source: string; total?: string }
type Reponse = { data: Ecriture[]; meta: { total: number; current_page: number; last_page: number } }

const ORIGINES: Record<string, string> = {
  manuelle: 'Saisie',
  modele: 'Modèle',
  import: 'Import',
  ocr: 'Document (OCR)',
  releve: 'Relevé bancaire',
  paie: 'Paie',
  immobilisation: 'Immobilisations',
  integration: 'Intégration externe',
  contrepassation: 'Contrepassation',
}

/**
 * Génération écriture → Validation des écritures : pièces au brouillard de l'exercice, filtrées par
 * journal, période et origine, validées en masse (la validation est définitive).
 */
export function ValidationEcrituresPage() {
  const exercice = useContextStore((s) => s.exercice)!
  const entreprise = useContextStore((s) => s.entreprise)!
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const [filtres, setFiltres] = useState({ journal_id: '', source: '', du: '', au: '' })
  const [page, setPage] = useState(1)
  const [selection, setSelection] = useState<number[]>([])
  const [confirmer, setConfirmer] = useState(false)

  const journaux = useQuery({
    queryKey: ['journaux', entreprise.id],
    queryFn: async () => (await http.get<{ data: { id: number; code: string; libelle: string }[] }>('/journaux', { params: { per_page: 500, sort: 'code' } })).data.data,
  })
  const liste = useQuery({
    queryKey: ['ecritures-a-valider', exercice.id, filtres, page],
    queryFn: async () =>
      (
        await http.get<Reponse>('/ecritures', {
          params: { statut: 'brouillard', ...Object.fromEntries(Object.entries(filtres).filter(([, v]) => v)), page, per_page: 100, sort: 'date', dir: 'asc' },
        })
      ).data,
    placeholderData: keepPreviousData,
  })
  const valider = useMutation({
    mutationFn: async () => (await http.post<{ data: { validees: number } }>('/ecritures/valider', { ids: selection })).data.data,
    onSuccess: async (r) => {
      toast.success(`${r.validees} écriture(s) validée(s).`)
      setSelection([])
      setConfirmer(false)
      await qc.invalidateQueries({ queryKey: ['ecritures-a-valider'] })
      await qc.invalidateQueries({ queryKey: ['ressource', '/ecritures'] })
    },
    onError: (e) => {
      setConfirmer(false)
      toast.error(messageErreur(e))
    },
  })
  const filtre = (nom: keyof typeof filtres) => ({
    value: filtres[nom],
    onChange: (e: { target: { value: string } }) => {
      setPage(1)
      setSelection([])
      setFiltres((f) => ({ ...f, [nom]: e.target.value }))
    },
  })
  const lignes = liste.data?.data ?? []
  const tout = lignes.length > 0 && lignes.every((l) => selection.includes(l.id))

  return (
    <div className="mx-auto max-w-6xl space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <div className="mr-auto">
          <h1 className="text-2xl font-semibold">Validation des écritures</h1>
          <p className="text-sm text-ink-muted">
            Pièces au brouillard de l’exercice {exercice.code}
            {liste.data ? ` — ${liste.data.meta.total} pièce(s)` : ''}. Une écriture validée ne peut plus être modifiée (correction par contrepassation).
          </p>
        </div>
        <Button variant="ghost" onClick={() => void qc.invalidateQueries({ queryKey: ['ecritures-a-valider'] })}>
          <RefreshCw /> Actualiser
        </Button>
        {ecrireDossier && (
          <Button onClick={() => setConfirmer(true)} disabled={selection.length === 0}>
            <CheckCheck /> Valider ({selection.length})
          </Button>
        )}
      </div>

      <Card className="grid gap-3 p-3 sm:grid-cols-4">
        <div className="space-y-1">
          <Label htmlFor="val-journal">Code journal</Label>
          <Select id="val-journal" {...filtre('journal_id')}>
            <option value="">Tous</option>
            {(journaux.data ?? []).map((j) => (
              <option key={j.id} value={j.id}>
                {j.code} — {j.libelle}
              </option>
            ))}
          </Select>
        </div>
        <div className="space-y-1">
          <Label htmlFor="val-origine">Origine</Label>
          <Select id="val-origine" {...filtre('source')}>
            <option value="">Toutes</option>
            {Object.entries(ORIGINES).map(([k, v]) => (
              <option key={k} value={k}>
                {v}
              </option>
            ))}
          </Select>
        </div>
        <div className="space-y-1">
          <Label htmlFor="val-du">Du</Label>
          <Input id="val-du" type="date" {...filtre('du')} />
        </div>
        <div className="space-y-1">
          <Label htmlFor="val-au">Au</Label>
          <Input id="val-au" type="date" {...filtre('au')} />
        </div>
      </Card>

      <Card className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="w-8 px-3 py-2">
                <input type="checkbox" aria-label="Tout sélectionner" checked={tout} onChange={() => setSelection(tout ? [] : lignes.map((l) => l.id))} />
              </th>
              <th className="px-3 py-2">N° pièce</th>
              <th className="px-3 py-2">Journal</th>
              <th className="px-3 py-2">Date</th>
              <th className="px-3 py-2">Libellé</th>
              <th className="px-3 py-2 text-right">Mouvement</th>
              <th className="px-3 py-2">Origine</th>
            </tr>
          </thead>
          <tbody className={cn(liste.isFetching && 'opacity-60')}>
            {liste.isLoading && (
              <tr>
                <td colSpan={7} className="py-8">
                  <Loader2 className="mx-auto animate-spin text-ink-muted" />
                </td>
              </tr>
            )}
            {lignes.map((e) => (
              <tr key={e.id} className="border-t border-line">
                <td className="px-3 py-1.5">
                  <input
                    type="checkbox"
                    aria-label={`Sélectionner la pièce ${e.numero_piece}`}
                    checked={selection.includes(e.id)}
                    onChange={() => setSelection((s) => (s.includes(e.id) ? s.filter((x) => x !== e.id) : [...s, e.id]))}
                  />
                </td>
                <td className="px-3 py-1.5">
                  <Link to={`/comptabilite/saisie?ecriture=${e.id}`} className="text-accent hover:underline">
                    {e.reference ?? e.numero_piece}
                  </Link>
                </td>
                <td className="px-3 py-1.5 font-mono text-xs">{e.journal?.code}</td>
                <td className="whitespace-nowrap px-3 py-1.5">{e.date.split('-').reverse().join('/')}</td>
                <td className="max-w-80 truncate px-3 py-1.5" title={e.libelle}>
                  {e.libelle}
                </td>
                <td className="px-3 py-1.5 text-right">{e.total ? <Montant valeur={e.total} /> : '—'}</td>
                <td className="px-3 py-1.5 text-ink-muted">{ORIGINES[e.source] ?? e.source}</td>
              </tr>
            ))}
            {liste.data && lignes.length === 0 && (
              <tr>
                <td colSpan={7} className="px-3 py-10 text-center text-ink-muted">
                  Aucune écriture au brouillard pour ces critères.
                </td>
              </tr>
            )}
          </tbody>
        </table>
        {liste.data && liste.data.meta.last_page > 1 && (
          <div className="flex items-center justify-end gap-2 border-t border-line px-3 py-2 text-sm">
            <span className="text-ink-muted">
              Page {page} / {liste.data.meta.last_page}
            </span>
            <Button size="sm" variant="outline" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
              Précédent
            </Button>
            <Button size="sm" variant="outline" disabled={page >= liste.data.meta.last_page} onClick={() => setPage((p) => p + 1)}>
              Suivant
            </Button>
          </div>
        )}
      </Card>

      <Confirm
        ouvert={confirmer}
        titre="Valider les écritures"
        message={`${selection.length} écriture(s) vont être validées. La validation est définitive : une écriture validée ne se corrige plus que par contrepassation.`}
        libelleAction="Valider"
        enCours={valider.isPending}
        onConfirmer={() => valider.mutate()}
        onFermer={() => setConfirmer(false)}
      />
    </div>
  )
}
