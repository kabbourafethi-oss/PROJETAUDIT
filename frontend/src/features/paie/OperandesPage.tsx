import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Copy, Loader2, Pencil, Plus, Trash2 } from 'lucide-react'
import { useMemo, useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { estErreurApi, http, messageErreur } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'

type Def = Record<string, unknown>
type Operande = { id: number; code: string; libelle: string; type: string; type_libelle: string; memo: string | null; definition: Def; effet_debut: string | null; effet_fin: string | null }
type Ligne3 = Record<string, string | null>

const TYPES: [string, string][] = [
  ['constante', 'Prédéfini (constante)'],
  ['salarie', 'Donnée du salarié'],
  ['saisie', 'Élément saisi du mois'],
  ['parametre', 'Paramètre de paie'],
  ['taux_social', 'Taux social'],
  ['cumul', 'Cumulé'],
  ['calcul', 'Calcul'],
  ['test', 'Test'],
  ['tranche', 'Tranche'],
]
const CHAMPS_SALARIE = ['salaire_base', 'taux_horaire', 'heures_mensuelles', 'chef_famille', 'enfants_charge', 'enfants_etudiants', 'enfants_handicapes', 'anciennete_mois']
const PARAMETRES = ['mode_irpp_ajuste', 'mois_reference', 'mois', 'mois_restants', 'taux_accident_travail', 'taux_tfp']
const CUMULS = ['brut', 'cot_sal', 'cot_pat', 'imposable', 'net']
const date = (d: string | null) => (d ? d.slice(0, 10).split('-').reverse().join('/') : '')

const DEFAUTS: Record<string, Def> = {
  constante: { valeur: '0' },
  salarie: { champ: 'salaire_base' },
  saisie: { defaut: '0' },
  parametre: { cle: 'mois_reference' },
  taux_social: { code: 'REGIME', part: 'salarial' },
  cumul: { portee: 'courant', source: 'brut' },
  calcul: { lignes: [{ op: '+', valeur: '' }], arrondi: 3 },
  test: { conditions: [{ gauche: '', comparateur: '>', droite: '', lien: 'ET' }], alors: '', sinon: '' },
  tranche: { base: '', mode: 'progressif', lignes: [{ de: '0', a: '', taux: '0' }] },
}

/** Texte lisible de la définition (colonne « Formule »). */
function resume(o: Pick<Operande, 'type' | 'definition'>): string {
  const d = o.definition
  const lignes = (d.lignes ?? []) as Ligne3[]
  switch (o.type) {
    case 'constante':
      return String(d.valeur)
    case 'salarie':
      return `salarié.${d.champ}`
    case 'saisie':
      return `saisi (défaut ${d.defaut ?? 0})`
    case 'parametre':
      return `paramètre.${d.cle}`
    case 'taux_social':
      return `${d.code} ${d.part}`
    case 'cumul':
      return `${d.portee === 'annuel' ? 'cumul annuel' : 'cumul'} ${d.source}`
    case 'calcul':
      return lignes.map((l, i) => (i === 0 && l.op === '+' ? l.valeur : `${l.op} ${l.valeur}`)).join(' ') + (d.arrondi != null ? `  (arrondi ${d.arrondi})` : '')
    case 'test': {
      const c = (d.conditions ?? []) as Ligne3[]
      return `si ${c.map((x, i) => `${i ? `${x.lien} ` : ''}${x.gauche} ${x.comparateur} ${x.droite}`).join(' ')} alors ${d.alors} sinon ${d.sinon}`
    }
    case 'tranche':
      return `${d.mode} sur ${d.base} : ${lignes.map((l) => `${l.de}–${l.a || '∞'} ${l.taux} %`).join(' · ')}`
    default:
      return ''
  }
}

/** Paie → Gestion Opérandes : valeurs nommées utilisées par les formules des rubriques. */
export function OperandesPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const [filtreType, setFiltreType] = useState('')
  const [recherche, setRecherche] = useState('')
  const [edition, setEdition] = useState<Partial<Operande> | null>(null)
  const [suppression, setSuppression] = useState<Operande | null>(null)

  const liste = useQuery({
    queryKey: ['paie', 'operandes', entreprise.id],
    queryFn: async () => (await http.get<{ data: Operande[] }>('/paie/operandes', { params: { per_page: 500, sort: 'code' } })).data.data,
  })
  const lignes = useMemo(() => {
    const t = recherche.trim().toLowerCase()
    return (liste.data ?? []).filter((o) => (!filtreType || o.type === filtreType) && (!t || `${o.code} ${o.libelle}`.toLowerCase().includes(t)))
  }, [liste.data, filtreType, recherche])

  const supprimer = useMutation({
    mutationFn: (o: Operande) => http.delete(`/paie/operandes/${o.id}`),
    onSuccess: async () => {
      toast.success('Opérande supprimé.')
      await qc.invalidateQueries({ queryKey: ['paie', 'operandes'] })
    },
    onError: (e) => toast.error(messageErreur(e)),
    onSettled: () => setSuppression(null),
  })

  return (
    <div className="mx-auto max-w-7xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Gestion Opérandes</h1>
          <p className="text-sm text-ink-muted">Valeurs nommées utilisées par les rubriques. Une nouvelle version datée (ex. un barème) remplace l'ancienne à partir de sa date d'effet.</p>
        </div>
        {ecrireDossier && (
          <Button className="ml-auto" onClick={() => setEdition({ type: 'calcul', definition: DEFAUTS.calcul })}>
            <Plus /> Ajouter un opérande
          </Button>
        )}
      </div>

      <Card className="flex flex-wrap gap-3 p-3">
        <Input placeholder="Code ou libellé…" value={recherche} onChange={(e) => setRecherche(e.target.value)} className="w-64" aria-label="Rechercher un opérande" />
        <Select value={filtreType} onChange={(e) => setFiltreType(e.target.value)} className="w-56" aria-label="Type d'opérande">
          <option value="">Tous les types</option>
          {TYPES.map(([v, l]) => (
            <option key={v} value={v}>
              {l}
            </option>
          ))}
        </Select>
        <span className="ml-auto self-center text-sm text-ink-muted">{lignes.length} opérande(s)</span>
      </Card>

      <Card className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="px-3 py-2">Code</th>
              <th className="px-3 py-2">Libellé</th>
              <th className="px-3 py-2">Type</th>
              <th className="px-3 py-2">Formule / valeur</th>
              <th className="px-3 py-2">Validité</th>
              <th className="px-3 py-2" />
            </tr>
          </thead>
          <tbody>
            {liste.isPending && (
              <tr>
                <td colSpan={6} className="py-8">
                  <Loader2 className="mx-auto animate-spin text-ink-muted" />
                </td>
              </tr>
            )}
            {lignes.map((o) => (
              <tr key={o.id} className="border-t border-line align-top">
                <td className="px-3 py-1.5 font-mono font-medium">{o.code}</td>
                <td className="px-3 py-1.5">{o.libelle}</td>
                <td className="px-3 py-1.5 whitespace-nowrap">
                  <Badge>{o.type_libelle}</Badge> {o.memo && <span className="text-xs text-ink-muted">{o.memo}</span>}
                </td>
                <td className="max-w-md px-3 py-1.5 font-mono text-xs text-ink-muted">{resume(o)}</td>
                <td className="px-3 py-1.5 text-xs whitespace-nowrap text-ink-muted">{o.effet_debut || o.effet_fin ? `${date(o.effet_debut) || '…'} → ${date(o.effet_fin) || '…'}` : 'Toujours'}</td>
                <td className="px-3 py-1.5">
                  {ecrireDossier && (
                    <div className="flex justify-end gap-1">
                      <Button variant="ghost" size="sm" aria-label={`Nouvelle version de ${o.code}`} title="Nouvelle version datée" onClick={() => setEdition({ ...o, id: undefined, effet_debut: '', effet_fin: '' })}>
                        <Copy />
                      </Button>
                      <Button variant="ghost" size="sm" aria-label={`Modifier ${o.code}`} onClick={() => setEdition(o)}>
                        <Pencil />
                      </Button>
                      <Button variant="ghost" size="sm" aria-label={`Supprimer ${o.code}`} onClick={() => setSuppression(o)}>
                        <Trash2 />
                      </Button>
                    </div>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>

      {edition && <DialogueOperande initial={edition} onFermer={() => setEdition(null)} />}
      <Confirm
        ouvert={suppression !== null}
        titre="Supprimer l'opérande"
        message={`Supprimer l'opérande ${suppression?.code ?? ''}${suppression?.effet_debut ? ` (version du ${date(suppression.effet_debut)})` : ''} ?`}
        libelleAction="Supprimer"
        enCours={supprimer.isPending}
        onConfirmer={() => suppression && supprimer.mutate(suppression)}
        onFermer={() => setSuppression(null)}
      />
    </div>
  )
}

function DialogueOperande({ initial, onFermer }: { initial: Partial<Operande>; onFermer: () => void }) {
  const qc = useQueryClient()
  const [o, setO] = useState({
    code: initial.code ?? '',
    libelle: initial.libelle ?? '',
    type: initial.type ?? 'calcul',
    memo: initial.memo ?? '',
    effet_debut: initial.effet_debut?.slice(0, 10) ?? '',
    effet_fin: initial.effet_fin?.slice(0, 10) ?? '',
  })
  const [def, setDef] = useState<Def>(() => structuredClone(initial.definition ?? DEFAUTS[o.type]!))
  const [erreurs, setErreurs] = useState<Record<string, string>>({})

  const enregistrer = useMutation({
    mutationFn: () => {
      const donnees = { ...o, memo: o.memo || null, effet_debut: o.effet_debut || null, effet_fin: o.effet_fin || null, definition: def }
      return initial.id ? http.put(`/paie/operandes/${initial.id}`, donnees) : http.post('/paie/operandes', donnees)
    },
    onSuccess: async () => {
      toast.success(`Opérande ${o.code.toUpperCase()} enregistré.`)
      await qc.invalidateQueries({ queryKey: ['paie', 'operandes'] })
      onFermer()
    },
    onError: (e) => {
      const errs = estErreurApi(e) ? e.response?.data?.errors : undefined
      if (errs) setErreurs(Object.fromEntries(Object.entries(errs).map(([k, v]) => [k, v[0] ?? ''])))
      else toast.error(messageErreur(e))
    },
  })

  const changerType = (type: string) => {
    setO((x) => ({ ...x, type }))
    setDef(structuredClone(DEFAUTS[type]!))
  }
  const champ = (cle: string) => String(def[cle] ?? '')
  const setChamp = (cle: string, v: unknown) => setDef((d) => ({ ...d, [cle]: v }))
  const lignes = (cle: string) => (def[cle] ?? []) as Ligne3[]
  const setLigne = (cle: string, i: number, k: string, v: string) => setDef((d) => ({ ...d, [cle]: lignes(cle).map((l, j) => (j === i ? { ...l, [k]: v } : l)) }))
  const ajouter = (cle: string, l: Ligne3) => setDef((d) => ({ ...d, [cle]: [...lignes(cle), l] }))
  const retirer = (cle: string, i: number) => setDef((d) => ({ ...d, [cle]: lignes(cle).filter((_, j) => j !== i) }))
  const err = (cle: string) => erreurs[`definition.${cle}`] ?? erreurs[cle]
  const terme = (cle: string, libelle: string) => (
    <div className="space-y-1">
      <Label htmlFor={`d-${cle}`}>{libelle}</Label>
      <Input id={`d-${cle}`} value={champ(cle)} onChange={(e) => setChamp(cle, e.target.value.toUpperCase())} placeholder="Opérande ou nombre" className="font-mono" aria-invalid={!!err(cle)} />
      {err(cle) && <p className="text-xs text-danger">{err(cle)}</p>}
    </div>
  )

  return (
    <Dialog open onOpenChange={(v) => !v && onFermer()}>
      <DialogContent
        taille="xl"
        titre={initial.id ? `Edition opérande ${initial.code}` : 'Ajouter un opérande'}
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button onClick={() => enregistrer.mutate()} disabled={enregistrer.isPending}>
              {enregistrer.isPending && <Loader2 className="animate-spin" />} Enregistrer
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <div className="grid gap-3 sm:grid-cols-3">
            <div className="space-y-1">
              <Label htmlFor="o-type">Type opérande</Label>
              <Select id="o-type" value={o.type} onChange={(e) => changerType(e.target.value)} disabled={!!initial.id}>
                {TYPES.map(([v, l]) => (
                  <option key={v} value={v}>
                    {l}
                  </option>
                ))}
              </Select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="o-code">Code</Label>
              <Input id="o-code" value={o.code} onChange={(e) => setO((x) => ({ ...x, code: e.target.value.toUpperCase() }))} className="font-mono" aria-invalid={!!erreurs.code} />
              {erreurs.code && <p className="text-xs text-danger">{erreurs.code}</p>}
            </div>
            <div className="space-y-1">
              <Label htmlFor="o-memo">Mémo</Label>
              <Input id="o-memo" value={o.memo} onChange={(e) => setO((x) => ({ ...x, memo: e.target.value.toUpperCase() }))} placeholder="BRUT, IMPOT…" />
            </div>
            <div className="space-y-1 sm:col-span-3">
              <Label htmlFor="o-libelle">Libellé</Label>
              <Input id="o-libelle" value={o.libelle} onChange={(e) => setO((x) => ({ ...x, libelle: e.target.value }))} aria-invalid={!!erreurs.libelle} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="o-debut">Valable du (facultatif)</Label>
              <Input id="o-debut" type="date" value={o.effet_debut} onChange={(e) => setO((x) => ({ ...x, effet_debut: e.target.value }))} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="o-fin">au (facultatif)</Label>
              <Input id="o-fin" type="date" value={o.effet_fin} onChange={(e) => setO((x) => ({ ...x, effet_fin: e.target.value }))} aria-invalid={!!erreurs.effet_fin} />
            </div>
          </div>

          <div className="rounded-lg border border-line p-3">
            {o.type === 'constante' && terme('valeur', 'Valeur')}
            {o.type === 'saisie' && terme('defaut', 'Valeur par défaut (si rien n’est saisi)')}
            {o.type === 'salarie' && (
              <ChoixListe id="champ" libelle="Champ de la fiche salarié" valeurs={CHAMPS_SALARIE} valeur={champ('champ')} onChange={(v) => setChamp('champ', v)} />
            )}
            {o.type === 'parametre' && <ChoixListe id="cle" libelle="Paramètre" valeurs={PARAMETRES} valeur={champ('cle')} onChange={(v) => setChamp('cle', v)} />}
            {o.type === 'taux_social' && (
              <div className="grid gap-3 sm:grid-cols-2">
                <div className="space-y-1">
                  <Label htmlFor="d-code">Code du taux (REGIME = régime du salarié)</Label>
                  <Input id="d-code" value={champ('code')} onChange={(e) => setChamp('code', e.target.value.toUpperCase())} />
                </div>
                <ChoixListe id="part" libelle="Part" valeurs={['salarial', 'patronal']} valeur={champ('part')} onChange={(v) => setChamp('part', v)} />
              </div>
            )}
            {o.type === 'cumul' && (
              <div className="grid gap-3 sm:grid-cols-2">
                <ChoixListe id="portee" libelle="Portée" valeurs={['courant', 'annuel']} valeur={champ('portee')} onChange={(v) => setChamp('portee', v)} aide="Annuel : bulletins validés des mois antérieurs de l'année." />
                <div className="space-y-1">
                  <Label htmlFor="d-source">Source (cumul ou R:CODE de rubrique)</Label>
                  <Input id="d-source" list="cumuls" value={champ('source')} onChange={(e) => setChamp('source', e.target.value)} aria-invalid={!!err('source')} />
                  <datalist id="cumuls">
                    {CUMULS.map((c) => (
                      <option key={c} value={c} />
                    ))}
                  </datalist>
                  {err('source') && <p className="text-xs text-danger">{err('source')}</p>}
                </div>
              </div>
            )}
            {o.type === 'calcul' && (
              <div className="space-y-2">
                <p className="text-xs text-ink-muted">Calcul de gauche à droite, en partant de zéro.</p>
                {lignes('lignes').map((l, i) => (
                  <div key={i} className="flex gap-2">
                    <Select value={l.op ?? '+'} onChange={(e) => setLigne('lignes', i, 'op', e.target.value)} className="w-20" aria-label={`Opération ${i + 1}`}>
                      {['+', '-', '*', '/'].map((op) => (
                        <option key={op}>{op}</option>
                      ))}
                    </Select>
                    <Input value={l.valeur ?? ''} onChange={(e) => setLigne('lignes', i, 'valeur', e.target.value.toUpperCase())} className="font-mono" placeholder="Opérande ou nombre" aria-label={`Valeur ${i + 1}`} />
                    <Button variant="ghost" size="sm" onClick={() => retirer('lignes', i)} aria-label={`Retirer la ligne ${i + 1}`}>
                      <Trash2 />
                    </Button>
                  </div>
                ))}
                <div className="flex items-end gap-3">
                  <Button variant="outline" size="sm" onClick={() => ajouter('lignes', { op: '+', valeur: '' })}>
                    <Plus /> Insérer ligne
                  </Button>
                  <div className="ml-auto w-44 space-y-1">
                    <Label htmlFor="d-arrondi">Arrondi</Label>
                    <Select id="d-arrondi" value={def.arrondi == null ? '' : String(def.arrondi)} onChange={(e) => setChamp('arrondi', e.target.value === '' ? null : e.target.value === 'sup' ? 'sup' : Number(e.target.value))}>
                      <option value="">Sans arrondi</option>
                      <option value="sup">Dinar supérieur (art. 44)</option>
                      {[0, 1, 2, 3].map((n) => (
                        <option key={n} value={n}>
                          {n}e décimale
                        </option>
                      ))}
                    </Select>
                  </div>
                </div>
              </div>
            )}
            {o.type === 'test' && (
              <div className="space-y-2">
                {lignes('conditions').map((c, i) => (
                  <div key={i} className="flex gap-2">
                    {i > 0 ? (
                      <Select value={c.lien ?? 'ET'} onChange={(e) => setLigne('conditions', i, 'lien', e.target.value)} className="w-20" aria-label="Lien">
                        <option>ET</option>
                        <option>OU</option>
                      </Select>
                    ) : (
                      <span className="w-20 self-center text-sm text-ink-muted">Si</span>
                    )}
                    <Input value={c.gauche ?? ''} onChange={(e) => setLigne('conditions', i, 'gauche', e.target.value.toUpperCase())} className="font-mono" aria-label="Opérande" />
                    <Select value={c.comparateur ?? '>'} onChange={(e) => setLigne('conditions', i, 'comparateur', e.target.value)} className="w-20" aria-label="Comparateur">
                      {['<', '<=', '=', '>=', '>', '<>'].map((x) => (
                        <option key={x}>{x}</option>
                      ))}
                    </Select>
                    <Input value={c.droite ?? ''} onChange={(e) => setLigne('conditions', i, 'droite', e.target.value.toUpperCase())} className="font-mono" aria-label="Valeur" />
                    <Button variant="ghost" size="sm" onClick={() => retirer('conditions', i)} aria-label="Retirer la condition">
                      <Trash2 />
                    </Button>
                  </div>
                ))}
                <Button variant="outline" size="sm" onClick={() => ajouter('conditions', { gauche: '', comparateur: '>', droite: '', lien: 'ET' })}>
                  <Plus /> Ajouter une condition
                </Button>
                <div className="grid gap-3 sm:grid-cols-2">
                  {terme('alors', 'Alors =')}
                  {terme('sinon', 'Sinon =')}
                </div>
              </div>
            )}
            {o.type === 'tranche' && (
              <div className="space-y-2">
                <div className="grid gap-3 sm:grid-cols-2">
                  {terme('base', 'Base')}
                  <ChoixListe
                    id="mode"
                    libelle="Mode"
                    valeurs={['progressif', 'valeur']}
                    valeur={champ('mode')}
                    onChange={(v) => setChamp('mode', v)}
                    aide="Progressif : somme par tranche (barème IRPP). Valeur : taux de la tranche atteinte."
                  />
                </div>
                <div className="grid grid-cols-[1fr_1fr_1fr_auto] gap-2 text-xs text-ink-muted">
                  <span>De</span>
                  <span>À (vide = sans limite)</span>
                  <span>Taux %</span>
                  <span />
                </div>
                {lignes('lignes').map((l, i) => (
                  <div key={i} className="grid grid-cols-[1fr_1fr_1fr_auto] gap-2">
                    {(['de', 'a', 'taux'] as const).map((k) => (
                      <Input key={k} value={l[k] ?? ''} onChange={(e) => setLigne('lignes', i, k, e.target.value)} className="tabular" aria-label={`${k} ${i + 1}`} aria-invalid={!!err(`lignes.${i}.${k}`)} />
                    ))}
                    <Button variant="ghost" size="sm" onClick={() => retirer('lignes', i)} aria-label={`Retirer la tranche ${i + 1}`}>
                      <Trash2 />
                    </Button>
                  </div>
                ))}
                {Object.entries(erreurs)
                  .filter(([k]) => k.startsWith('definition.lignes'))
                  .map(([k, m]) => (
                    <p key={k} className="text-xs text-danger">
                      {m}
                    </p>
                  ))}
                <Button variant="outline" size="sm" onClick={() => ajouter('lignes', { de: lignes('lignes').at(-1)?.a ?? '0', a: '', taux: '0' })}>
                  <Plus /> Insérer ligne
                </Button>
              </div>
            )}
          </div>
        </div>
      </DialogContent>
    </Dialog>
  )
}

function ChoixListe({ id, libelle, valeurs, valeur, onChange, aide }: { id: string; libelle: string; valeurs: string[]; valeur: string; onChange: (v: string) => void; aide?: string }) {
  return (
    <div className="space-y-1">
      <Label htmlFor={`d-${id}`}>{libelle}</Label>
      <Select id={`d-${id}`} value={valeur} onChange={(e) => onChange(e.target.value)}>
        {valeurs.map((v) => (
          <option key={v} value={v}>
            {v}
          </option>
        ))}
      </Select>
      {aide && <p className="text-xs text-ink-muted">{aide}</p>}
    </div>
  )
}
