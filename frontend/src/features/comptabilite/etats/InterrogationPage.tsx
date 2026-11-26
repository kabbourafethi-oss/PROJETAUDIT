import { Loader2 } from 'lucide-react'
import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Montant } from '@/components/money/Montant'
import { Card } from '@/components/ui/card'
import { Label } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { useComptes, useTiers } from '../api'
import { BarreFiltres, EnTeteEtat } from './commun'
import { filtresParDefaut, useEtat, type FiltresBase } from './donnees'
import { MouvementsTable, type BlocCompte } from './MouvementsTable'

type FiltresInterrogation = FiltresBase & { compte_id: string; tiers_id: string }

/** Interrogation d'un compte : mouvements, solde progressif, lettrage, accès à la pièce. */
export function InterrogationPage() {
  const [params] = useSearchParams()
  const comptes = useComptes()
  const tiers = useTiers()
  const [filtres, setFiltres] = useState<FiltresInterrogation>(() => {
    const base = filtresParDefaut()
    return {
      ...base,
      du: params.get('du') ?? base.du,
      au: params.get('au') ?? base.au,
      compte_id: params.get('compte_id') ?? '',
      tiers_id: '',
    }
  })
  const resultat = useEtat<BlocCompte>('/etats/interrogation', filtres.compte_id ? filtres : null)

  return (
    <div className="mx-auto max-w-[1400px] space-y-4">
      <div className="flex flex-wrap items-end gap-6">
        <EnTeteEtat titre="Interrogation de compte" />
        {resultat.data && (
          <div className="ml-auto flex gap-6 text-sm">
            <span>
              Débit <strong><Montant valeur={resultat.data.total_debit} /></strong>
            </span>
            <span>
              Crédit <strong><Montant valeur={resultat.data.total_credit} /></strong>
            </span>
            <span>
              Solde <strong><Montant valeur={resultat.data.solde} /></strong>
            </span>
          </div>
        )}
      </div>

      <BarreFiltres valeurs={filtres} onAppliquer={setFiltres} chemin="/etats/interrogation" plageComptes={false}>
        {(f, maj) => {
          const compte = comptes.data?.find((c) => String(c.id) === f.compte_id)
          return (
            <>
              <div className="space-y-1">
                <Label htmlFor="f-compte">Compte</Label>
                <Select id="f-compte" value={f.compte_id} onChange={(e) => maj({ compte_id: e.target.value, tiers_id: '' })} className="w-80">
                  <option value="">Choisir un compte</option>
                  {comptes.data?.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.numero} — {c.libelle}
                    </option>
                  ))}
                </Select>
              </div>
              {compte?.collectif && (
                <div className="space-y-1">
                  <Label htmlFor="f-tiers">Tiers</Label>
                  <Select id="f-tiers" value={f.tiers_id} onChange={(e) => maj({ tiers_id: e.target.value })} className="w-56">
                    <option value="">Tous</option>
                    {tiers.data
                      ?.filter((t) => t.compte_id === compte.id)
                      .map((t) => (
                        <option key={t.id} value={t.id}>
                          {t.code} — {t.nom}
                        </option>
                      ))}
                  </Select>
                </div>
              )}
            </>
          )
        }}
      </BarreFiltres>

      {!filtres.compte_id && <Card className="p-10 text-center text-ink-muted">Choisissez un compte puis cliquez sur « Afficher ».</Card>}
      {filtres.compte_id && resultat.isPending && (
        <div className="flex h-40 items-center justify-center text-ink-muted">
          <Loader2 className="animate-spin" />
        </div>
      )}
      {resultat.data && (
        <Card className="overflow-x-auto">
          <MouvementsTable bloc={resultat.data} />
        </Card>
      )}
    </div>
  )
}
