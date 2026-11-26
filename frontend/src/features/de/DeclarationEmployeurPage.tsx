import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, CheckCheck, FileDown, FileSpreadsheet, Loader2, LockOpen, Plus, RefreshCw, Send, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { telechargerEtat } from '@/lib/export'
import { http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'

type Ligne = {
  id: number
  ordre: number
  annexe: number
  code: string
  nature_personne: string
  type_identifiant: string | null
  identifiant: string | null
  beneficiaire: string
  adresse: string | null
  situation_familiale: string | null
  enfants: number | null
  emploi: string | null
  taux: string | null
  assiette: string
  retenue: string
  css: string
  net_servi: string
  manuelle: boolean
}
type Recap = { annexe: number; code: string; libelle: string; taux: string | null; beneficiaires: number; assiette: string; retenue: string; css: string; net_servi: string }
type Controle = { code: string; libelle: string; declaration: string; dm: string; ecart: string; ok: boolean }
type Code = { code: string; annexe: number; libelle: string; taux_pp: string; taux_pm: string }
type Detail = {
  annee: number
  annexes: Record<string, string>
  codes: Code[]
  natures: Record<string, string>
  types_identifiant: Record<string, string>
  declaration: { id: number; statut: 'brouillon' | 'cloturee'; cloturee_le: string | null; deposee_le: string | null; reference_depot: string | null; updated_at: string } | null
  lignes?: Ligne[]
  recapitulatif?: Recap[]
  controles?: Controle[]
}

const taux = (t: string | null) => (t === null ? '' : `${Number(t).toLocaleString('fr-FR')} %`)
/** Somme exacte au millime (les montants sont des chaînes à 3 décimales). */
const somme = (lignes: Ligne[], champ: 'assiette' | 'retenue' | 'net_servi') => {
  const millimes = lignes.reduce((a, l) => a + BigInt(Math.round(Number(l[champ]) * 1000)), 0n)
  const signe = millimes < 0n ? '-' : ''
  const abs = millimes < 0n ? -millimes : millimes
  return `${signe}${abs / 1000n}.${String(abs % 1000n).padStart(3, '0')}`
}

function Total({ libelle, valeur }: { libelle: string; valeur: string }) {
  return (
    <div className="flex items-center justify-between rounded-lg bg-surface-muted px-3 py-2">
      <span className="text-ink-muted">{libelle}</span>
      <Montant valeur={valeur} className="font-semibold" />
    </div>
  )
}

/**
 * Déclaration employeur → annexe I depuis les bulletins validés, autres annexes depuis les
 * retenues à la source des écritures (par bénéficiaire), lignes manuelles, contrôle avec les DM.
 */
export function DeclarationEmployeurPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const exercice = useContextStore((s) => s.exercice)
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const [annee, setAnnee] = useState(() => Number((exercice?.date_debut ?? new Date().toISOString()).slice(0, 4)))
  const [annexe, setAnnexe] = useState(0) // 0 = récapitulatif
  const [cloturer, setCloturer] = useState(false)
  const [depot, setDepot] = useState(false)
  const [ligne, setLigne] = useState<Partial<Ligne> | null>(null)

  const cle = ['de', entreprise.id, annee]
  const requete = useQuery({
    queryKey: cle,
    queryFn: async () => (await http.get<{ data: Detail }>('/de/declaration', { params: { annee } })).data.data,
  })
  const data = requete.data
  const d = data?.declaration
  const modifiable = ecrireDossier && d?.statut === 'brouillon'
  const mettreAJour = (nouveau: Detail) => qc.setQueryData(cle, nouveau)

  const generer = useMutation({
    mutationFn: async () => (await http.post<{ data: Detail }>('/de/declaration/generer', { annee })).data.data,
    onSuccess: (r) => {
      mettreAJour(r)
      toast.success('Déclaration générée depuis la paie et les retenues de l’année.')
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const action = useMutation({
    mutationFn: async (a: 'cloturer' | 'rouvrir') => (await http.post<{ data: Detail }>(`/de/declaration/${d!.id}/${a}`)).data.data,
    onSuccess: (r) => {
      mettreAJour(r)
      setCloturer(false)
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const supprimer = useMutation({
    mutationFn: async (id: number) => (await http.delete<{ data: Detail }>(`/de/declaration/${d!.id}/lignes/${id}`)).data.data,
    onSuccess: mettreAJour,
    onError: (e) => toast.error(messageErreur(e)),
  })

  const lignes = (data?.lignes ?? []).filter((l) => l.annexe === annexe)
  const ecarts = (data?.controles ?? []).filter((c) => !c.ok)

  return (
    <div className="mx-auto max-w-6xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Déclaration employeur</h1>
          <p className="text-sm text-ink-muted">
            {entreprise.raison_sociale}. Annexe I : bulletins validés de l’année ; autres annexes : retenues à la source des écritures validées, par bénéficiaire.
          </p>
        </div>
        <div className="ml-auto space-y-1">
          <Label htmlFor="de-annee">Année</Label>
          <Input id="de-annee" type="number" value={annee} onChange={(e) => setAnnee(Number(e.target.value))} className="w-28" />
        </div>
      </div>

      <div className="flex flex-wrap items-center gap-2">
        {d && <Badge ton={d.statut === 'cloturee' ? 'succes' : 'alerte'}>{d.statut === 'cloturee' ? 'Clôturée' : 'Brouillon'}</Badge>}
        {d?.deposee_le && (
          <span className="text-xs text-ink-muted">
            Déposée le {d.deposee_le.slice(0, 10).split('-').reverse().join('/')} {d.reference_depot && `(réf. ${d.reference_depot})`}
          </span>
        )}
        <div className="ml-auto flex flex-wrap gap-2">
          {ecrireDossier && (!d || d.statut === 'brouillon') && (
            <Button onClick={() => generer.mutate()} disabled={generer.isPending}>
              {generer.isPending ? <Loader2 className="animate-spin" /> : <RefreshCw />} {d ? 'Régénérer' : 'Générer'}
            </Button>
          )}
          {d && (
            <>
              <Button variant="outline" onClick={() => telechargerEtat(`/de/declaration/${d.id}/export`, annexe ? { annexe } : {}, 'xlsx')}>
                <FileSpreadsheet /> Excel
              </Button>
              <Button variant="outline" onClick={() => telechargerEtat(`/de/declaration/${d.id}/export`, annexe ? { annexe } : {}, 'pdf')}>
                <FileDown /> PDF
              </Button>
            </>
          )}
          {ecrireDossier && d?.statut === 'brouillon' && (
            <Button variant="outline" onClick={() => setCloturer(true)}>
              <CheckCheck /> Clôturer
            </Button>
          )}
          {ecrireDossier && d?.statut === 'cloturee' && (
            <>
              <Button variant="outline" onClick={() => setDepot(true)}>
                <Send /> {d.deposee_le ? 'Dépôt' : 'Enregistrer le dépôt'}
              </Button>
              <Button variant="ghost" onClick={() => action.mutate('rouvrir')} disabled={action.isPending}>
                <LockOpen /> Rouvrir
              </Button>
            </>
          )}
        </div>
      </div>

      {requete.isLoading ? (
        <Loader2 className="mx-auto my-10 animate-spin text-ink-muted" />
      ) : !d ? (
        <Card className="p-8 text-center text-sm text-ink-muted">Aucune déclaration employeur pour {annee}. Générez-la à partir de la paie et des retenues de l’année.</Card>
      ) : (
        <>
          {ecarts.length > 0 && (
            <Card className="space-y-1 border-danger/30 bg-danger/5 p-3 text-sm">
              <p className="flex items-center gap-2 font-medium text-danger">
                <AlertTriangle className="size-4" /> Écarts avec les déclarations mensuelles clôturées
              </p>
              {ecarts.map((c) => (
                <p key={c.code} className="text-ink-muted">
                  {c.code} — {c.libelle} : déclaration <Montant valeur={c.declaration} />, DM <Montant valeur={c.dm} /> (écart <Montant valeur={c.ecart} />)
                </p>
              ))}
            </Card>
          )}
          {ecarts.length === 0 && (data?.controles?.length ?? 0) > 0 && (
            <p className="rounded-lg bg-emerald-500/10 px-3 py-2 text-sm text-emerald-700 dark:text-emerald-400">✓ Les retenues déclarées concordent avec les DM clôturées de l’année.</p>
          )}

          <div className="flex flex-wrap items-center gap-1 border-b border-line">
            {[0, ...Object.keys(data!.annexes).map(Number)].map((a) => {
              const nb = (data?.lignes ?? []).filter((l) => l.annexe === a).length
              return (
                <button
                  key={a}
                  onClick={() => setAnnexe(a)}
                  className={cn('-mb-px border-b-2 px-3 py-2 text-sm', a === annexe ? 'border-accent font-medium text-accent' : 'border-transparent text-ink-muted hover:text-ink')}
                >
                  {a === 0 ? 'Récapitulatif' : `Annexe ${['', 'I', 'II', 'III', 'IV', 'V', 'VI'][a]}`}
                  {a > 0 && nb > 0 && <span className="ml-1 text-xs text-ink-muted">({nb})</span>}
                </button>
              )
            })}
            {modifiable && annexe > 0 && (
              <Button size="sm" variant="subtle" className="mb-1 ml-auto" onClick={() => setLigne({ annexe, beneficiaire: '', assiette: '0', retenue: '0' })}>
                <Plus /> Ligne manuelle
              </Button>
            )}
          </div>

          <Card className="overflow-x-auto">
            {annexe === 0 ? (
              <table className="w-full text-sm">
                <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
                  <tr>
                    <th className="px-3 py-2">Annexe</th>
                    <th className="px-3 py-2">Code</th>
                    <th className="px-3 py-2">Libellé</th>
                    <th className="px-3 py-2 text-right">Taux</th>
                    <th className="px-3 py-2 text-right">Bénéf.</th>
                    <th className="px-3 py-2 text-right">Assiette</th>
                    <th className="px-3 py-2 text-right">Retenue</th>
                    <th className="px-3 py-2 text-right">CSS</th>
                    <th className="px-3 py-2 text-right">Net servi</th>
                  </tr>
                </thead>
                <tbody>
                  {(data?.recapitulatif ?? []).map((r) => (
                    <tr key={`${r.annexe}-${r.code}`} className="border-t border-line">
                      <td className="px-3 py-1.5">{r.annexe}</td>
                      <td className="px-3 py-1.5 font-mono text-xs">{r.code}</td>
                      <td className="px-3 py-1.5">{r.libelle}</td>
                      <td className="px-3 py-1.5 text-right">{taux(r.taux)}</td>
                      <td className="px-3 py-1.5 text-right">{r.beneficiaires}</td>
                      <td className="px-3 py-1.5 text-right"><Montant valeur={r.assiette} /></td>
                      <td className="px-3 py-1.5 text-right font-medium"><Montant valeur={r.retenue} /></td>
                      <td className="px-3 py-1.5 text-right"><Montant valeur={r.css} masquerZero /></td>
                      <td className="px-3 py-1.5 text-right"><Montant valeur={r.net_servi} /></td>
                    </tr>
                  ))}
                  {(data?.recapitulatif ?? []).length === 0 && (
                    <tr>
                      <td colSpan={9} className="px-3 py-8 text-center text-ink-muted">Aucune retenue sur l’année.</td>
                    </tr>
                  )}
                </tbody>
              </table>
            ) : (
              <>
                <p className="border-b border-line px-3 py-2 text-xs text-ink-muted">{data!.annexes[annexe]}</p>
                <table className="w-full text-sm">
                  <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
                    <tr>
                      <th className="px-3 py-2">Ordre</th>
                      <th className="px-3 py-2">Code</th>
                      <th className="px-3 py-2">Nature</th>
                      <th className="px-3 py-2">Identifiant</th>
                      <th className="px-3 py-2">Bénéficiaire</th>
                      <th className="px-3 py-2 text-right">Taux</th>
                      <th className="px-3 py-2 text-right">{annexe === 1 ? 'Revenu imposable' : 'Montant brut'}</th>
                      <th className="px-3 py-2 text-right">Retenue</th>
                      {annexe === 1 && <th className="px-3 py-2 text-right">CSS</th>}
                      <th className="px-3 py-2 text-right">Net servi</th>
                      {modifiable && <th className="w-16 px-2 py-2" />}
                    </tr>
                  </thead>
                  <tbody>
                    {lignes.map((l) => (
                      <tr key={l.id} className="border-t border-line">
                        <td className="px-3 py-1.5 text-ink-muted">{l.ordre}</td>
                        <td className="px-3 py-1.5 font-mono text-xs" title={data?.codes.find((c) => c.code === l.code)?.libelle}>
                          {l.code}
                        </td>
                        <td className="px-3 py-1.5 text-xs">{data?.natures[l.nature_personne] ?? l.nature_personne}</td>
                        <td className="px-3 py-1.5 text-ink-muted">{l.identifiant ?? '—'}</td>
                        <td className="px-3 py-1.5">
                          {l.beneficiaire}
                          {l.manuelle && <span className="ml-2 text-xs text-accent">manuelle</span>}
                        </td>
                        <td className="px-3 py-1.5 text-right">{taux(l.taux)}</td>
                        <td className="px-3 py-1.5 text-right"><Montant valeur={l.assiette} /></td>
                        <td className="px-3 py-1.5 text-right font-medium"><Montant valeur={l.retenue} /></td>
                        {annexe === 1 && <td className="px-3 py-1.5 text-right"><Montant valeur={l.css} /></td>}
                        <td className="px-3 py-1.5 text-right"><Montant valeur={l.net_servi} /></td>
                        {modifiable && (
                          <td className="px-2 py-1 text-right">
                            {l.manuelle && (
                              <span className="inline-flex gap-1">
                                <button title="Modifier" onClick={() => setLigne(l)} className="rounded p-1 text-ink-muted hover:bg-surface-muted hover:text-ink">
                                  ✎
                                </button>
                                <button title="Supprimer" onClick={() => supprimer.mutate(l.id)} className="rounded p-1 text-ink-muted hover:bg-surface-muted hover:text-danger">
                                  <Trash2 className="size-4" />
                                </button>
                              </span>
                            )}
                          </td>
                        )}
                      </tr>
                    ))}
                    {lignes.length === 0 && (
                      <tr>
                        <td colSpan={11} className="px-3 py-8 text-center text-ink-muted">Aucune ligne dans cette annexe.</td>
                      </tr>
                    )}
                  </tbody>
                </table>
                {lignes.length > 0 && (
                  <div className="grid gap-2 border-t border-line p-3 text-sm sm:grid-cols-3">
                    <Total libelle="Total brut" valeur={somme(lignes, 'assiette')} />
                    <Total libelle="Total retenu" valeur={somme(lignes, 'retenue')} />
                    <Total libelle="Total net servi" valeur={somme(lignes, 'net_servi')} />
                  </div>
                )}
              </>
            )}
          </Card>
        </>
      )}

      <Confirm
        ouvert={cloturer}
        titre="Clôturer la déclaration employeur"
        message="La déclaration est figée : elle ne pourra plus être régénérée ni modifiée, sauf réouverture."
        libelleAction="Clôturer"
        enCours={action.isPending}
        onConfirmer={() => action.mutate('cloturer')}
        onFermer={() => setCloturer(false)}
      />
      {depot && d && <DialogueDepot id={d.id} deposee={d.deposee_le} reference={d.reference_depot} onFermer={() => setDepot(false)} onEnregistre={mettreAJour} />}
      {ligne && d && <DialogueLigne declarationId={d.id} ligne={ligne} references={data!} onFermer={() => setLigne(null)} onEnregistre={mettreAJour} />}
    </div>
  )
}

function DialogueLigne({
  declarationId,
  ligne,
  references,
  onFermer,
  onEnregistre,
}: {
  declarationId: number
  ligne: Partial<Ligne>
  references: Detail
  onFermer: () => void
  onEnregistre: (d: Detail) => void
}) {
  const codesAnnexe = references.codes.filter((c) => ligne.annexe === undefined || c.annexe === ligne.annexe)
  const [f, setF] = useState({
    code: ligne.code ?? codesAnnexe[0]?.code ?? '',
    nature_personne: ligne.nature_personne ?? (ligne.annexe === 1 ? 'salarie' : 'personne_morale'),
    type_identifiant: ligne.type_identifiant ?? '',
    identifiant: ligne.identifiant ?? '',
    beneficiaire: ligne.beneficiaire ?? '',
    adresse: ligne.adresse ?? '',
    situation_familiale: ligne.situation_familiale ?? '',
    enfants: ligne.enfants === null || ligne.enfants === undefined ? '' : String(ligne.enfants),
    emploi: ligne.emploi ?? '',
    taux: ligne.taux ?? '',
    assiette: ligne.assiette ?? '0',
    retenue: ligne.retenue ?? '0',
    css: ligne.css ?? '0',
  })
  const champ = (k: keyof typeof f) => ({ value: f[k], onChange: (e: { target: { value: string } }) => setF({ ...f, [k]: e.target.value }) })
  const code = references.codes.find((c) => c.code === f.code)
  const salarie = f.nature_personne === 'salarie'

  /** Taux par défaut du code, selon la nature (personne physique / morale). */
  const tauxDefaut = (codeChoisi: string, nature: string) => {
    const c = references.codes.find((x) => x.code === codeChoisi)
    return c ? (nature === 'personne_morale' ? c.taux_pm : c.taux_pp) : ''
  }

  const enregistrer = useMutation({
    mutationFn: async () => {
      const corps = {
        ...f,
        taux: f.taux || null,
        type_identifiant: f.type_identifiant || null,
        identifiant: f.identifiant || null,
        adresse: f.adresse || null,
        situation_familiale: f.situation_familiale || null,
        enfants: f.enfants === '' ? null : Number(f.enfants),
        emploi: f.emploi || null,
      }
      const url = `/de/declaration/${declarationId}/lignes${ligne.id ? `/${ligne.id}` : ''}`
      return (await (ligne.id ? http.put<{ data: Detail }>(url, corps) : http.post<{ data: Detail }>(url, corps))).data.data
    },
    onSuccess: (d) => {
      onEnregistre(d)
      onFermer()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  return (
    <Dialog open onOpenChange={(v) => !v && onFermer()}>
      <DialogContent
        titre={ligne.id ? 'Modifier la ligne manuelle' : 'Ligne manuelle'}
        description="Bénéficiaire non repris par la paie ou les écritures. Le net servi est déduit (montant brut − retenue − CSS)."
        taille="xl"
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button onClick={() => enregistrer.mutate()} disabled={enregistrer.isPending || !f.code}>
              Enregistrer
            </Button>
          </>
        }
      >
        <div className="grid gap-3 sm:grid-cols-3">
          <div className="space-y-1 sm:col-span-3">
            <Label htmlFor="dl-code">Code</Label>
            <Select
              id="dl-code"
              value={f.code}
              onChange={(e) => setF({ ...f, code: e.target.value, taux: tauxDefaut(e.target.value, f.nature_personne) })}
            >
              {(ligne.id ? references.codes : codesAnnexe).map((c) => (
                <option key={c.code} value={c.code}>
                  {c.code} — {c.libelle.length > 110 ? `${c.libelle.slice(0, 110)}…` : c.libelle}
                </option>
              ))}
            </Select>
            {code && <p className="text-xs text-ink-muted">Objet de la retenue : {code.libelle}</p>}
          </div>
          <div className="space-y-1">
            <Label htmlFor="dl-nature">Nature</Label>
            <Select
              id="dl-nature"
              value={f.nature_personne}
              onChange={(e) => setF({ ...f, nature_personne: e.target.value, taux: tauxDefaut(f.code, e.target.value) })}
            >
              {Object.entries(references.natures).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </Select>
          </div>
          <div className="space-y-1">
            <Label htmlFor="dl-type">Type d’identifiant</Label>
            <Select id="dl-type" {...champ('type_identifiant')}>
              <option value="">—</option>
              {Object.entries(references.types_identifiant).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </Select>
          </div>
          <div className="space-y-1">
            <Label htmlFor="dl-id">Identifiant</Label>
            <Input id="dl-id" {...champ('identifiant')} />
          </div>
          <div className="space-y-1">
            <Label htmlFor="dl-benef">{f.nature_personne === 'personne_morale' ? 'Raison sociale' : 'Nom et prénom'}</Label>
            <Input id="dl-benef" {...champ('beneficiaire')} />
          </div>
          <div className="space-y-1 sm:col-span-2">
            <Label htmlFor="dl-adresse">Adresse</Label>
            <Input id="dl-adresse" {...champ('adresse')} />
          </div>
          {salarie && (
            <>
              <div className="space-y-1">
                <Label htmlFor="dl-situation">Situation familiale</Label>
                <Input id="dl-situation" {...champ('situation_familiale')} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="dl-enfants">Nombre d’enfants</Label>
                <Input id="dl-enfants" type="number" min={0} {...champ('enfants')} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="dl-emploi">Poste</Label>
                <Input id="dl-emploi" {...champ('emploi')} />
              </div>
            </>
          )}
          <div className="space-y-1">
            <Label htmlFor="dl-taux">Taux %</Label>
            <Input id="dl-taux" inputMode="decimal" {...champ('taux')} />
          </div>
          <div className="space-y-1">
            <Label htmlFor="dl-assiette">Montant brut</Label>
            <Input id="dl-assiette" inputMode="decimal" {...champ('assiette')} />
          </div>
          <div className="space-y-1">
            <Label htmlFor="dl-retenue">Retenue</Label>
            <Input id="dl-retenue" inputMode="decimal" {...champ('retenue')} />
          </div>
          {code?.annexe === 1 && (
            <div className="space-y-1">
              <Label htmlFor="dl-css">RS CSS</Label>
              <Input id="dl-css" inputMode="decimal" {...champ('css')} />
            </div>
          )}
        </div>
      </DialogContent>
    </Dialog>
  )
}

function DialogueDepot({
  id,
  deposee,
  reference,
  onFermer,
  onEnregistre,
}: {
  id: number
  deposee: string | null
  reference: string | null
  onFermer: () => void
  onEnregistre: (d: Detail) => void
}) {
  const [date, setDate] = useState(() => deposee?.slice(0, 10) ?? new Date().toISOString().slice(0, 10))
  const [ref, setRef] = useState(reference ?? '')
  const enregistrer = useMutation({
    mutationFn: async () => (await http.post<{ data: Detail }>(`/de/declaration/${id}/deposer`, { deposee_le: date, reference_depot: ref || null })).data.data,
    onSuccess: (d) => {
      toast.success('Dépôt enregistré.')
      onEnregistre(d)
      onFermer()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  return (
    <Dialog open onOpenChange={(v) => !v && onFermer()}>
      <DialogContent
        titre="Dépôt de la déclaration employeur"
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button onClick={() => enregistrer.mutate()} disabled={enregistrer.isPending}>
              Enregistrer
            </Button>
          </>
        }
      >
        <div className="grid gap-3 sm:grid-cols-2">
          <div className="space-y-1">
            <Label htmlFor="ded-date">Déposée le</Label>
            <Input id="ded-date" type="date" value={date} onChange={(e) => setDate(e.target.value)} />
          </div>
          <div className="space-y-1">
            <Label htmlFor="ded-ref">Référence</Label>
            <Input id="ded-ref" value={ref} onChange={(e) => setRef(e.target.value)} />
          </div>
        </div>
      </DialogContent>
    </Dialog>
  )
}
