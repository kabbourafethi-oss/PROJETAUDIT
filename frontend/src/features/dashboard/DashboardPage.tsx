import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { FileInput, Link2, Megaphone, RotateCcw, Save, Settings2, SlidersHorizontal, Sparkles, TrendingUp, X } from 'lucide-react'
import { useMemo, useState, type ReactNode } from 'react'
import { Responsive, WidthProvider, type Layout } from 'react-grid-layout'
import 'react-grid-layout/css/styles.css'
import 'react-resizable/css/styles.css'
import { toast } from 'sonner'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card, Skeleton } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label } from '@/components/ui/input'
import { useDroits } from '@/lib/droits'
import { http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'
import { useAnnonces, useDisposition, useKpis, type Annonce, type Disposition, type Perimetre } from './api'
import { completerDisposition, DISPOSITION_DEFAUT, WIDGETS, type IdWidget } from './catalogue'
import { VisiteGuidee, type EtapeVisite } from './VisiteGuidee'
import { WidgetCa, WidgetDocuments, WidgetEcheancier, WidgetLettrage, WidgetReleves, WidgetTaches } from './widgets'

const Grille = WidthProvider(Responsive)

const ETAPES: EtapeVisite[] = [
  { cible: 'perimetre', titre: 'Tous les dossiers ou dossier en cours', texte: 'Basculez entre la vue du portefeuille complet et celle du dossier choisi dans la barre du haut.' },
  { cible: 'kpis', titre: 'Indicateurs clés', texte: 'Pièces à traiter, lignes à lettrer et résultat de l’exercice du dossier ouvert.' },
  { cible: 'widget-releves', titre: 'Relevés bancaires', texte: 'Les dossiers qui ont des lignes à rapprocher, et ceux qui n’ont pas reçu de relevé depuis longtemps.' },
  { cible: 'widget-lettrage', titre: 'Lettrage', texte: 'Le reste à lettrer par dossier : clients, fournisseurs et autres tiers. Cliquez sur un dossier pour l’ouvrir.' },
  { cible: 'widget-ca', titre: "Chiffre d'affaires et résultat", texte: 'L’évolution mensuelle du dossier ouvert, comparée à l’exercice précédent.' },
  { cible: 'widget-echeancier', titre: 'Échéancier fiscal', texte: 'Les prochaines échéances déclaratives (paramétrables par le cabinet).' },
  { cible: 'personnaliser', titre: 'Personnaliser', texte: 'Déplacez, redimensionnez ou masquez les widgets : la disposition est enregistrée pour vous.' },
]

/**
 * Tableau de bord : indicateurs du portefeuille ou du dossier en cours, widgets déplaçables,
 * annonces du cabinet et visite guidée.
 */
export function DashboardPage() {
  const entreprise = useContextStore((s) => s.entreprise)
  const { gererCabinet } = useDroits()
  const [perimetre, setPerimetre] = useState<Perimetre>('all')
  const [edition, setEdition] = useState<Disposition | null>(null)
  const [visite, setVisite] = useState(false)
  const [parametres, setParametres] = useState(false)
  const qc = useQueryClient()
  const disposition = useDisposition()

  const actuelle = useMemo(() => completerDisposition(disposition.data), [disposition.data])
  const affichee = edition ?? actuelle
  const perimetreEffectif: Perimetre = perimetre === 'current' && !entreprise ? 'all' : perimetre

  const enregistrer = useMutation({
    mutationFn: (d: Disposition) => http.put('/dashboard/disposition', d),
    onSuccess: async (_, d) => {
      qc.setQueryData(['dashboard', 'disposition'], d)
      setEdition(null)
      toast.success('Disposition enregistrée.')
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const rendus: Record<IdWidget, ReactNode> = {
    releves: <WidgetReleves perimetre={perimetreEffectif} edition={!!edition} />,
    lettrage: <WidgetLettrage perimetre={perimetreEffectif} edition={!!edition} />,
    ca: <WidgetCa edition={!!edition} />,
    echeancier: <WidgetEcheancier perimetre={perimetreEffectif} edition={!!edition} />,
    documents: <WidgetDocuments perimetre={perimetreEffectif} edition={!!edition} />,
    taches: <WidgetTaches edition={!!edition} />,
  }

  const visibles = affichee.disposition.filter((l) => !affichee.masques.includes(l.i))
  // Écrans moyens et petits : une colonne, dans l'ordre de la grande disposition
  const empile = [...visibles].sort((a, b) => a.y - b.y || a.x - b.x).map((l, n) => ({ ...l, x: 0, y: n * l.h, w: 1 }))

  return (
    <div className="mx-auto max-w-[1500px] space-y-5">
      <div className="flex flex-wrap items-center gap-3">
        <h1 className="text-2xl font-semibold">Tableau de bord</h1>
        <div className="ml-auto flex flex-wrap items-center gap-2">
          <div className="flex rounded-lg border border-line bg-surface p-0.5" role="tablist" data-visite="perimetre">
            {(['all', 'current'] as const).map((p) => (
              <button
                key={p}
                type="button"
                role="tab"
                aria-selected={perimetreEffectif === p}
                disabled={p === 'current' && !entreprise}
                title={p === 'current' && !entreprise ? 'Choisissez un dossier dans la barre du haut' : undefined}
                onClick={() => setPerimetre(p)}
                className={cn('rounded-md px-3 py-1.5 text-sm disabled:opacity-40', perimetreEffectif === p ? 'bg-accent text-white' : 'text-ink-muted hover:text-ink')}
              >
                {p === 'all' ? 'Tous les dossiers' : 'Dossier en cours'}
              </button>
            ))}
          </div>
          <Button variant="outline" size="sm" onClick={() => setVisite(true)}>
            <Sparkles /> Visite guidée
          </Button>
          {gererCabinet && (
            <Button variant="outline" size="sm" onClick={() => setParametres(true)} aria-label="Paramètres du tableau de bord">
              <Settings2 />
            </Button>
          )}
          {edition ? (
            <>
              <Button variant="outline" size="sm" onClick={() => setEdition(DISPOSITION_DEFAUT)}>
                <RotateCcw /> Par défaut
              </Button>
              <Button variant="outline" size="sm" onClick={() => setEdition(null)}>
                <X /> Annuler
              </Button>
              <Button size="sm" onClick={() => enregistrer.mutate(edition)} disabled={enregistrer.isPending}>
                <Save /> Enregistrer
              </Button>
            </>
          ) : (
            <Button variant="outline" size="sm" onClick={() => setEdition(actuelle)} data-visite="personnaliser">
              <SlidersHorizontal /> Personnaliser
            </Button>
          )}
        </div>
      </div>

      <Annonces />

      {edition && (
        <Card className="flex flex-wrap items-center gap-x-5 gap-y-2 p-3 text-sm">
          <span className="text-ink-muted">Glissez les widgets par leur titre, redimensionnez-les par le coin. Widgets affichés :</span>
          {(Object.keys(WIDGETS) as IdWidget[]).map((id) => (
            <label key={id} className="flex items-center gap-1.5">
              <input
                type="checkbox"
                checked={!edition.masques.includes(id)}
                onChange={(e) => setEdition({ ...edition, masques: e.target.checked ? edition.masques.filter((m) => m !== id) : [...edition.masques, id] })}
                className="accent-[var(--accent)]"
              />
              {WIDGETS[id].titre}
            </label>
          ))}
        </Card>
      )}

      <Kpis perimetre={perimetreEffectif} />

      {disposition.isPending ? (
        <Skeleton className="h-96 w-full rounded-2xl" />
      ) : (
        <Grille
          className="-mx-2"
          layouts={{ lg: visibles, md: empile, sm: empile }}
          breakpoints={{ lg: 1100, md: 700, sm: 0 }}
          cols={{ lg: 12, md: 1, sm: 1 }}
          rowHeight={36}
          margin={[16, 16]}
          isDraggable={!!edition}
          isResizable={!!edition}
          draggableHandle=".poignee"
          onLayoutChange={(_: Layout[], toutes: { lg?: Layout[] }) => {
            if (!edition || !toutes.lg) return
            const pos = new Map(toutes.lg.map((l) => [l.i, l]))
            setEdition({ ...edition, disposition: edition.disposition.map((l) => (pos.has(l.i) ? { i: l.i, x: pos.get(l.i)!.x, y: pos.get(l.i)!.y, w: pos.get(l.i)!.w, h: pos.get(l.i)!.h } : l)) })
          }}
        >
          {visibles.map((l) => (
            <div key={l.i}>{rendus[l.i as IdWidget]}</div>
          ))}
        </Grille>
      )}

      {visite && <VisiteGuidee etapes={ETAPES} onFin={() => setVisite(false)} />}
      {parametres && <DialogueParametres onFermer={() => setParametres(false)} />}
    </div>
  )
}

/* ---------------------------------------------------------------- Indicateurs */

function Kpis({ perimetre }: { perimetre: Perimetre }) {
  const { data, isPending } = useKpis(perimetre)

  return (
    <div className="grid gap-4 md:grid-cols-3" data-visite="kpis">
      <Tuile icone={<FileInput />} titre="Pièces à traiter" chargement={isPending}>
        <p className="text-2xl font-semibold">{data?.pieces_a_traiter.total.toLocaleString('fr-FR')}</p>
        <p className="mt-1 text-xs text-ink-muted">{data?.pieces_a_traiter.dossiers} dossier(s) · documents reçus non comptabilisés</p>
      </Tuile>
      <Tuile icone={<Link2 />} titre="Lignes à lettrer" chargement={isPending}>
        <p className="text-2xl font-semibold">{data?.lignes_a_lettrer.total.toLocaleString('fr-FR')}</p>
        <p className="mt-1 text-xs text-ink-muted">{data?.lignes_a_lettrer.dossiers} dossier(s) · toutes périodes</p>
      </Tuile>
      <Tuile icone={<TrendingUp />} titre="Résultat" chargement={isPending}>
        {data?.resultat ? (
          <>
            <p className="text-2xl font-semibold">
              <Montant valeur={data.resultat.montant} /> <span className="text-sm font-normal text-ink-muted">DT</span>
            </p>
            <p className="mt-1 text-xs text-ink-muted">Exercice {data.resultat.exercice} · brouillard compris</p>
          </>
        ) : (
          <>
            <p className="text-2xl font-semibold text-ink-muted">—</p>
            <p className="mt-1 text-xs text-ink-muted">Ouvrez un dossier</p>
          </>
        )}
      </Tuile>
    </div>
  )
}

function Tuile({ icone, titre, chargement, children }: { icone: ReactNode; titre: string; chargement: boolean; children: ReactNode }) {
  return (
    <Card className="flex items-start gap-4 p-5">
      <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-accent-soft text-accent [&_svg]:size-5" aria-hidden>
        {icone}
      </span>
      <div className="min-w-0">
        <p className="text-sm text-ink-muted">{titre}</p>
        <div className="mt-1">{chargement ? <Skeleton className="h-8 w-28" /> : children}</div>
      </div>
    </Card>
  )
}

/* ---------------------------------------------------------------- Annonces */

function Annonces() {
  const { data } = useAnnonces()
  const qc = useQueryClient()
  const masquer = useMutation({
    mutationFn: ({ id, mode }: { id: number; mode: 'definitif' | 'plus_tard' }) => http.post(`/annonces/${id}/masquer`, { mode }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['annonces'] }),
  })

  const bannieres = data?.filter((a) => a.affichage === 'banniere') ?? []
  const popup = data?.find((a) => a.affichage === 'popup')
  const boutons = (a: Annonce) => (
    <>
      <Button variant="ghost" size="sm" onClick={() => masquer.mutate({ id: a.id, mode: 'plus_tard' })}>
        Plus tard
      </Button>
      <Button variant="outline" size="sm" onClick={() => masquer.mutate({ id: a.id, mode: 'definitif' })}>
        Ne plus afficher
      </Button>
    </>
  )

  return (
    <>
      {bannieres.map((a) => (
        <Card key={a.id} className="flex flex-wrap items-center gap-3 border-accent/30 bg-accent-soft/50 p-4">
          <Megaphone className="size-5 shrink-0 text-accent" aria-hidden />
          <div className="min-w-0 flex-1">
            <p className="font-medium">{a.titre}</p>
            <p className="text-sm text-ink-muted">{a.contenu}</p>
          </div>
          {a.lien && (
            <Button asChild size="sm">
              <a href={a.lien} target={a.lien.startsWith(window.location.origin) ? undefined : '_blank'} rel="noreferrer">
                {a.libelle_lien ?? 'En savoir plus'}
              </a>
            </Button>
          )}
          {boutons(a)}
        </Card>
      ))}
      {popup && (
        <Dialog open onOpenChange={(o) => !o && masquer.mutate({ id: popup.id, mode: 'plus_tard' })}>
          <DialogContent titre={popup.titre} pied={boutons(popup)}>
            <p className="text-sm">{popup.contenu}</p>
            {popup.lien && (
              <a href={popup.lien} target="_blank" rel="noreferrer" className="mt-3 inline-block text-sm text-accent hover:underline">
                {popup.libelle_lien ?? 'En savoir plus'}
              </a>
            )}
          </DialogContent>
        </Dialog>
      )}
    </>
  )
}

/* ---------------------------------------------------------------- Paramètres (admin) */

function DialogueParametres({ onFermer }: { onFermer: () => void }) {
  const qc = useQueryClient()
  const actuels = useQuery({
    queryKey: ['dashboard', 'parametres'],
    queryFn: async () => (await http.get<{ data: { seuil_alerte_releve_jours: number } }>('/dashboard/parametres')).data.data,
  })
  const [saisie, setSaisie] = useState<string | null>(null)
  const seuil = saisie ?? (actuels.data ? String(actuels.data.seuil_alerte_releve_jours) : null)
  const setSeuil = setSaisie

  const enregistrer = useMutation({
    mutationFn: () => http.put('/dashboard/parametres', { seuil_alerte_releve_jours: Number(seuil) }),
    onSuccess: async () => {
      toast.success('Paramètres enregistrés.')
      await qc.invalidateQueries({ queryKey: ['dashboard'] })
      onFermer()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  return (
    <Dialog open onOpenChange={(o) => !o && onFermer()}>
      <DialogContent
        titre="Paramètres du tableau de bord"
        description="Ces réglages s'appliquent à tout le cabinet."
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button onClick={() => enregistrer.mutate()} disabled={seuil === null || enregistrer.isPending}>
              Enregistrer
            </Button>
          </>
        }
      >
        <div className="max-w-xs space-y-1.5">
          <Label htmlFor="seuil">Alerte « sans relevé » au-delà de (jours)</Label>
          <Input id="seuil" type="number" min={1} max={365} value={seuil ?? ''} onChange={(e) => setSeuil(e.target.value)} />
        </div>
      </DialogContent>
    </Dialog>
  )
}
