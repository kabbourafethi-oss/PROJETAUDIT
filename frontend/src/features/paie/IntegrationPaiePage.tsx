import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowRightLeft, FileText, Loader2 } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { CrudPage, type CrudConfig } from '@/components/crud/CrudPage'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Badge } from '@/components/ui/select'
import type { Ligne } from '@/lib/crud'
import { useDroits } from '@/lib/droits'
import { http, messageErreur } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'
import { ChoixAnnee, ChoixMois } from './commun'
import { MOIS, usePeriode } from './periode'
import { integrationPaie } from './configs'

type Apercu = { apercu: { compte: string; libelle: string; debit: string; credit: string }[]; bulletins: number; integration: { ecriture_id: number; numero_piece: number; statut: string } | null }

/** Paie → Modèle Intégration paie : comptes par rubrique, et intégration comptable d'un mois. */
export function IntegrationPaiePage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const navigate = useNavigate()
  const { annee, setAnnee, mois, setMois } = usePeriode()

  const apercu = useQuery({
    queryKey: ['paie', 'integration', entreprise.id, annee, mois],
    queryFn: async () => (await http.get<{ data: Apercu }>('/paie/integration/apercu', { params: { annee, mois } })).data.data,
    retry: false,
  })
  const integrer = useMutation({
    mutationFn: async () => (await http.post<{ data: { ecriture_id: number; numero_piece: number } }>('/paie/integration/integrer', { annee, mois })).data.data,
    onSuccess: async (r) => {
      toast.success(`Paie de ${MOIS[mois - 1]?.toLowerCase()} ${annee} intégrée : pièce PAI n° ${r.numero_piece} au brouillard.`)
      await qc.invalidateQueries({ queryKey: ['paie', 'integration'] })
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const d = apercu.data

  return (
    <div className="space-y-6">
      <div className="mx-auto max-w-6xl space-y-3">
        <div>
          <h1 className="text-2xl font-semibold">Intégration comptable de la paie</h1>
          <p className="text-sm text-ink-muted">Une écriture par mois dans le journal de paie, au dernier jour du mois, à partir des bulletins validés.</p>
        </div>
        <Card className="space-y-3 p-4">
          <div className="flex flex-wrap items-end gap-3">
            <ChoixMois mois={mois} onChange={setMois} />
            <ChoixAnnee annee={annee} onChange={setAnnee} />
            {d?.integration && (
              <Badge ton={d.integration.statut === 'validee' ? 'succes' : 'alerte'} className="self-center">
                Intégrée — pièce {d.integration.numero_piece} ({d.integration.statut === 'validee' ? 'validée' : 'brouillard'})
              </Badge>
            )}
            <div className="ml-auto flex gap-2">
              {d?.integration && (
                <Button variant="outline" onClick={() => navigate(`/comptabilite/saisie?ecriture=${d.integration!.ecriture_id}`)}>
                  <FileText /> Ouvrir l'écriture
                </Button>
              )}
              {ecrireDossier && (
                <Button onClick={() => integrer.mutate()} disabled={!d || integrer.isPending || d.integration?.statut === 'validee'}>
                  {integrer.isPending ? <Loader2 className="animate-spin" /> : <ArrowRightLeft />}
                  {d?.integration ? 'Réintégrer' : 'Intégrer en comptabilité'}
                </Button>
              )}
            </div>
          </div>
          {apercu.isError && <p className="rounded-lg bg-amber-500/10 px-3 py-2 text-sm text-amber-700 dark:text-amber-400">{messageErreur(apercu.error)}</p>}
          {d && (
            <table className="w-full text-sm">
              <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
                <tr>
                  <th className="px-3 py-2">Compte</th>
                  <th className="px-3 py-2 text-right">Débit</th>
                  <th className="px-3 py-2 text-right">Crédit</th>
                </tr>
              </thead>
              <tbody>
                {d.apercu.map((l) => (
                  <tr key={l.compte} className="border-t border-line">
                    <td className="px-3 py-1.5">
                      <span className="font-mono">{l.compte}</span> <span className="text-ink-muted">{l.libelle}</span>
                    </td>
                    <td className="px-3 py-1.5 text-right">
                      <Montant valeur={l.debit} masquerZero />
                    </td>
                    <td className="px-3 py-1.5 text-right">
                      <Montant valeur={l.credit} masquerZero />
                    </td>
                  </tr>
                ))}
              </tbody>
              <tfoot>
                <tr className="border-t-2 border-ink/40 font-semibold">
                  <td className="px-3 py-2">{d.bulletins} bulletin(s) validé(s)</td>
                  <td className="px-3 py-2 text-right">
                    <Montant valeur={somme(d.apercu.map((l) => l.debit))} />
                  </td>
                  <td className="px-3 py-2 text-right">
                    <Montant valeur={somme(d.apercu.map((l) => l.credit))} />
                  </td>
                </tr>
              </tfoot>
            </table>
          )}
        </Card>
      </div>
      <CrudPage config={integrationPaie as CrudConfig<Ligne & Record<string, unknown>>} />
    </div>
  )
}

/** Somme exacte (millimes) de montants texte. */
function somme(valeurs: string[]): string {
  const millimes = valeurs.reduce((a, v) => a + BigInt(v.replace('.', '')), 0n)
  const s = millimes.toString().padStart(4, '0')
  return `${s.slice(0, -3)}.${s.slice(-3)}`
}
