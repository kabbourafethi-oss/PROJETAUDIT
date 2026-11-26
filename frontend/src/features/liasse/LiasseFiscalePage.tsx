import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCheck, Eraser, FileDown, FileSpreadsheet, Loader2, LockOpen, Settings2, ShieldCheck, X } from 'lucide-react'
import { useMemo, useState } from 'react'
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
  formulaire: string
  code: string
  libelle: string
  type: string
  niveau: number
  parent_code: string | null
  calcul: string
  sens: 'debit' | 'credit'
  plages: string | null
  formule: string | null
  calcule: string
  n: string
  saisie: boolean
  n1: string | null
}

type Reponse = {
  liasse: { id: number; statut: 'brouillon' | 'validee'; validee_le: string | null; exercice: string; exercice_precedent: string | null }
  formulaires: Record<string, string>
  lignes: Ligne[]
}

type Controle = { libelle: string; gauche: string; droite: string; ecart: string; ok: boolean }

const TYPES_SAISIS = ['SAISIE_MANUELLE', 'COMPTE_SAISIE', 'FORMULE_SAISIE']
const TYPE_COURT: Record<string, string> = {
  RUBRIQUE: 'Rubrique',
  COMPTE: 'Compte',
  SAISIE_MANUELLE: 'Saisie',
  COMPTE_SAISIE: 'Compte / saisie',
  FORMULE: 'Formule',
  FORMULE_SAISIE: 'Formule / saisie',
}
const CALCULS: Record<string, string> = {
  solde: 'Solde de clôture des comptes',
  mouvement: "Mouvements de l'exercice",
  variation: 'Variation (clôture − ouverture)',
  total: 'Formule',
  total_positif: 'Formule bornée à sup(x ; 0)',
  total_negatif: 'Formule bornée à inf(x ; 0)',
  tresorerie_debut: "Trésorerie d'ouverture",
  tresorerie_fin: 'Trésorerie de clôture',
  saisie: 'Saisie manuelle',
}

/**
 * Liasse fiscale → Saisie et calcul : formulaires F6001 à F6005 de l'exercice (structure Kompta),
 * valeurs calculées sur les comptes ou saisies, contrôle de cohérence, validation et export.
 */
export function LiasseFiscalePage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const exercice = useContextStore((s) => s.exercice)
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const [formulaire, setFormulaire] = useState('actif')
  const [recherche, setRecherche] = useState('')
  const [controles, setControles] = useState<Controle[] | null>(null)
  const [effacer, setEffacer] = useState(false)
  const [parametrage, setParametrage] = useState<Ligne | null>(null)

  const cle = ['liasse', entreprise.id, exercice?.id]
  const requete = useQuery({
    queryKey: [...cle, formulaire],
    queryFn: async () => (await http.get<{ data: Reponse }>('/liasse', { params: { formulaire } })).data.data,
  })
  const data = requete.data
  const modifiable = ecrireDossier && data?.liasse.statut === 'brouillon'
  const rafraichir = () => qc.invalidateQueries({ queryKey: cle })

  const controle = useMutation({
    mutationFn: async () => (await http.get<{ data: { controles: Controle[] } }>('/liasse/controle')).data.data.controles,
    onSuccess: setControles,
    onError: (e) => toast.error(messageErreur(e)),
  })
  const action = useMutation({
    mutationFn: (a: 'valider' | 'rouvrir' | 'effacer-saisies') => http.post(`/liasse/${a}`),
    onSuccess: async (_, a) => {
      toast.success({ valider: 'Liasse validée.', rouvrir: 'Liasse rouverte.', 'effacer-saisies': 'Saisies effacées.' }[a])
      setEffacer(false)
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const saisir = useMutation({
    mutationFn: ({ code, valeur }: { code: string; valeur: string | null }) => http.put(`/liasse/saisies/${code}`, { valeur }),
    onSuccess: () => rafraichir(),
    onError: (e) => toast.error(messageErreur(e)),
  })

  const lignes = useMemo(() => {
    const q = recherche.trim().toLowerCase()
    return (data?.lignes ?? []).filter((l) => !q || l.code.toLowerCase().includes(q) || l.libelle.toLowerCase().includes(q))
  }, [data, recherche])

  return (
    <div className="mx-auto max-w-6xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Liasse fiscale</h1>
          <p className="text-sm text-ink-muted">
            {entreprise.raison_sociale} — exercice {data?.liasse.exercice ?? exercice?.code}
            {data?.liasse.exercice_precedent && ` (comparatif ${data.liasse.exercice_precedent})`}. Les valeurs sont recalculées sur les écritures ; les saisies remplacent le calcul.
          </p>
        </div>
        {data && (
          <Badge className="ml-auto" ton={data.liasse.statut === 'validee' ? 'succes' : 'alerte'}>
            {data.liasse.statut === 'validee' ? 'Validée' : 'Brouillon'}
          </Badge>
        )}
      </div>

      <div className="flex flex-wrap items-center gap-2">
        <Button variant="outline" onClick={() => controle.mutate()} disabled={controle.isPending}>
          {controle.isPending ? <Loader2 className="animate-spin" /> : <ShieldCheck />} Contrôle de cohérence
        </Button>
        <Button variant="outline" onClick={() => telechargerEtat('/liasse/export', { formulaire }, 'xlsx')}>
          <FileSpreadsheet /> Excel
        </Button>
        <Button variant="outline" onClick={() => telechargerEtat('/liasse/export', { formulaire }, 'pdf')}>
          <FileDown /> PDF
        </Button>
        {ecrireDossier && data?.liasse.statut === 'brouillon' && (
          <>
            <Button variant="ghost" onClick={() => setEffacer(true)}>
              <Eraser /> Effacer les saisies
            </Button>
            <Button className="ml-auto" onClick={() => action.mutate('valider')} disabled={action.isPending}>
              <CheckCheck /> Valider la liasse
            </Button>
          </>
        )}
        {ecrireDossier && data?.liasse.statut === 'validee' && (
          <Button variant="outline" className="ml-auto" onClick={() => action.mutate('rouvrir')} disabled={action.isPending}>
            <LockOpen /> Rouvrir
          </Button>
        )}
      </div>

      <div className="flex flex-wrap items-center gap-1 border-b border-line">
        {Object.entries(data?.formulaires ?? { actif: 'Actif — Bilan' }).map(([cleF, libelle]) => (
          <button
            key={cleF}
            onClick={() => setFormulaire(cleF)}
            className={cn('-mb-px border-b-2 px-3 py-2 text-sm', cleF === formulaire ? 'border-accent font-medium text-accent' : 'border-transparent text-ink-muted hover:text-ink')}
          >
            {libelle}
          </button>
        ))}
        <Input placeholder="Rechercher un code ou un libellé…" value={recherche} onChange={(e) => setRecherche(e.target.value)} className="mb-1 ml-auto w-64" />
      </div>

      <Card className="overflow-x-auto">
        {requete.isLoading ? (
          <Loader2 className="mx-auto my-10 animate-spin text-ink-muted" />
        ) : (
          <table className="w-full text-sm">
            <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
              <tr>
                <th className="px-3 py-2">Code</th>
                <th className="px-3 py-2">Libellé</th>
                <th className="px-3 py-2">Type</th>
                <th className="w-44 px-3 py-2 text-right">Exercice N</th>
                <th className="w-36 px-3 py-2 text-right">N−1</th>
                {ecrireDossier && <th className="w-10 px-2 py-2" />}
              </tr>
            </thead>
            <tbody>
              {lignes.map((l) => (
                <tr key={l.id} className={cn('border-t border-line', l.niveau === 0 && l.type === 'RUBRIQUE' && 'bg-surface-muted/50 font-medium')}>
                  <td className="whitespace-nowrap px-3 py-1.5 font-mono text-xs text-ink-muted">{l.code}</td>
                  <td className={cn('px-3 py-1.5', l.niveau > 0 && 'pl-8')}>{l.libelle}</td>
                  <td className="whitespace-nowrap px-3 py-1.5 text-xs text-ink-muted">{TYPE_COURT[l.type] ?? l.type}</td>
                  <td className="px-3 py-1 text-right">
                    <CelluleValeur key={`${l.n}|${l.saisie}`} ligne={l} modifiable={!!modifiable} onSaisir={(valeur) => saisir.mutate({ code: l.code, valeur })} />
                  </td>
                  <td className="px-3 py-1.5 text-right text-ink-muted">{l.n1 === null ? '—' : <Montant valeur={l.n1} masquerZero />}</td>
                  {ecrireDossier && (
                    <td className="px-2 py-1">
                      <button title="Paramétrage de la ligne" onClick={() => setParametrage(l)} className="rounded p-1 text-ink-muted hover:bg-surface-muted hover:text-ink">
                        <Settings2 className="size-4" />
                      </button>
                    </td>
                  )}
                </tr>
              ))}
              {lignes.length === 0 && (
                <tr>
                  <td colSpan={6} className="px-3 py-8 text-center text-ink-muted">
                    Aucune ligne.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        )}
      </Card>

      {controles && (
        <Dialog open onOpenChange={(v) => !v && setControles(null)}>
          <DialogContent titre="Contrôle de cohérence" taille="lg" pied={<Button onClick={() => setControles(null)}>Fermer</Button>}>
            <ul className="space-y-2 text-sm">
              {controles.map((c) => (
                <li key={c.libelle} className={cn('rounded-lg px-3 py-2', c.ok ? 'bg-emerald-500/10' : 'bg-danger/10')}>
                  <div className={cn('font-medium', c.ok ? 'text-emerald-700 dark:text-emerald-400' : 'text-danger')}>
                    {c.ok ? '✓' : '✗'} {c.libelle}
                  </div>
                  {!c.ok && !c.libelle.startsWith('Comptes') && (
                    <div className="mt-1 text-xs text-ink-muted">
                      <Montant valeur={c.gauche} /> contre <Montant valeur={c.droite} /> — écart <Montant valeur={c.ecart} />
                    </div>
                  )}
                </li>
              ))}
            </ul>
          </DialogContent>
        </Dialog>
      )}

      <Confirm
        ouvert={effacer}
        titre="Effacer les saisies"
        message="Toutes les valeurs saisies ou forcées de la liasse de l'exercice sont supprimées ; les lignes reprennent leur valeur calculée."
        libelleAction="Effacer"
        enCours={action.isPending}
        onConfirmer={() => action.mutate('effacer-saisies')}
        onFermer={() => setEffacer(false)}
      />
      {parametrage && <DialogueParametrage ligne={parametrage} onFermer={() => setParametrage(null)} onEnregistre={rafraichir} />}
    </div>
  )
}

/** Valeur N : saisissable directement pour les lignes de saisie, forçable (double-clic) pour les autres. */
function CelluleValeur({ ligne, modifiable, onSaisir }: { ligne: Ligne; modifiable: boolean; onSaisir: (valeur: string | null) => void }) {
  const [edition, setEdition] = useState(false)
  const [valeur, setValeur] = useState(ligne.n)
  const saisissable = TYPES_SAISIS.includes(ligne.type) || ligne.calcul === 'saisie'

  if (modifiable && (saisissable || edition)) {
    return (
      <div className="flex items-center justify-end gap-1">
        <Input
          aria-label={`Valeur ${ligne.code}`}
          value={valeur}
          onFocus={(e) => e.target.select()}
          onChange={(e) => setValeur(e.target.value)}
          onBlur={() => {
            setEdition(false)
            const v = valeur.replace(/\s/g, '').replace(',', '.')
            if (v !== ligne.n) onSaisir(v === '' ? null : v)
          }}
          onKeyDown={(e) => e.key === 'Enter' && (e.target as HTMLInputElement).blur()}
          className={cn('h-8 w-36 text-right tabular-nums', ligne.saisie && 'border-accent')}
        />
      </div>
    )
  }

  return (
    <div className="flex items-center justify-end gap-1" onDoubleClick={() => modifiable && setEdition(true)} title={modifiable ? 'Double-clic pour forcer la valeur' : undefined}>
      {ligne.saisie && !saisissable && (
        <>
          <span className="text-xs text-accent" title={`Valeur calculée : ${ligne.calcule}`}>
            forcée
          </span>
          {modifiable && (
            <button title="Revenir à la valeur calculée" onClick={() => onSaisir(null)} className="rounded p-0.5 text-ink-muted hover:text-danger">
              <X className="size-3.5" />
            </button>
          )}
        </>
      )}
      <Montant valeur={ligne.n} masquerZero />
    </div>
  )
}

function DialogueParametrage({ ligne, onFermer, onEnregistre }: { ligne: Ligne; onFermer: () => void; onEnregistre: () => void }) {
  const [calcul, setCalcul] = useState(ligne.calcul)
  const [sens, setSens] = useState(ligne.sens)
  const [plages, setPlages] = useState(ligne.plages ?? '')
  const [formule, setFormule] = useState(ligne.formule ?? '')
  const estFormule = calcul.startsWith('total')
  const sansDefinition = calcul === 'saisie' || calcul.startsWith('tresorerie')

  const enregistrer = useMutation({
    mutationFn: () => http.put(`/liasse/lignes/${ligne.id}`, { calcul, sens, plages: plages || null, formule: formule || null }),
    onSuccess: () => {
      toast.success('Paramétrage enregistré.')
      onEnregistre()
      onFermer()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  return (
    <Dialog open onOpenChange={(v) => !v && onFermer()}>
      <DialogContent
        titre={`Paramétrage — ${ligne.code}`}
        description={ligne.libelle}
        taille="lg"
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
            <Label htmlFor="lp-calcul">Calcul</Label>
            <Select id="lp-calcul" value={calcul} onChange={(e) => setCalcul(e.target.value)}>
              {Object.entries(CALCULS).map(([k, v]) => (
                <option key={k} value={k}>
                  {v}
                </option>
              ))}
            </Select>
          </div>
          <div className="space-y-1">
            <Label htmlFor="lp-sens">Sens</Label>
            <Select id="lp-sens" value={sens} onChange={(e) => setSens(e.target.value as 'debit' | 'credit')} disabled={estFormule || sansDefinition}>
              <option value="debit">Débit − crédit</option>
              <option value="credit">Crédit − débit</option>
            </Select>
          </div>
          {estFormule ? (
            <div className="space-y-1 sm:col-span-2">
              <Label htmlFor="lp-formule">Formule</Label>
              <Input id="lp-formule" value={formule} onChange={(e) => setFormule(e.target.value)} className="font-mono" />
              <p className="text-xs text-ink-muted">Codes de la liasse additionnés ou soustraits, par exemple F60010003+F60010012-F60010021.</p>
            </div>
          ) : (
            !sansDefinition && (
              <div className="space-y-1 sm:col-span-2">
                <Label htmlFor="lp-plages">Comptes</Label>
                <Input id="lp-plages" value={plages} onChange={(e) => setPlages(e.target.value)} className="font-mono" />
                <p className="text-xs text-ink-muted">Préfixes ou plages séparés par des virgules : « 22:23, -282, 41(D) ». (D) / (C) : comptes à solde débiteur / créditeur.</p>
              </div>
            )
          )}
        </div>
      </DialogContent>
    </Dialog>
  )
}
