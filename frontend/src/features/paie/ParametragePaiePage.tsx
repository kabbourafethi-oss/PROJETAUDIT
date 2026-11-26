import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Loader2, RotateCcw, Save, Wand2 } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { CrudPage, type CrudConfig } from '@/components/crud/CrudPage'
import { Button } from '@/components/ui/button'
import { Confirm } from '@/components/ui/confirm'
import { Card } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { http, messageErreur } from '@/lib/http'
import type { Ligne } from '@/lib/crud'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'
import * as cfg from './configs'

type Parametres = {
  mode_irpp: 'mensuel' | 'ajuste'
  mois_reference: number
  taux_accident_travail: string
  taux_tfp: string
  regime_defaut: string
  heures_mensuelles: string
}

const ONGLETS = [
  { id: 'irpp', libelle: 'Paramètre IRPP et taux' },
  { id: 'taux', libelle: 'Taux sociaux' },
  { id: 'listes', libelle: 'Listes' },
] as const

/** Paie → Paramètrage paie (onglets comme dans Kompta). */
export function ParametragePaiePage() {
  const [onglet, setOnglet] = useState<(typeof ONGLETS)[number]['id']>('irpp')

  return (
    <div className="mx-auto max-w-6xl space-y-4">
      <div>
        <h1 className="text-2xl font-semibold">Paramétrage paie</h1>
        <p className="text-sm text-ink-muted">Mode de calcul de l'IRPP, taux sociaux et listes de référence du dossier.</p>
      </div>
      <div role="tablist" className="flex flex-wrap gap-1 border-b border-line">
        {ONGLETS.map((o) => (
          <button
            key={o.id}
            role="tab"
            aria-selected={onglet === o.id}
            onClick={() => setOnglet(o.id)}
            className={cn('-mb-px border-b-2 px-3 py-2 text-sm', onglet === o.id ? 'border-accent font-medium text-accent' : 'border-transparent text-ink-muted hover:text-ink')}
          >
            {o.libelle}
          </button>
        ))}
      </div>
      {onglet === 'irpp' && <OngletParametres />}
      {onglet === 'taux' && <CrudPage key="taux" config={cfg.tauxSociaux as CrudConfig<Ligne & Record<string, unknown>>} />}
      {onglet === 'listes' && <CrudPage key="listes" config={cfg.listesPaie as CrudConfig<Ligne & Record<string, unknown>>} />}
    </div>
  )
}

function OngletParametres() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const param = useQuery({
    queryKey: ['paie', 'parametres', entreprise.id],
    queryFn: async () => (await http.get<{ data: Parametres }>('/paie/parametres')).data.data,
  })

  return param.data ? (
    <FormulaireParametres key={JSON.stringify(param.data)} initial={param.data} peutEcrire={ecrireDossier} onEnregistre={() => qc.invalidateQueries({ queryKey: ['paie', 'parametres'] })} />
  ) : (
    <Loader2 className="mx-auto my-8 animate-spin text-ink-muted" />
  )
}

function FormulaireParametres({ initial, peutEcrire, onEnregistre }: { initial: Parametres; peutEcrire: boolean; onEnregistre: () => void }) {
  const [p, setP] = useState(initial)
  const [confirmer, setConfirmer] = useState(false)
  const maj = <K extends keyof Parametres>(k: K, v: Parametres[K]) => setP((x) => ({ ...x, [k]: v }))

  const enregistrer = useMutation({
    mutationFn: () => http.put('/paie/parametres', p),
    onSuccess: () => {
      toast.success('Paramètres de paie enregistrés.')
      onEnregistre()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const initialiser = useMutation({
    mutationFn: async (reappliquer: boolean) => (await http.post<{ data: { operandes: number; rubriques: number } }>('/paie/initialiser', { reappliquer })).data.data,
    onSuccess: (r, reappliquer) =>
      toast.success(
        reappliquer
          ? `Paramétrage légal réappliqué : ${r.operandes} opérande(s) et ${r.rubriques} rubrique(s) remis aux valeurs par défaut. Recalculez les bulletins au brouillard.`
          : `Paramétrage par défaut installé : ${r.operandes} opérande(s) et ${r.rubriques} rubrique(s) ajoutés (l'existant est conservé).`,
      ),
    onError: (e) => toast.error(messageErreur(e)),
  })

  return (
    <div className="space-y-4">
      <Card className="space-y-4 p-4">
        <div>
          <h2 className="font-semibold">Mode de calcul de l'IRPP</h2>
          <p className="text-sm text-ink-muted">Le nombre de mois de référence sert à annualiser l'imposable et à compter les mois restants.</p>
        </div>
        <div className="grid gap-3 sm:grid-cols-2">
          {(
            [
              ['mensuel', 'IRPP mensuel', "Imposable du mois × mois de référence → barème annuel → ÷ mois de référence. Chaque mois est calculé isolément."],
              ['ajuste', 'IRPP ajusté', "Imposable des mois validés + imposable du mois × mois restants → barème annuel ; l'écart avec l'IRPP déjà retenu est réparti sur les mois restants."],
            ] as const
          ).map(([v, titre, aide]) => (
            <label key={v} className={cn('flex cursor-pointer gap-3 rounded-lg border p-3', p.mode_irpp === v ? 'border-accent bg-accent/5' : 'border-line')}>
              <input type="radio" name="mode_irpp" checked={p.mode_irpp === v} disabled={!peutEcrire} onChange={() => maj('mode_irpp', v)} className="mt-1 accent-[var(--accent)]" />
              <span>
                <span className="block font-medium">{titre}</span>
                <span className="text-sm text-ink-muted">{aide}</span>
              </span>
            </label>
          ))}
        </div>
        <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
          <Champ id="p-mois" libelle="Mois de référence">
            <Input id="p-mois" type="number" min={1} max={12} value={p.mois_reference} disabled={!peutEcrire} onChange={(e) => maj('mois_reference', Number(e.target.value))} />
          </Champ>
          <Champ id="p-at" libelle="Accident de travail (%)">
            <Input id="p-at" value={p.taux_accident_travail} disabled={!peutEcrire} onChange={(e) => maj('taux_accident_travail', e.target.value)} />
          </Champ>
          <Champ id="p-tfp" libelle="TFP (%)">
            <Select id="p-tfp" value={String(Number(p.taux_tfp))} disabled={!peutEcrire} onChange={(e) => maj('taux_tfp', e.target.value)}>
              <option value="1">1 %</option>
              <option value="2">2 %</option>
              <option value="0">Exonéré</option>
            </Select>
          </Champ>
          <Champ id="p-regime" libelle="Régime par défaut">
            <Input id="p-regime" value={p.regime_defaut} disabled={!peutEcrire} onChange={(e) => maj('regime_defaut', e.target.value.toUpperCase())} />
          </Champ>
          <Champ id="p-heures" libelle="Heures mensuelles">
            <Input id="p-heures" value={p.heures_mensuelles} disabled={!peutEcrire} onChange={(e) => maj('heures_mensuelles', e.target.value)} />
          </Champ>
        </div>
        {peutEcrire && (
          <div className="flex flex-wrap gap-2">
            <Button onClick={() => enregistrer.mutate()} disabled={enregistrer.isPending}>
              {enregistrer.isPending ? <Loader2 className="animate-spin" /> : <Save />} Enregistrer
            </Button>
            <Button variant="outline" className="ml-auto" onClick={() => initialiser.mutate(false)} disabled={initialiser.isPending}>
              <Wand2 /> Compléter le paramétrage par défaut
            </Button>
            <Button variant="outline" onClick={() => setConfirmer(true)} disabled={initialiser.isPending}>
              <RotateCcw /> Réappliquer le paramétrage légal
            </Button>
          </div>
        )}
      </Card>
      <Confirm
        ouvert={confirmer}
        titre="Réappliquer le paramétrage légal"
        message="Les opérandes et rubriques livrés (barème IRPP, CSS, déductions, CNSS…) reprennent leurs valeurs par défaut. Les éléments que vous avez créés sont conservés ; les bulletins validés ne changent pas."
        libelleAction="Réappliquer"
        enCours={initialiser.isPending}
        onConfirmer={() => {
          initialiser.mutate(true)
          setConfirmer(false)
        }}
        onFermer={() => setConfirmer(false)}
      />
    </div>
  )
}

function Champ({ id, libelle, children }: { id: string; libelle: string; children: React.ReactNode }) {
  return (
    <div className="space-y-1">
      <Label htmlFor={id}>{libelle}</Label>
      {children}
    </div>
  )
}
