import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, CheckCircle2, Loader2, Lock, LockOpen, ShieldCheck, Undo2 } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Badge } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'

type Periode = { id: number; numero: number; date_debut: string; date_fin: string; statut: 'ouverte' | 'verrouillee' | 'cloturee' }
type Controles = {
  exercice: string
  statut: 'ouvert' | 'cloture'
  brouillards: number
  exercice_suivant: string | null
  exercice_suivant_a_creer: boolean
  resultat: string
  compte_resultat: string
  peut_cloturer: boolean
}

const MOIS = (d: string) => new Date(`${d}T00:00:00`).toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' })

/**
 * Gestion des journaux : verrouillage des périodes mensuelles, clôture de l'exercice
 * (génération des à-nouveaux dans l'exercice suivant) et réouverture.
 */
export function GestionJournauxPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const exercice = useContextStore((s) => s.exercice)!
  const { ecrireDossier, gererCabinet } = useDroits()
  const qc = useQueryClient()
  const [confirmation, setConfirmation] = useState<'cloturer' | 'rouvrir' | null>(null)

  const cle = ['cloture', entreprise.id, exercice.id]
  const etat = useQuery({
    queryKey: cle,
    queryFn: async () => (await http.get<{ data: { controles: Controles; periodes: Periode[] } }>('/cloture')).data.data,
  })

  const rafraichir = async () => {
    await qc.invalidateQueries({ queryKey: cle })
    // Le statut de l'exercice change : sélecteur de contexte et listes d'exercices
    await qc.invalidateQueries({ queryKey: ['entreprises'] })
  }

  const basculer = useMutation({
    mutationFn: (p: Periode) => http.patch(`/periodes/${p.id}`, { statut: p.statut === 'ouverte' ? 'verrouillee' : 'ouverte' }),
    onSuccess: rafraichir,
    onError: (e) => toast.error(messageErreur(e)),
  })

  const cloturer = useMutation({
    mutationFn: async () => (await http.post<{ data: { exercice_suivant: string; lignes_a_nouveaux: number; resultat: string } }>('/cloture')).data.data,
    onSuccess: async (r) => {
      toast.success(`Exercice ${exercice.code} clôturé. À-nouveaux générés dans ${r.exercice_suivant} (${r.lignes_a_nouveaux} lignes).`)
      setConfirmation(null)
      useContextStore.setState((s) => ({ exercice: s.exercice ? { ...s.exercice, statut: 'cloture' } : null }))
      await rafraichir()
    },
    onError: (e) => {
      setConfirmation(null)
      toast.error(messageErreur(e))
    },
  })

  const rouvrir = useMutation({
    mutationFn: () => http.post('/cloture/rouvrir'),
    onSuccess: async () => {
      toast.success(`Exercice ${exercice.code} rouvert ; les à-nouveaux générés ont été supprimés.`)
      setConfirmation(null)
      useContextStore.setState((s) => ({ exercice: s.exercice ? { ...s.exercice, statut: 'ouvert' } : null }))
      await rafraichir()
    },
    onError: (e) => {
      setConfirmation(null)
      toast.error(messageErreur(e))
    },
  })

  const c = etat.data?.controles

  return (
    <div className="mx-auto max-w-5xl space-y-4">
      <div>
        <h1 className="text-2xl font-semibold">Gestion des journaux</h1>
        <p className="text-sm text-ink-muted">
          {entreprise.raison_sociale} — exercice {exercice.code}
        </p>
      </div>

      {etat.isPending || !c ? (
        <Card className="flex h-40 items-center justify-center text-ink-muted">
          <Loader2 className="animate-spin" />
        </Card>
      ) : (
        <>
          <Card className="p-4">
            <h2 className="mb-3 font-semibold">Périodes</h2>
            <div className="grid gap-2 sm:grid-cols-3 lg:grid-cols-4">
              {(etat.data?.periodes ?? []).map((p) => (
                <div key={p.id} className={cn('flex items-center gap-2 rounded-lg border px-3 py-2 text-sm', p.statut === 'ouverte' ? 'border-line' : 'border-amber-500/40 bg-amber-500/5')}>
                  <span className="min-w-0 flex-1">
                    <span className="block font-medium capitalize">{MOIS(p.date_debut)}</span>
                    <span className="text-xs text-ink-muted">{p.statut === 'ouverte' ? 'Ouverte' : p.statut === 'verrouillee' ? 'Verrouillée' : 'Clôturée'}</span>
                  </span>
                  {c.statut === 'ouvert' && ecrireDossier && (p.statut === 'ouverte' || gererCabinet) && (
                    <button
                      type="button"
                      onClick={() => basculer.mutate(p)}
                      disabled={basculer.isPending}
                      className="rounded-lg p-1.5 text-ink-muted hover:bg-surface-muted hover:text-accent"
                      title={p.statut === 'ouverte' ? 'Verrouiller la période' : 'Rouvrir la période'}
                      aria-label={p.statut === 'ouverte' ? `Verrouiller ${MOIS(p.date_debut)}` : `Rouvrir ${MOIS(p.date_debut)}`}
                    >
                      {p.statut === 'ouverte' ? <LockOpen className="size-4" /> : <Lock className="size-4 text-amber-600" />}
                    </button>
                  )}
                </div>
              ))}
            </div>
            <p className="mt-2 text-xs text-ink-muted">Une période verrouillée n'accepte plus de saisie. Seuls l'administrateur et l'expert-comptable peuvent la rouvrir.</p>
          </Card>

          <Card className="space-y-4 p-4">
            <div className="flex items-center gap-2">
              <h2 className="font-semibold">Clôture de l'exercice</h2>
              {c.statut === 'cloture' ? <Badge ton="succes">Clôturé</Badge> : <Badge ton="alerte">Ouvert</Badge>}
            </div>

            <ul className="space-y-2 text-sm">
              <Controle ok={c.brouillards === 0} texte={c.brouillards === 0 ? 'Aucune écriture au brouillard' : `${c.brouillards} écriture(s) au brouillard à valider ou supprimer`} />
              <Controle
                ok
                texte={c.exercice_suivant ? `Exercice suivant : ${c.exercice_suivant}` : "L'exercice suivant sera créé automatiquement (même durée)"}
              />
              <li className="flex items-center gap-2">
                <ShieldCheck className="size-4 text-accent" />
                Résultat de l'exercice : <strong><Montant valeur={c.resultat} /></strong> — affecté au compte <span className="font-mono">{c.compte_resultat}</span> dans les à-nouveaux
              </li>
            </ul>

            {gererCabinet && (
              <div className="flex gap-2">
                {c.statut === 'ouvert' ? (
                  <Button onClick={() => setConfirmation('cloturer')} disabled={!c.peut_cloturer || cloturer.isPending}>
                    <Lock /> Clôturer l'exercice {c.exercice}
                  </Button>
                ) : (
                  <Button variant="outline" onClick={() => setConfirmation('rouvrir')} disabled={rouvrir.isPending}>
                    <Undo2 /> Rouvrir l'exercice
                  </Button>
                )}
              </div>
            )}
          </Card>
        </>
      )}

      <Confirm
        ouvert={confirmation === 'cloturer'}
        titre={`Clôturer l'exercice ${exercice.code}`}
        message={`Les périodes seront clôturées et aucune saisie ne sera plus possible. Les soldes des comptes de bilan et le résultat seront repris en à-nouveaux dans l'exercice ${c?.exercice_suivant ?? 'suivant (créé automatiquement)'}.`}
        libelleAction="Clôturer"
        enCours={cloturer.isPending}
        onConfirmer={() => cloturer.mutate()}
        onFermer={() => setConfirmation(null)}
      />
      <Confirm
        ouvert={confirmation === 'rouvrir'}
        titre={`Rouvrir l'exercice ${exercice.code}`}
        message="Les à-nouveaux générés dans l'exercice suivant seront supprimés. Ils seront recalculés lors de la prochaine clôture."
        libelleAction="Rouvrir"
        enCours={rouvrir.isPending}
        onConfirmer={() => rouvrir.mutate()}
        onFermer={() => setConfirmation(null)}
      />
    </div>
  )
}

function Controle({ ok, texte }: { ok: boolean; texte: string }) {
  return (
    <li className="flex items-center gap-2">
      {ok ? <CheckCircle2 className="size-4 text-emerald-600 dark:text-emerald-400" /> : <AlertTriangle className="size-4 text-danger" />}
      {texte}
    </li>
  )
}
