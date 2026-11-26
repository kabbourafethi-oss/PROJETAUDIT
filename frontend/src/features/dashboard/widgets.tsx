import { useQuery } from '@tanstack/react-query'
import { ChevronDown, ChevronUp, GripVertical } from 'lucide-react'
import { lazy, Suspense, useState, type ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { Card, Skeleton } from '@/components/ui/card'
import { Badge } from '@/components/ui/select'
import { http } from '@/lib/http'
import { cn, initiales } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'
import { useCaResultat, useEcheancier, useLettrage, useReleves, type Perimetre } from './api'
import { WIDGETS, type IdWidget } from './catalogue'

// Recharts n'est chargé qu'à l'affichage du graphique
const GraphiqueCaResultat = lazy(() => import('./GraphiqueCaResultat').then((m) => ({ default: m.GraphiqueCaResultat })))

/** Cadre commun d'un widget : titre, poignée de déplacement en mode personnalisation. */
export function CadreWidget({ id, edition, action, children }: { id: IdWidget; edition: boolean; action?: ReactNode; children: ReactNode }) {
  const { titre, icone: Icone } = WIDGETS[id]
  return (
    <Card className="flex h-full flex-col overflow-hidden" data-visite={`widget-${id}`}>
      <div className={cn('flex items-center gap-2 border-b border-line px-4 py-2.5', edition && 'poignee cursor-move bg-accent-soft/40')}>
        {edition && <GripVertical className="size-4 text-ink-muted" aria-hidden />}
        <Icone className="size-4 text-accent" aria-hidden />
        <h2 className="text-sm font-semibold">{titre}</h2>
        <div className="ml-auto">{action}</div>
      </div>
      <div className="min-h-0 flex-1 overflow-y-auto p-4">{children}</div>
    </Card>
  )
}

function Avatar({ nom, couleur }: { nom: string; couleur: string | null }) {
  return (
    <span className="flex size-7 shrink-0 items-center justify-center rounded-full text-[10px] font-semibold text-white" style={{ background: couleur ?? 'var(--accent)' }} aria-hidden>
      {initiales(nom)}
    </span>
  )
}

const Chargement = () => (
  <div className="space-y-2">
    {[0, 1, 2].map((i) => (
      <Skeleton key={i} className="h-8 w-full" />
    ))}
  </div>
)

const fr = (d: string | null) => (d ? d.split('-').reverse().join('/') : '—')

/** Ouvre un dossier dans le contexte puis navigue vers l'écran demandé. */
function LienDossier({ dossier, vers, children }: { dossier: { entreprise_id: number; code: string; raison_sociale: string; couleur?: string | null }; vers: string; children: ReactNode }) {
  const choisir = useContextStore((s) => s.choisirEntreprise)
  return (
    <Link to={vers} onClick={() => choisir({ id: dossier.entreprise_id, code: dossier.code, raison_sociale: dossier.raison_sociale, couleur: dossier.couleur ?? null })} className="flex min-w-0 flex-1 items-center gap-2 hover:text-accent">
      {children}
    </Link>
  )
}

/* ---------------------------------------------------------------- Relevés */

export function WidgetReleves({ perimetre, edition }: { perimetre: Perimetre; edition: boolean }) {
  const { data, isPending } = useReleves(perimetre)
  const [ouvert, setOuvert] = useState(true)

  return (
    <CadreWidget id="releves" edition={edition}>
      {isPending || !data ? (
        <Chargement />
      ) : (
        <div className="space-y-3">
          <div className="flex flex-wrap gap-2">
            <Badge ton={data.releves_non_traites ? 'alerte' : 'succes'}>{data.releves_non_traites} relevé(s) non traité(s)</Badge>
            <Badge ton={data.lignes_a_rapprocher ? 'alerte' : 'succes'}>{data.lignes_a_rapprocher} ligne(s) à rapprocher</Badge>
          </div>
          <ul className="divide-y divide-line text-sm">
            {data.par_dossier.map((d) => (
              <li key={d.entreprise_id} className="flex items-center gap-3 py-1.5">
                <LienDossier dossier={d} vers="/releves/generation">
                  <Avatar nom={d.raison_sociale} couleur={d.couleur} />
                  <span className="min-w-0 flex-1 truncate">{d.raison_sociale}</span>
                </LienDossier>
                <span className="text-xs text-ink-muted">{d.releves} relevé(s) · {fr(d.dernier_releve)}</span>
                <span className="w-16 text-right font-medium tabular">{d.lignes}</span>
              </li>
            ))}
            {data.par_dossier.length === 0 && <li className="py-3 text-ink-muted">Tous les relevés sont traités.</li>}
          </ul>
          {data.sans_releve.length > 0 && (
            <div className="rounded-lg border border-line p-2.5">
              <button type="button" onClick={() => setOuvert((o) => !o)} className="flex w-full items-center gap-2 text-left text-xs font-medium" aria-expanded={ouvert}>
                Sans relevé depuis plus de {data.seuil_jours} jours ({data.sans_releve.length})
                {ouvert ? <ChevronUp className="ml-auto size-4" /> : <ChevronDown className="ml-auto size-4" />}
              </button>
              {ouvert && (
                <div className="mt-2 flex flex-wrap gap-1.5">
                  {data.sans_releve.slice(0, 8).map((d) => (
                    <Badge key={d.entreprise_id} title={d.raison_sociale}>
                      {d.code} · {d.jours === null ? 'aucun' : `${d.jours} j`}
                    </Badge>
                  ))}
                  {data.sans_releve.length > 8 && <Badge ton="accent">+{data.sans_releve.length - 8}</Badge>}
                </div>
              )}
            </div>
          )}
        </div>
      )}
    </CadreWidget>
  )
}

/* ---------------------------------------------------------------- Lettrage */

const CATEGORIES = [
  { cle: 'clients', libelle: 'Clients', couleur: 'bg-serie-1' },
  { cle: 'fournisseurs', libelle: 'Fournisseurs', couleur: 'bg-serie-2' },
  { cle: 'debiteurs_crediteurs', libelle: 'Débiteurs / créditeurs', couleur: 'bg-serie-3' },
] as const

export function WidgetLettrage({ perimetre, edition }: { perimetre: Perimetre; edition: boolean }) {
  const { data, isPending } = useLettrage(perimetre)

  return (
    <CadreWidget id="lettrage" edition={edition} action={<Link to="/comptabilite/lettrage" className="text-xs text-accent hover:underline">Ouvrir le lettrage</Link>}>
      {isPending || !data ? (
        <Chargement />
      ) : (
        <div className="space-y-3">
          <div className="grid grid-cols-3 gap-2">
            {CATEGORIES.map((c) => (
              <div key={c.cle} className="rounded-lg bg-surface-muted p-2.5">
                <p className="flex items-center gap-1.5 text-xs text-ink-muted">
                  <span className={cn('size-2 rounded-sm', c.couleur)} aria-hidden /> {c.libelle}
                </p>
                <p className="mt-1 text-xl font-semibold">{data.categories[c.cle].toLocaleString('fr-FR')}</p>
              </div>
            ))}
          </div>
          <p className="text-xs text-ink-muted">
            {data.dossiers_concernes} dossier(s) à lettrer sur {data.dossiers_total}
          </p>
          <ul className="divide-y divide-line text-sm">
            {data.par_dossier.slice(0, 12).map((d) => (
              <li key={d.entreprise_id} className="py-1.5">
                <div className="flex items-center gap-3">
                  <LienDossier dossier={d} vers="/comptabilite/lettrage">
                    <Avatar nom={d.raison_sociale} couleur={d.couleur} />
                    <span className="min-w-0 flex-1 truncate">{d.raison_sociale}</span>
                  </LienDossier>
                  <span className="text-xs text-ink-muted">{d.comptes} compte(s)</span>
                  <span className="w-14 text-right font-medium tabular">{d.lignes}</span>
                </div>
                {/* Barre segmentée fine (8 px) : parts par catégorie, légende ci-dessus */}
                <div
                  className="ml-10 mt-1 flex h-2 gap-0.5 overflow-hidden rounded-full"
                  role="img"
                  aria-label={CATEGORIES.map((c) => `${c.libelle} ${d[c.cle]}`).join(', ')}
                  title={CATEGORIES.map((c) => `${c.libelle} : ${d[c.cle]}`).join(' · ')}
                >
                  {CATEGORIES.filter((c) => d[c.cle] > 0).map((c) => (
                    <span key={c.cle} className={cn('h-full first:rounded-l-full last:rounded-r-full', c.couleur)} style={{ flexGrow: d[c.cle] }} />
                  ))}
                </div>
              </li>
            ))}
            {data.par_dossier.length === 0 && <li className="py-3 text-ink-muted">Rien à lettrer.</li>}
          </ul>
        </div>
      )}
    </CadreWidget>
  )
}

/* ---------------------------------------------------------------- CA / résultat */

export function WidgetCa({ edition }: { edition: boolean }) {
  const entreprise = useContextStore((s) => s.entreprise)
  const { data, isPending } = useCaResultat()

  return (
    <CadreWidget id="ca" edition={edition} action={entreprise && <span className="text-xs text-ink-muted">{entreprise.raison_sociale}</span>}>
      {!entreprise ? (
        <p className="py-6 text-center text-sm text-ink-muted">Ouvrez un dossier pour voir son chiffre d'affaires et son résultat.</p>
      ) : isPending || !data ? (
        <Chargement />
      ) : (
        <Suspense fallback={<Chargement />}>
          <GraphiqueCaResultat donnees={data} />
        </Suspense>
      )}
    </CadreWidget>
  )
}

/* ---------------------------------------------------------------- Échéancier */

export function WidgetEcheancier({ perimetre, edition }: { perimetre: Perimetre; edition: boolean }) {
  const { data, isPending } = useEcheancier(perimetre)

  return (
    <CadreWidget id="echeancier" edition={edition}>
      {isPending || !data ? (
        <Chargement />
      ) : (
        <ul className="divide-y divide-line text-sm">
          {data.echeances.map((e) => (
            <li key={`${e.code}-${e.date}`} className="flex items-center gap-3 py-2">
              <span className={cn('w-14 shrink-0 rounded-lg py-1 text-center text-xs font-semibold', e.jours <= 7 ? 'bg-danger/10 text-danger' : 'bg-accent-soft text-accent')}>
                {e.date.slice(8, 10)}/{e.date.slice(5, 7)}
              </span>
              <span className="min-w-0 flex-1">
                <span className="block truncate">{e.libelle}</span>
                <span className="text-xs text-ink-muted">
                  {e.jours === 0 ? "aujourd'hui" : `dans ${e.jours} jour(s)`} · {data.dossiers} dossier(s)
                </span>
              </span>
            </li>
          ))}
          {data.echeances.length === 0 && <li className="py-3 text-ink-muted">Aucune échéance proche.</li>}
        </ul>
      )}
    </CadreWidget>
  )
}

/* ---------------------------------------------------------------- Documents envoyés par client */

type EnvoiClient = { entreprise_id: number; entreprise: string; code: string; envoyes: number; a_traiter: number; dernier_envoi: string | null }

export function WidgetDocuments({ perimetre, edition }: { perimetre: Perimetre; edition: boolean }) {
  const [periode, setPeriode] = useState<'exercice' | 'mois'>('exercice')
  const { data, isPending } = useQuery({
    queryKey: ['dashboard', 'documents-clients', perimetre, periode],
    queryFn: async () => (await http.get<{ data: EnvoiClient[] }>('/dashboard/documents-clients', { params: { scope: perimetre, periode } })).data.data,
  })

  return (
    <CadreWidget
      id="documents"
      edition={edition}
      action={
        <select aria-label="Période" value={periode} onChange={(e) => setPeriode(e.target.value as 'exercice' | 'mois')} className="rounded-md border border-line bg-surface px-1.5 py-0.5 text-xs">
          <option value="exercice">Depuis le 1er janvier</option>
          <option value="mois">Ce mois-ci</option>
        </select>
      }
    >
      {isPending || !data ? (
        <Chargement />
      ) : (
        <ul className="divide-y divide-line text-sm">
          {data.map((d) => (
            <li key={d.entreprise_id} className="flex items-center gap-3 py-1.5">
              <LienDossier dossier={{ entreprise_id: d.entreprise_id, code: d.code, raison_sociale: d.entreprise }} vers="/comptabilite/traitement-document">
                <Avatar nom={d.entreprise} couleur={null} />
                <span className="min-w-0 flex-1 truncate">{d.entreprise}</span>
              </LienDossier>
              <span className="text-xs text-ink-muted">{d.envoyes} envoyée(s) · {fr(d.dernier_envoi?.slice(0, 10) ?? null)}</span>
              <Badge ton={d.a_traiter ? 'alerte' : 'succes'}>{d.a_traiter} à traiter</Badge>
            </li>
          ))}
          {data.length === 0 && <li className="py-3 text-ink-muted">Aucun document envoyé par vos clients sur cette période.</li>}
        </ul>
      )}
    </CadreWidget>
  )
}

/* ---------------------------------------------------------------- Mes tâches */

type ResumeTaches = {
  ouvertes: number
  en_retard: number
  aujourdhui: number
  cette_semaine: number
  prochaines: { id: number; titre: string; echeance: string | null; en_retard: boolean; priorite: string; dossier: { raison_sociale: string } | null }[]
}

export function WidgetTaches({ edition }: { edition: boolean }) {
  const { data, isPending } = useQuery({ queryKey: ['taches', 'resume'], queryFn: async () => (await http.get<{ data: ResumeTaches }>('/taches/resume')).data.data })
  const compteurs = data
    ? [
        { libelle: 'en retard', valeur: data.en_retard, ton: data.en_retard ? 'text-danger' : '' },
        { libelle: 'aujourd’hui', valeur: data.aujourdhui, ton: '' },
        { libelle: 'cette semaine', valeur: data.cette_semaine, ton: '' },
        { libelle: 'ouvertes', valeur: data.ouvertes, ton: '' },
      ]
    : []

  return (
    <CadreWidget id="taches" edition={edition} action={<Link to="/taches" className="text-xs text-accent hover:underline">Voir les tâches</Link>}>
      {isPending || !data ? (
        <Chargement />
      ) : (
        <div className="space-y-3">
          <div className="grid grid-cols-4 gap-2">
            {compteurs.map((c) => (
              <div key={c.libelle} className="rounded-lg bg-surface-muted p-2 text-center">
                <p className={cn('text-xl font-semibold', c.ton)}>{c.valeur}</p>
                <p className="text-[11px] text-ink-muted">{c.libelle}</p>
              </div>
            ))}
          </div>
          <ul className="divide-y divide-line text-sm">
            {data.prochaines.map((t) => (
              <li key={t.id} className="flex items-center gap-2 py-1.5">
                <Link to={`/taches?tache=${t.id}`} className="min-w-0 flex-1 truncate hover:text-accent">
                  {t.titre}
                  {t.dossier && <span className="text-xs text-ink-muted"> · {t.dossier.raison_sociale}</span>}
                </Link>
                <span className={cn('text-xs', t.en_retard ? 'font-medium text-danger' : 'text-ink-muted')}>{fr(t.echeance)}</span>
              </li>
            ))}
            {data.prochaines.length === 0 && <li className="py-3 text-ink-muted">Aucune tâche ouverte qui vous est assignée.</li>}
          </ul>
        </div>
      )}
    </CadreWidget>
  )
}

/* ---------------------------------------------------------------- Modules à venir */

export function WidgetAVenir({ id, edition, phase, texte }: { id: 'documents' | 'taches'; edition: boolean; phase: number; texte: string }) {
  return (
    <CadreWidget id={id} edition={edition}>
      <div className="flex h-full flex-col items-center justify-center gap-2 py-4 text-center text-sm text-ink-muted">
        <p>{texte}</p>
        <Badge>Disponible en phase {phase}</Badge>
      </div>
    </CadreWidget>
  )
}
