import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Loader2, Lock, Save } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { useDroits } from '@/lib/droits'
import { estErreurApi, http, messageErreur } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'
import { ChoixAnnee, ChoixMois } from './commun'
import { MOIS, usePeriode } from './periode'

type Ligne = { salarie: { id: number; matricule: string; nom: string; prenom: string; type_paie: string }; heures_normales: string; hs_125: string; hs_175: string; verrouille: boolean }
const CHAMPS = [
  ['heures_normales', 'Heures normales'],
  ['hs_125', 'H. sup. 125 %'],
  ['hs_175', 'H. sup. 175 %'],
] as const

/** Paie → Pointage : heures du mois, reprises automatiquement au calcul des bulletins. */
export function PointagePage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const { annee, setAnnee, mois, setMois } = usePeriode()
  const liste = useQuery({
    queryKey: ['paie', 'pointages', entreprise.id, annee, mois],
    queryFn: async () => (await http.get<{ data: Ligne[] }>('/paie/pointages', { params: { annee, mois } })).data.data,
  })

  return (
    <div className="mx-auto max-w-5xl space-y-4">
      <div>
        <h1 className="text-2xl font-semibold">Pointage</h1>
        <p className="text-sm text-ink-muted">Heures travaillées et supplémentaires du mois ; une valeur saisie sur le bulletin les remplace. Figé une fois le bulletin validé.</p>
      </div>
      <Card className="flex flex-wrap items-end gap-3 p-4">
        <ChoixMois mois={mois} onChange={setMois} />
        <ChoixAnnee annee={annee} onChange={setAnnee} />
      </Card>
      {liste.data ? (
        <Grille key={`${annee}-${mois}-${liste.dataUpdatedAt}`} lignes={liste.data} annee={annee} mois={mois} />
      ) : (
        <Loader2 className="mx-auto my-8 animate-spin text-ink-muted" />
      )}
    </div>
  )
}

function Grille({ lignes, annee, mois }: { lignes: Ligne[]; annee: number; mois: number }) {
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const [valeurs, setValeurs] = useState(() => Object.fromEntries(lignes.map((l) => [l.salarie.id, { heures_normales: l.heures_normales, hs_125: l.hs_125, hs_175: l.hs_175 }])))
  const [erreurs, setErreurs] = useState<Record<string, string>>({})

  const enregistrer = useMutation({
    mutationFn: () =>
      http.put('/paie/pointages', {
        lignes: lignes.map((l) => ({ salarie_id: l.salarie.id, ...Object.fromEntries(CHAMPS.map(([k]) => [k, valeurs[l.salarie.id]![k].replace(',', '.') || '0'])) })),
      }, { params: { annee, mois } }),
    onSuccess: async () => {
      toast.success(`Pointage de ${MOIS[mois - 1]?.toLowerCase()} ${annee} enregistré.`)
      setErreurs({})
      await qc.invalidateQueries({ queryKey: ['paie', 'pointages'] })
    },
    onError: (e) => {
      const errs = estErreurApi(e) ? e.response?.data?.errors : undefined
      if (errs) setErreurs(Object.fromEntries(Object.entries(errs).map(([k, v]) => [k, v[0] ?? ''])))
      toast.error(messageErreur(e))
    },
  })

  return (
    <Card className="overflow-x-auto">
      <table className="w-full text-sm">
        <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
          <tr>
            <th className="px-3 py-2">Salarié</th>
            {CHAMPS.map(([k, l]) => (
              <th key={k} className="px-3 py-2 text-right">
                {l}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {lignes.map((l, i) => (
            <tr key={l.salarie.id} className="border-t border-line">
              <td className="px-3 py-1.5">
                <span className="font-mono text-xs text-ink-muted">{l.salarie.matricule}</span> {l.salarie.nom} {l.salarie.prenom}
                {l.salarie.type_paie === 'horaire' && <span className="ml-2 text-xs text-accent">horaire</span>}
                {l.verrouille && <Lock className="ml-2 inline size-3 text-ink-muted" aria-label="Bulletin validé" />}
              </td>
              {CHAMPS.map(([k]) => (
                <td key={k} className="px-3 py-1">
                  <Input
                    aria-label={`${k} ${l.salarie.matricule}`}
                    inputMode="decimal"
                    value={valeurs[l.salarie.id]![k]}
                    disabled={!ecrireDossier || l.verrouille}
                    aria-invalid={!!erreurs[`lignes.${i}.${k}`]}
                    onChange={(e) => setValeurs((v) => ({ ...v, [l.salarie.id]: { ...v[l.salarie.id]!, [k]: e.target.value } }))}
                    className="ml-auto h-8 w-28 text-right tabular"
                  />
                </td>
              ))}
            </tr>
          ))}
          {lignes.length === 0 && (
            <tr>
              <td colSpan={4} className="px-3 py-8 text-center text-ink-muted">
                Aucun salarié présent ce mois-ci.
              </td>
            </tr>
          )}
        </tbody>
      </table>
      {ecrireDossier && lignes.length > 0 && (
        <div className="flex justify-end border-t border-line p-3">
          <Button onClick={() => enregistrer.mutate()} disabled={enregistrer.isPending}>
            {enregistrer.isPending ? <Loader2 className="animate-spin" /> : <Save />} Enregistrer le pointage
          </Button>
        </div>
      )}
    </Card>
  )
}
