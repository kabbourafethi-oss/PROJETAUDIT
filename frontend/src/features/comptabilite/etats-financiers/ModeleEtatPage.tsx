import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowDown, ArrowUp, Loader2, Plus, RotateCcw, Save, X } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Input, Label } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { estErreurApi, http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'

type Rubrique = { code: string; libelle: string; niveau: number; type: string; sens: 'debit' | 'credit'; plages: string | null; formule: string | null; note: string | null; gras: boolean }
type Modele = { id: number; code: string; libelle: string; type: string; comptes_tresorerie: string | null; rubriques: Rubrique[] }

const TYPES: Record<string, string> = {
  titre: 'Titre',
  solde: 'Solde de clôture',
  mouvement: "Mouvements de l'exercice",
  variation: 'Variation (clôture − ouverture)',
  tresorerie: 'Flux de trésorerie (contrepartie)',
  tresorerie_debut: 'Trésorerie au début',
  tresorerie_fin: 'Trésorerie à la clôture',
  total: 'Total (formule)',
}
const AVEC_PLAGES = ['solde', 'mouvement', 'variation', 'tresorerie']

/** Modèles affichés selon l'entrée du menu « Modèle configuration ». */
const ECRANS = {
  bilan: { titre: 'Modèle bilan', codes: ['BILAN_ACTIF', 'BILAN_PASSIF'] },
  resultat: { titre: 'Modèle état de résultat', codes: ['RESULTAT'] },
  flux: { titre: 'Modèle flux de trésorerie', codes: ['FLUX_AUTORISE', 'FLUX_REFERENCE'] },
} as const

/**
 * Éditeur des modèles d'états financiers du cabinet : rubriques décrites par des plages de comptes
 * (« 22:23, 282, 41(D) ») ou des formules (« AC1+AC2 »). Réinitialisation au modèle SCE par défaut.
 */
export function ModeleEtatPage({ ecran }: { ecran: keyof typeof ECRANS }) {
  const { gererCabinet } = useDroits()
  const config = ECRANS[ecran]
  const modeles = useQuery({
    queryKey: ['modeles-etats'],
    queryFn: async () => (await http.get<{ data: Modele[] }>('/modeles-etats')).data.data,
  })
  const [code, setCode] = useState<string>(config.codes[0])
  const modele = modeles.data?.find((m) => m.code === code)

  return (
    <div className="mx-auto max-w-[1400px] space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">{config.titre}</h1>
          <p className="text-sm text-ink-muted">
            Plages : <code className="rounded bg-surface-muted px-1">22:23</code> (de 22 à 23), <code className="rounded bg-surface-muted px-1">282</code> (comptes 282…),{' '}
            <code className="rounded bg-surface-muted px-1">41(D)</code> (soldes débiteurs), <code className="rounded bg-surface-muted px-1">-6</code> (soustrait). Les amortissements (solde créditeur) s'ajoutent au brut.
          </p>
        </div>
      </div>

      {config.codes.length > 1 && (
        <div className="flex rounded-lg border border-line bg-surface p-0.5 text-sm" role="tablist" style={{ width: 'fit-content' }}>
          {config.codes.map((c) => (
            <button key={c} type="button" role="tab" aria-selected={code === c} onClick={() => setCode(c)} className={cn('rounded-md px-3 py-1.5', code === c ? 'bg-accent text-white' : 'text-ink-muted hover:text-ink')}>
              {modeles.data?.find((m) => m.code === c)?.libelle ?? c}
            </button>
          ))}
        </div>
      )}

      {modeles.isPending && <Loader2 className="mx-auto animate-spin text-ink-muted" />}
      {modele && <EditeurModele key={`${modele.id}-${modele.rubriques.length}`} modele={modele} lectureSeule={!gererCabinet} />}
    </div>
  )
}

function EditeurModele({ modele, lectureSeule }: { modele: Modele; lectureSeule: boolean }) {
  const qc = useQueryClient()
  const [libelle, setLibelle] = useState(modele.libelle)
  const [tresorerie, setTresorerie] = useState(modele.comptes_tresorerie ?? '')
  const [rubriques, setRubriques] = useState<Rubrique[]>(modele.rubriques)
  const [erreurs, setErreurs] = useState<Record<string, string>>({})
  const [reinit, setReinit] = useState(false)

  const majCache = (m: Modele) => qc.setQueryData<Modele[]>(['modeles-etats'], (liste) => liste?.map((x) => (x.id === m.id ? m : x)))

  const enregistrer = useMutation({
    mutationFn: async () => (await http.put<{ data: Modele }>(`/modeles-etats/${modele.id}`, { libelle, comptes_tresorerie: tresorerie || null, rubriques })).data.data,
    onSuccess: (m) => {
      setErreurs({})
      majCache(m)
      void qc.invalidateQueries({ queryKey: ['etats-financiers'] })
      toast.success('Modèle enregistré.')
    },
    onError: (e) => {
      const errs = estErreurApi(e) ? e.response?.data?.errors : undefined
      if (errs) {
        setErreurs(Object.fromEntries(Object.entries(errs).map(([k, v]) => [k, v[0] ?? ''])))
        toast.error('Le modèle contient des erreurs.')
      } else toast.error(messageErreur(e))
    },
  })

  const reinitialiser = useMutation({
    mutationFn: async () => (await http.post<{ data: Modele }>(`/modeles-etats/${modele.id}/reinitialiser`)).data.data,
    onSuccess: (m) => {
      setReinit(false)
      majCache(m)
      toast.success('Modèle SCE par défaut restauré.')
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const maj = (i: number, p: Partial<Rubrique>) => setRubriques((rs) => rs.map((r, j) => (j === i ? { ...r, ...p } : r)))
  const deplacer = (i: number, d: -1 | 1) =>
    setRubriques((rs) => {
      const n = [...rs]
      const j = i + d
      if (j < 0 || j >= n.length) return rs
      ;[n[i], n[j]] = [n[j]!, n[i]!]
      return n
    })
  const err = (i: number, champ: string) => erreurs[`rubriques.${i}.${champ}`]

  return (
    <Card className="space-y-4 p-4">
      <div className="grid gap-3 sm:grid-cols-[1fr_280px]">
        <div className="space-y-1">
          <Label htmlFor="m-lib">Libellé du modèle</Label>
          <Input id="m-lib" value={libelle} onChange={(e) => setLibelle(e.target.value)} disabled={lectureSeule} />
        </div>
        {modele.type === 'flux' && (
          <div className="space-y-1">
            <Label htmlFor="m-treso">Comptes de trésorerie</Label>
            <Input id="m-treso" value={tresorerie} onChange={(e) => setTresorerie(e.target.value)} disabled={lectureSeule} className="font-mono" aria-invalid={!!erreurs.comptes_tresorerie} />
            {erreurs.comptes_tresorerie && <p className="text-xs text-danger">{erreurs.comptes_tresorerie}</p>}
          </div>
        )}
      </div>

      <div className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="w-20 pb-1">Code</th>
              <th className="pb-1">Libellé</th>
              <th className="w-20 pb-1">Niveau</th>
              <th className="w-52 pb-1">Type</th>
              <th className="w-24 pb-1">Sens</th>
              <th className="w-72 pb-1">Plages / formule</th>
              <th className="w-14 pb-1">Gras</th>
              <th className="w-24" />
            </tr>
          </thead>
          <tbody>
            {rubriques.map((r, i) => (
              <tr key={i} className="align-top">
                <td className="py-1 pr-1">
                  <Input value={r.code} onChange={(e) => maj(i, { code: e.target.value.toUpperCase() })} disabled={lectureSeule} className="h-8 font-mono text-xs" aria-label={`Code ligne ${i + 1}`} aria-invalid={!!err(i, 'code')} />
                </td>
                <td className="py-1 pr-1">
                  <Input value={r.libelle} onChange={(e) => maj(i, { libelle: e.target.value })} disabled={lectureSeule} className={cn('h-8 text-xs', r.niveau === 0 && 'font-semibold uppercase')} aria-label={`Libellé ligne ${i + 1}`} />
                </td>
                <td className="py-1 pr-1">
                  <Select value={r.niveau} onChange={(e) => maj(i, { niveau: Number(e.target.value) })} disabled={lectureSeule} className="h-8 text-xs" aria-label={`Niveau ligne ${i + 1}`}>
                    <option value={0}>0</option>
                    <option value={1}>1</option>
                    <option value={2}>2</option>
                  </Select>
                </td>
                <td className="py-1 pr-1">
                  <Select value={r.type} onChange={(e) => maj(i, { type: e.target.value })} disabled={lectureSeule} className="h-8 text-xs" aria-label={`Type ligne ${i + 1}`}>
                    {Object.entries(TYPES).map(([v, l]) => (
                      <option key={v} value={v}>
                        {l}
                      </option>
                    ))}
                  </Select>
                </td>
                <td className="py-1 pr-1">
                  <Select value={r.sens} onChange={(e) => maj(i, { sens: e.target.value as Rubrique['sens'] })} disabled={lectureSeule || r.type === 'titre'} className="h-8 text-xs" aria-label={`Sens ligne ${i + 1}`}>
                    <option value="debit">D − C</option>
                    <option value="credit">C − D</option>
                  </Select>
                </td>
                <td className="py-1 pr-1">
                  {r.type === 'total' ? (
                    <Input value={r.formule ?? ''} onChange={(e) => maj(i, { formule: e.target.value })} disabled={lectureSeule} placeholder="AC1+AC2" className="h-8 font-mono text-xs" aria-label={`Formule ligne ${i + 1}`} aria-invalid={!!err(i, 'formule')} />
                  ) : AVEC_PLAGES.includes(r.type) ? (
                    <Input value={r.plages ?? ''} onChange={(e) => maj(i, { plages: e.target.value })} disabled={lectureSeule} placeholder="22:23, 282" className="h-8 font-mono text-xs" aria-label={`Plages ligne ${i + 1}`} aria-invalid={!!err(i, 'plages')} />
                  ) : (
                    <span className="text-xs text-ink-muted">{r.type.startsWith('tresorerie_') ? 'comptes de trésorerie du modèle' : '—'}</span>
                  )}
                  {(err(i, 'plages') || err(i, 'formule') || err(i, 'code')) && <p className="mt-0.5 text-xs text-danger">{err(i, 'plages') ?? err(i, 'formule') ?? err(i, 'code')}</p>}
                </td>
                <td className="py-1 text-center">
                  <input type="checkbox" checked={r.gras} onChange={(e) => maj(i, { gras: e.target.checked })} disabled={lectureSeule} className="mt-2 accent-[var(--accent)]" aria-label={`Gras ligne ${i + 1}`} />
                </td>
                <td className="py-1">
                  {!lectureSeule && (
                    <div className="flex text-ink-muted">
                      <button type="button" onClick={() => deplacer(i, -1)} className="p-1 hover:text-ink" aria-label={`Monter la ligne ${i + 1}`}>
                        <ArrowUp className="size-4" />
                      </button>
                      <button type="button" onClick={() => deplacer(i, 1)} className="p-1 hover:text-ink" aria-label={`Descendre la ligne ${i + 1}`}>
                        <ArrowDown className="size-4" />
                      </button>
                      <button type="button" onClick={() => setRubriques((rs) => rs.filter((_, j) => j !== i))} className="p-1 hover:text-danger" aria-label={`Supprimer la ligne ${i + 1}`}>
                        <X className="size-4" />
                      </button>
                    </div>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {!lectureSeule && (
        <div className="flex flex-wrap gap-2">
          <Button variant="ghost" size="sm" onClick={() => setRubriques((rs) => [...rs, { code: '', libelle: '', niveau: 2, type: 'solde', sens: modele.type === 'bilan_actif' ? 'debit' : 'credit', plages: '', formule: null, note: null, gras: false }])}>
            <Plus /> Ajouter une rubrique
          </Button>
          <div className="ml-auto flex gap-2">
            <Button variant="outline" onClick={() => setReinit(true)}>
              <RotateCcw /> Modèle SCE par défaut
            </Button>
            <Button onClick={() => enregistrer.mutate()} disabled={enregistrer.isPending}>
              {enregistrer.isPending ? <Loader2 className="animate-spin" /> : <Save />}
              Enregistrer
            </Button>
          </div>
        </div>
      )}

      <Confirm
        ouvert={reinit}
        titre="Restaurer le modèle par défaut"
        message="Les rubriques actuelles seront remplacées par le modèle SCE fourni avec ComptaPro."
        libelleAction="Restaurer"
        enCours={reinitialiser.isPending}
        onConfirmer={() => reinitialiser.mutate()}
        onFermer={() => setReinit(false)}
      />
    </Card>
  )
}
