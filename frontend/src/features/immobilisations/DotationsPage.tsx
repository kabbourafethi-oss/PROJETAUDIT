import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Calculator, FileText, Loader2 } from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { useDroits } from '@/lib/droits'
import { http, messageErreur } from '@/lib/http'
import { depuisMillimes, formatMontant, sommeMillimes } from '@/lib/money'
import { useContextStore } from '@/stores/contextStore'
import { fr } from '../comptabilite/api'

type Apercu = { id: number; code: string; libelle: string; famille: string; theorique: string; deja: string; a_comptabiliser: string }

/** Fin du mois précédent, bornée à l'exercice. */
function dateParDefaut(debut: string, fin: string): string {
  const d = new Date()
  const finMois = new Date(d.getFullYear(), d.getMonth(), 0).toISOString().slice(0, 10)
  return finMois < debut ? debut : finMois > fin ? fin : finMois
}

/**
 * Comptabilisation des dotations aux amortissements jusqu'à une date :
 * fin d'exercice (annuel) ou fin de mois (mensuel). Seul l'écart avec ce qui est déjà
 * comptabilisé est passé : on peut relancer sans risque de doublon.
 */
export function DotationsPage() {
  const exercice = useContextStore((s) => s.exercice)!
  const entreprise = useContextStore((s) => s.entreprise)!
  const { ecrireDossier } = useDroits()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const [date, setDate] = useState(() => dateParDefaut(exercice.date_debut, exercice.date_fin))
  const [derniere, setDerniere] = useState<number | null>(null)

  const apercu = useQuery({
    queryKey: ['dotations', 'apercu', entreprise.id, exercice.id, date],
    queryFn: async () => (await http.get<{ data: Apercu[] }>('/dotations/apercu', { params: { jusqu_au: date } })).data.data,
    enabled: date >= exercice.date_debut && date <= exercice.date_fin,
  })

  const generer = useMutation({
    mutationFn: async () => (await http.post<{ data: { ecriture_id: number | null; montant: string; immobilisations: number } }>('/dotations', { jusqu_au: date })).data.data,
    onSuccess: async (r) => {
      if (!r.ecriture_id) toast.info('Rien à comptabiliser : les dotations sont à jour à cette date.')
      else {
        toast.success(`Écriture de dotation générée au brouillard : ${formatMontant(r.montant)} sur ${r.immobilisations} immobilisation(s).`)
        setDerniere(r.ecriture_id)
      }
      await qc.invalidateQueries({ queryKey: ['dotations'] })
      await qc.invalidateQueries({ queryKey: ['immobilisations'] })
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const lignes = apercu.data ?? []
  const total = depuisMillimes(sommeMillimes(lignes.map((l) => l.a_comptabiliser)))

  return (
    <div className="mx-auto max-w-5xl space-y-4">
      <div>
        <h1 className="text-2xl font-semibold">Comptabilisation des amortissements</h1>
        <p className="text-sm text-ink-muted">
          {entreprise.raison_sociale} — exercice {exercice.code}
        </p>
      </div>

      <Card className="flex flex-wrap items-end gap-3 p-4">
        <div className="space-y-1">
          <Label htmlFor="d-date">Dotations jusqu'au</Label>
          <Input id="d-date" type="date" min={exercice.date_debut} max={exercice.date_fin} value={date} onChange={(e) => setDate(e.target.value)} className="w-44" />
        </div>
        <div className="flex gap-2">
          <Button variant="outline" size="sm" onClick={() => setDate(exercice.date_fin)}>
            Fin d'exercice
          </Button>
        </div>
        <div className="ml-auto text-right text-sm">
          <p className="text-ink-muted">À comptabiliser</p>
          <p className="text-xl font-semibold"><Montant valeur={total} /></p>
        </div>
        {ecrireDossier && (
          <Button onClick={() => generer.mutate()} disabled={generer.isPending || total === '0.000'}>
            {generer.isPending ? <Loader2 className="animate-spin" /> : <Calculator />}
            Générer l'écriture
          </Button>
        )}
      </Card>

      {derniere && (
        <Card className="flex items-center gap-3 p-3 text-sm">
          <FileText className="size-4 text-accent" />
          Écriture générée au brouillard : vérifiez-la puis validez-la dans la saisie.
          <Button size="sm" variant="outline" className="ml-auto" onClick={() => navigate(`/comptabilite/saisie?ecriture=${derniere}`)}>
            Ouvrir l'écriture
          </Button>
        </Card>
      )}

      <Card className="overflow-hidden">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="px-4 py-2">Immobilisation</th>
              <th className="px-4 py-2">Famille</th>
              <th className="px-4 py-2 text-right">Dotation au {fr(date)}</th>
              <th className="px-4 py-2 text-right">Déjà comptabilisée</th>
              <th className="px-4 py-2 text-right">À comptabiliser</th>
            </tr>
          </thead>
          <tbody>
            {apercu.isPending && (
              <tr>
                <td colSpan={5} className="py-6 text-center">
                  <Loader2 className="mx-auto animate-spin text-ink-muted" />
                </td>
              </tr>
            )}
            {lignes.map((l) => (
              <tr key={l.id} className="border-t border-line">
                <td className="px-4 py-1.5">
                  <span className="font-mono">{l.code}</span> {l.libelle}
                </td>
                <td className="px-4 py-1.5 text-ink-muted">{l.famille}</td>
                <td className="px-4 py-1.5 text-right"><Montant valeur={l.theorique} /></td>
                <td className="px-4 py-1.5 text-right text-ink-muted"><Montant valeur={l.deja} /></td>
                <td className="px-4 py-1.5 text-right font-medium"><Montant valeur={l.a_comptabiliser} /></td>
              </tr>
            ))}
            {!apercu.isPending && lignes.length === 0 && (
              <tr>
                <td colSpan={5} className="px-4 py-10 text-center text-ink-muted">
                  Aucune immobilisation en service à cette date.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </Card>
    </div>
  )
}
