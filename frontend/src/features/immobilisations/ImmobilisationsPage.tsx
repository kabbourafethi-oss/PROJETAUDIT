import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { HandCoins, Loader2, Pencil, Plus, Trash2, Undo2, X } from 'lucide-react'
import { useMemo, useState } from 'react'
import { useForm } from 'react-hook-form'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { schemaDepuisChamps, versApi, versFormulaire, type Champ, type Valeurs } from '@/components/crud/champs'
import { FormulaireChamps } from '@/components/crud/FormulaireChamps'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { estErreurApi, http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'
import { fr, useComptes } from '../comptabilite/api'

type Immo = {
  id: number
  code: string
  libelle: string
  famille_id: number
  famille: { id: number; code: string; libelle: string }
  date_acquisition: string
  date_mise_en_service: string
  valeur_origine: string
  methode: 'lineaire' | 'degressif'
  duree_annees: number
  fournisseur: string | null
  reference_facture: string | null
  date_cession: string | null
  prix_cession: string | null
  ecriture_cession_id: number | null
  cumul_amortissements: string
  vnc: string
}
type LignePlan = { exercice: string; debut: string; fin: string; base: string; dotation: string; cumul: string; vnc: string }

const CHAMPS: Champ[] = [
  { nom: 'code', libelle: 'Code', type: 'texte', requis: true, majuscules: true },
  { nom: 'libelle', libelle: 'Désignation', type: 'texte', requis: true },
  { nom: 'famille_id', libelle: 'Famille', type: 'reference', requis: true, source: { endpoint: '/familles-immobilisation', parDossier: true, libelle: (r) => `${r.code} — ${r.libelle} (${r.duree_annees} ans)` } },
  { nom: 'valeur_origine', libelle: "Valeur d'origine (HT)", type: 'decimal', requis: true },
  { nom: 'date_acquisition', libelle: "Date d'acquisition", type: 'date', requis: true },
  { nom: 'date_mise_en_service', libelle: 'Date de mise en service', type: 'date', requis: true },
  {
    nom: 'methode',
    libelle: 'Méthode (vide = celle de la famille)',
    type: 'liste',
    options: [
      { valeur: 'lineaire', libelle: 'Linéaire' },
      { valeur: 'degressif', libelle: 'Dégressif' },
    ],
  },
  { nom: 'duree_annees', libelle: 'Durée en années (vide = famille)', type: 'nombre' },
  { nom: 'fournisseur', libelle: 'Fournisseur', type: 'texte' },
  { nom: 'reference_facture', libelle: 'Référence facture', type: 'texte' },
]

/** Fiches d'immobilisation : liste, saisie, plan d'amortissement et cession. */
export function ImmobilisationsPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const exercice = useContextStore((s) => s.exercice)
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const [recherche, setRecherche] = useState('')
  const [statut, setStatut] = useState('')
  const [edition, setEdition] = useState<Immo | 'nouveau' | null>(null)
  const [detail, setDetail] = useState<number | null>(null)
  const [aSupprimer, setASupprimer] = useState<Immo | null>(null)

  const liste = useQuery({
    queryKey: ['immobilisations', entreprise.id, exercice?.id, statut],
    queryFn: async () => (await http.get<{ data: Immo[] }>('/immobilisations', { params: { statut: statut || undefined } })).data.data,
  })
  const rafraichir = () => qc.invalidateQueries({ queryKey: ['immobilisations'] })

  const supprimer = useMutation({
    mutationFn: (id: number) => http.delete(`/immobilisations/${id}`),
    onSuccess: async () => {
      toast.success('Fiche supprimée.')
      setASupprimer(null)
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const filtrees = useMemo(() => {
    const t = recherche.trim().toLowerCase()
    return (liste.data ?? []).filter((i) => !t || i.code.toLowerCase().includes(t) || i.libelle.toLowerCase().includes(t))
  }, [liste.data, recherche])

  return (
    <div className="mx-auto max-w-[1400px] space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Fiches d'immobilisation</h1>
          <p className="text-sm text-ink-muted">
            {entreprise.raison_sociale}
            {exercice && ` — cumuls et VNC au ${fr(exercice.date_fin)}`}
          </p>
        </div>
        {ecrireDossier && (
          <Button className="ml-auto" onClick={() => setEdition('nouveau')}>
            <Plus /> Nouvelle immobilisation
          </Button>
        )}
      </div>

      <Card className="overflow-hidden">
        <div className="flex flex-wrap gap-2 border-b border-line p-3">
          <input value={recherche} onChange={(e) => setRecherche(e.target.value)} placeholder="Code ou désignation…" aria-label="Rechercher" className="h-9 w-64 rounded-lg border border-line bg-surface px-3 text-sm outline-none focus:border-accent" />
          <div className="w-40">
            <Select aria-label="Statut" value={statut} onChange={(e) => setStatut(e.target.value)} className="h-9">
              <option value="">Toutes</option>
              <option value="en_service">En service</option>
              <option value="cedee">Cédées</option>
            </Select>
          </div>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
              <tr>
                <th className="px-3 py-2">Code</th>
                <th className="px-3 py-2">Désignation</th>
                <th className="px-3 py-2">Famille</th>
                <th className="px-3 py-2">Mise en service</th>
                <th className="px-3 py-2">Mode</th>
                <th className="px-3 py-2 text-right">Valeur d'origine</th>
                <th className="px-3 py-2 text-right">Amort. cumulés</th>
                <th className="px-3 py-2 text-right">VNC</th>
                <th className="px-3 py-2" />
              </tr>
            </thead>
            <tbody>
              {liste.isPending && (
                <tr>
                  <td colSpan={9} className="py-6 text-center">
                    <Loader2 className="mx-auto animate-spin text-ink-muted" />
                  </td>
                </tr>
              )}
              {filtrees.map((i) => (
                <tr key={i.id} onClick={() => setDetail(i.id)} className={cn('cursor-pointer border-t border-line hover:bg-surface-muted/60', detail === i.id && 'bg-accent-soft/60')}>
                  <td className="px-3 py-2 font-mono">{i.code}</td>
                  <td className="px-3 py-2">
                    {i.libelle}
                    {i.date_cession && (
                      <Badge className="ml-2" ton="alerte">
                        Cédée le {fr(i.date_cession)}
                      </Badge>
                    )}
                  </td>
                  <td className="px-3 py-2 text-ink-muted">{i.famille.libelle}</td>
                  <td className="px-3 py-2 tabular">{fr(i.date_mise_en_service)}</td>
                  <td className="px-3 py-2">{i.methode === 'degressif' ? 'Dégressif' : 'Linéaire'} {i.duree_annees} ans</td>
                  <td className="px-3 py-2 text-right"><Montant valeur={i.valeur_origine} /></td>
                  <td className="px-3 py-2 text-right"><Montant valeur={i.cumul_amortissements} /></td>
                  <td className="px-3 py-2 text-right font-medium"><Montant valeur={i.vnc} /></td>
                  <td className="px-2 py-2" onClick={(e) => e.stopPropagation()}>
                    {ecrireDossier && (
                      <div className="flex justify-end gap-1">
                        <button type="button" onClick={() => setEdition(i)} className="rounded p-1 text-ink-muted hover:text-accent" aria-label={`Modifier ${i.code}`}>
                          <Pencil className="size-4" />
                        </button>
                        <button type="button" onClick={() => setASupprimer(i)} className="rounded p-1 text-ink-muted hover:text-danger" aria-label={`Supprimer ${i.code}`}>
                          <Trash2 className="size-4" />
                        </button>
                      </div>
                    )}
                  </td>
                </tr>
              ))}
              {!liste.isPending && filtrees.length === 0 && (
                <tr>
                  <td colSpan={9} className="px-3 py-10 text-center text-ink-muted">
                    Aucune immobilisation.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </Card>

      {detail !== null && <PanneauPlan id={detail} onFermer={() => setDetail(null)} peutEcrire={ecrireDossier} onModifie={rafraichir} />}
      {edition && <FormulaireImmo immo={edition === 'nouveau' ? null : edition} onFermer={() => setEdition(null)} onEnregistre={rafraichir} />}
      <Confirm
        ouvert={aSupprimer !== null}
        titre="Supprimer la fiche"
        message={`Supprimer l'immobilisation ${aSupprimer?.code ?? ''} ? (impossible si des dotations ou une cession sont comptabilisées)`}
        enCours={supprimer.isPending}
        onConfirmer={() => aSupprimer && supprimer.mutate(aSupprimer.id)}
        onFermer={() => setASupprimer(null)}
      />
    </div>
  )
}

function FormulaireImmo({ immo, onFermer, onEnregistre }: { immo: Immo | null; onFermer: () => void; onEnregistre: () => Promise<void> }) {
  const { register, handleSubmit, watch, setError, formState } = useForm<Valeurs>({
    resolver: zodResolver(schemaDepuisChamps(CHAMPS)) as never,
    defaultValues: versFormulaire(CHAMPS, immo ?? {}),
  })
  const enregistrer = useMutation({
    mutationFn: (d: Record<string, unknown>) => (immo ? http.put(`/immobilisations/${immo.id}`, d) : http.post('/immobilisations', d)),
    onSuccess: async () => {
      toast.success(immo ? 'Fiche modifiée.' : 'Immobilisation créée.')
      await onEnregistre()
      onFermer()
    },
    onError: (e) => {
      const errs = estErreurApi(e) ? e.response?.data?.errors : undefined
      let place = false
      for (const [k, v] of Object.entries(errs ?? {})) {
        if (CHAMPS.some((c) => c.nom === k)) {
          setError(k, { message: v[0] })
          place = true
        }
      }
      if (!place) toast.error(messageErreur(e))
    },
  })

  return (
    <Dialog open onOpenChange={(o) => !o && onFermer()}>
      <DialogContent
        titre={immo ? `Modifier ${immo.code}` : 'Nouvelle immobilisation'}
        description={immo ? 'Après comptabilisation de dotations, seuls la désignation, le fournisseur et la référence restent modifiables.' : undefined}
        taille="lg"
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button type="submit" form="form-immo" disabled={enregistrer.isPending}>
              {enregistrer.isPending && <Loader2 className="animate-spin" />}
              Enregistrer
            </Button>
          </>
        }
      >
        <form id="form-immo" onSubmit={handleSubmit((v) => enregistrer.mutate(versApi(CHAMPS, v)))} noValidate>
          <FormulaireChamps champs={CHAMPS} register={register} watch={watch} errors={formState.errors} />
        </form>
      </DialogContent>
    </Dialog>
  )
}

/** Plan d'amortissement d'une fiche + cession / annulation de cession. */
function PanneauPlan({ id, onFermer, peutEcrire, onModifie }: { id: number; onFermer: () => void; peutEcrire: boolean; onModifie: () => Promise<void> }) {
  const navigate = useNavigate()
  const qc = useQueryClient()
  const [cession, setCession] = useState(false)
  const fiche = useQuery({
    queryKey: ['immobilisations', 'fiche', id],
    queryFn: async () => (await http.get<{ data: Immo & { plan: LignePlan[] } }>(`/immobilisations/${id}`)).data.data,
  })
  const annuler = useMutation({
    mutationFn: () => http.delete(`/immobilisations/${id}/cession`),
    onSuccess: async () => {
      toast.success('Cession annulée.')
      await qc.invalidateQueries({ queryKey: ['immobilisations'] })
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const f = fiche.data

  return (
    <Card className="overflow-hidden">
      <div className="flex flex-wrap items-center gap-3 border-b border-line px-4 py-3">
        <h2 className="font-semibold">
          Plan d'amortissement {f && <span className="font-mono">— {f.code}</span>}
        </h2>
        {f && (
          <span className="text-sm text-ink-muted">
            {f.methode === 'degressif' ? 'Dégressif' : 'Linéaire'} sur {f.duree_annees} ans · VO <Montant valeur={f.valeur_origine} />
          </span>
        )}
        <div className="ml-auto flex gap-2">
          {f && peutEcrire && !f.date_cession && (
            <Button size="sm" variant="outline" onClick={() => setCession(true)}>
              <HandCoins /> Céder / mettre au rebut
            </Button>
          )}
          {f?.date_cession && (
            <>
              {f.ecriture_cession_id && (
                <Button size="sm" variant="outline" onClick={() => navigate(`/comptabilite/saisie?ecriture=${f.ecriture_cession_id}`)}>
                  Écriture de cession
                </Button>
              )}
              {peutEcrire && (
                <Button size="sm" variant="outline" onClick={() => annuler.mutate()} disabled={annuler.isPending}>
                  <Undo2 /> Annuler la cession
                </Button>
              )}
            </>
          )}
          <button type="button" onClick={onFermer} className="p-1 text-ink-muted hover:text-ink" aria-label="Fermer le plan">
            <X className="size-5" />
          </button>
        </div>
      </div>
      {!f ? (
        <Loader2 className="mx-auto my-6 animate-spin text-ink-muted" />
      ) : (
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="px-4 py-2">Exercice</th>
              <th className="px-4 py-2">Période</th>
              <th className="px-4 py-2 text-right">Base</th>
              <th className="px-4 py-2 text-right">Dotation</th>
              <th className="px-4 py-2 text-right">Cumul</th>
              <th className="px-4 py-2 text-right">VNC</th>
            </tr>
          </thead>
          <tbody>
            {f.plan.map((l) => (
              <tr key={l.exercice} className="border-t border-line">
                <td className="px-4 py-1.5 font-medium">{l.exercice}</td>
                <td className="px-4 py-1.5 text-ink-muted tabular">
                  {fr(l.debut)} → {fr(l.fin)}
                </td>
                <td className="px-4 py-1.5 text-right"><Montant valeur={l.base} /></td>
                <td className="px-4 py-1.5 text-right font-medium"><Montant valeur={l.dotation} /></td>
                <td className="px-4 py-1.5 text-right"><Montant valeur={l.cumul} /></td>
                <td className="px-4 py-1.5 text-right"><Montant valeur={l.vnc} /></td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {cession && f && (
        <DialogueCession
          immo={f}
          onFermer={() => setCession(false)}
          onFait={async () => {
            await qc.invalidateQueries({ queryKey: ['immobilisations'] })
            await onModifie()
          }}
        />
      )}
    </Card>
  )
}

function DialogueCession({ immo, onFermer, onFait }: { immo: Immo; onFermer: () => void; onFait: () => Promise<void> }) {
  const comptes = useComptes()
  const exercice = useContextStore((s) => s.exercice)
  const [date, setDate] = useState(() => {
    const aujourdhui = new Date().toISOString().slice(0, 10)
    return exercice && aujourdhui > exercice.date_fin ? exercice.date_fin : aujourdhui
  })
  const [prix, setPrix] = useState('0')
  const [compte, setCompte] = useState('')
  const [erreurs, setErreurs] = useState<Record<string, string>>({})

  const ceder = useMutation({
    mutationFn: async () =>
      (await http.post<{ data: { vnc: string; resultat: string } }>(`/immobilisations/${immo.id}/ceder`, {
        date_cession: date,
        prix_cession: prix.replace(/\s/g, '').replace(',', '.') || '0',
        compte_contrepartie_id: compte ? Number(compte) : null,
      })).data.data,
    onSuccess: async (r) => {
      const res = Number(r.resultat)
      toast.success(`Cession enregistrée : VNC ${r.vnc}, ${res >= 0 ? 'plus' : 'moins'}-value ${r.resultat.replace('-', '')}. Écritures au brouillard.`)
      await onFait()
      onFermer()
    },
    onError: (e) => {
      const errs = estErreurApi(e) ? e.response?.data?.errors : undefined
      if (errs) setErreurs(Object.fromEntries(Object.entries(errs).map(([k, v]) => [k, v[0] ?? ''])))
      else toast.error(messageErreur(e))
    },
  })

  return (
    <Dialog open onOpenChange={(o) => !o && onFermer()}>
      <DialogContent
        titre={`Céder ${immo.code} — ${immo.libelle}`}
        description="Une dotation complémentaire jusqu'à la date de cession et l'écriture de sortie (plus ou moins-value) sont générées au brouillard."
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button onClick={() => ceder.mutate()} disabled={ceder.isPending}>
              {ceder.isPending && <Loader2 className="animate-spin" />}
              Enregistrer la cession
            </Button>
          </>
        }
      >
        <div className="grid gap-3 sm:grid-cols-2">
          <div className="space-y-1">
            <Label htmlFor="c-date">Date de cession</Label>
            <Input id="c-date" type="date" value={date} onChange={(e) => setDate(e.target.value)} aria-invalid={!!erreurs.date_cession} />
            {erreurs.date_cession && <p className="text-xs text-danger">{erreurs.date_cession}</p>}
          </div>
          <div className="space-y-1">
            <Label htmlFor="c-prix">Prix de cession (0 = mise au rebut)</Label>
            <Input id="c-prix" inputMode="decimal" className="text-right tabular" value={prix} onChange={(e) => setPrix(e.target.value)} />
          </div>
          {Number(prix.replace(',', '.')) > 0 && (
            <div className="space-y-1 sm:col-span-2">
              <Label htmlFor="c-compte">Compte qui reçoit le prix</Label>
              <Select id="c-compte" value={compte} onChange={(e) => setCompte(e.target.value)} aria-invalid={!!erreurs.compte_contrepartie_id}>
                <option value="">Choisir…</option>
                {comptes.data?.filter((c) => !c.collectif && (c.numero.startsWith('5') || c.numero.startsWith('46'))).map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.numero} — {c.libelle}
                  </option>
                ))}
              </Select>
              {erreurs.compte_contrepartie_id && <p className="text-xs text-danger">{erreurs.compte_contrepartie_id}</p>}
            </div>
          )}
          {erreurs.compte && <p className="text-xs text-danger sm:col-span-2">{erreurs.compte}</p>}
        </div>
      </DialogContent>
    </Dialog>
  )
}
