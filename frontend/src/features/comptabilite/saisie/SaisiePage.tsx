import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { VisionneuseDocument } from '@/features/documents/VisionneuseDocument'
import type { DocumentResume, PropositionDocument } from '@/features/documents/api'
import {
  ArrowDown,
  ArrowLeftRight,
  ArrowUp,
  BookmarkPlus,
  CheckCheck,
  ChevronsDown,
  ChevronsUp,
  FilePlus2,
  History,
  Keyboard,
  Loader2,
  Lock,
  PencilLine,
  Plus,
  Save,
  Scale,
  Search,
  SquarePlus,
  Trash2,
  Undo2,
} from 'lucide-react'
import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react'
import { useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { estErreurApi, http, messageErreur } from '@/lib/http'
import { depuisMillimes, formatMontant } from '@/lib/money'
import { cn } from '@/lib/utils'
import { useContextStore, type ExerciceRef } from '@/stores/contextStore'
import {
  numeroPiece,
  useComptes,
  useJournaux,
  useOperationsTresorerie,
  useTiers,
  type CompteRef,
  type Ecriture,
  type JournalRef,
  type OperationTresorerieRef,
  type TiersRef,
} from '../api'
import { DialogueModele } from './DialogueModele'
import { GrilleSaisie, type GrilleSaisieHandle } from './GrilleSaisie'
import { DernieresEcritures } from './DernieresEcritures'
import {
  avecLigneFinale,
  dateDepuisMoisJour,
  erreursParLigne,
  estVide,
  ligneVide,
  moisExercice,
  montantEquilibre,
  nouvelleCle,
  totaux,
  versApi,
  type LigneSaisie,
} from './logique'
import type { LignesGenerees } from './modeles'

type EnTete = { journal_id: string; date: string; date_operation: string; libelle: string; reference: string }
type Erreurs = { parLigne: Record<string, Record<string, string>>; globales: string[]; entete: Record<string, string> }
const SANS_ERREUR: Erreurs = { parLigne: {}, globales: [], entete: {} }

const aujourdhui = () => new Date().toISOString().slice(0, 10)

/** Date du jour si elle tombe dans l'exercice, sinon son premier jour. */
function dateParDefaut(x: ExerciceRef): string {
  const jour = aujourdhui()
  return jour >= x.date_debut && jour <= x.date_fin ? jour : x.date_debut
}

/** Lignes API → lignes de grille. */
function versGrille(
  lignes: { compte_id: number | null; tiers_id: number | null; libelle: string | null; debit: string; credit: string; echeance?: string | null; operation_tresorerie_id?: number | null }[],
): LigneSaisie[] {
  return avecLigneFinale(
    lignes.map((l) => ({
      cle: nouvelleCle(),
      compte_id: l.compte_id,
      tiers_id: l.tiers_id,
      libelle: l.libelle ?? '',
      debit: Number(l.debit) ? l.debit : '',
      credit: Number(l.credit) ? l.credit : '',
      echeance: l.echeance ?? '',
      operation_tresorerie_id: l.operation_tresorerie_id ?? null,
    })),
  )
}

const NOMS_MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
/** Traitement d'un document (?document=ID) : pièce, proposition d'écriture lue par l'OCR. */
type Traitement = { document: DocumentResume; proposition: PropositionDocument }

/** Nom du mois seul, comme Kompta (« Janvier ») : l'année est celle de l'exercice. */
const libelleMois = (m: string) => {
  const nom = NOMS_MOIS[Number(m.slice(5, 7)) - 1] ?? ''
  return nom.charAt(0).toUpperCase() + nom.slice(1)
}

/** N° de document proposé par défaut, comme Kompta : « mois-mvt » (1-22 = 22e mouvement de janvier). */
const referenceAuto = (date: string, mvt: number) => `${Number(date.slice(5, 7))}-${mvt}`

type ProchainNumero = { numero_piece: number; mois_numerotation: number; numerotation: 'annuelle' | 'mensuelle' }

const RACCOURCIS = [
  'Tab / Entrée : cellule suivante',
  'F2 : éditer la cellule',
  '« = » dans un montant : solde la pièce',
  'Ctrl+M : équilibrer la ligne active',
  'Ctrl+Entrée : ajouter une ligne équilibrée',
  'Ctrl+Q : supprimer les lignes cochées',
  'Ctrl+S : enregistrer',
  'Alt+N : nouvelle pièce',
].join('\n')

/**
 * Saisie des écritures, présentation Axeane Kompta : barre d'actions, en-tête de pièce sur une ligne
 * (date opération, journal, mois, devise, mvt, jour, réf, libellé), grille avec barre d'outils verticale,
 * « Dernières écritures » repliable et bandeau de totaux fixé en bas d'écran.
 * La pièce ouverte est pilotée par l'URL (?ecriture=ID), ce qui permet d'y accéder depuis
 * le grand livre, la recherche ou l'interrogation de compte.
 */
export function SaisiePage() {
  const exercice = useContextStore((s) => s.exercice)!
  const { ecrireDossier } = useDroits()
  const [params, setParams] = useSearchParams()
  const [version, setVersion] = useState(0)
  // « Garder le libellé pour l'écriture suivante » (case de Kompta) et volet « Dernières écritures »
  const [garderLibelle, setGarderLibelle] = useState(false)
  const [libelleGarde, setLibelleGarde] = useState('')
  const [dernieres, setDernieres] = useState(true)
  const comptes = useComptes()
  const tiers = useTiers()
  const journaux = useJournaux()
  const operations = useOperationsTresorerie()

  const ecritureId = params.get('ecriture')
  const ecriture = useQuery({
    queryKey: ['ecriture', ecritureId],
    queryFn: async () => (await http.get<{ data: Ecriture }>(`/ecritures/${ecritureId}`)).data.data,
    enabled: ecritureId !== null,
  })

  // Traitement d'un document : la proposition pré-remplit une nouvelle pièce, le fichier s'affiche à côté
  const documentId = ecritureId === null ? params.get('document') : null
  const traitement = useQuery({
    queryKey: ['traitement-document', documentId],
    queryFn: async (): Promise<Traitement> => {
      const [d, p] = await Promise.all([
        http.get<{ data: DocumentResume }>(`/documents/${documentId}`),
        http.get<{ data: PropositionDocument }>(`/documents/${documentId}/proposition`),
      ])
      return { document: d.data.data, proposition: p.data.data }
    },
    enabled: documentId !== null,
    staleTime: Infinity,
  })

  const ouvrir = useCallback((id: number) => setParams({ ecriture: String(id) }), [setParams])
  const nouvelle = useCallback(() => {
    setParams({}, { replace: true })
    setVersion((v) => v + 1)
  }, [setParams])

  const pret = comptes.data && tiers.data && journaux.data && operations.data && (ecritureId === null || ecriture.data) && (documentId === null || traitement.data)

  return (
    <div className="space-y-3">
      {ecriture.isError && <p className="rounded-lg bg-danger/10 px-4 py-3 text-sm text-danger">{messageErreur(ecriture.error)}</p>}
      {traitement.isError && <p className="rounded-lg bg-danger/10 px-4 py-3 text-sm text-danger">{messageErreur(traitement.error)}</p>}

      {pret ? (
        <div className={cn(traitement.data && 'grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_440px]')}>
          <EditeurPiece
            key={ecritureId ? `e${ecritureId}-${ecriture.dataUpdatedAt}` : documentId ? `d${documentId}` : `n${version}`}
            traitement={traitement.data ?? null}
            ecriture={ecritureId ? ecriture.data! : null}
            exercice={exercice}
            comptes={comptes.data}
            tiers={tiers.data}
            journaux={journaux.data}
            operations={operations.data}
            peutEcrire={ecrireDossier}
            onNouvelle={nouvelle}
            onOuvrir={ouvrir}
            garderLibelle={garderLibelle}
            onGarderLibelle={setGarderLibelle}
            libelleGarde={libelleGarde}
            onLibelleGarde={setLibelleGarde}
            dernieresVisibles={dernieres}
            onBasculerDernieres={() => setDernieres((v) => !v)}
          />
          {traitement.data && <VisionneuseDocument document={traitement.data.document} className="overflow-hidden xl:sticky xl:top-4" />}
        </div>
      ) : (
        <Card className="flex h-64 items-center justify-center text-ink-muted">
          <Loader2 className="animate-spin" />
        </Card>
      )}
    </div>
  )
}

type EditeurProps = {
  ecriture: Ecriture | null
  traitement: Traitement | null
  exercice: ExerciceRef
  comptes: CompteRef[]
  tiers: TiersRef[]
  journaux: JournalRef[]
  operations: OperationTresorerieRef[]
  peutEcrire: boolean
  onNouvelle: () => void
  onOuvrir: (id: number) => void
  garderLibelle: boolean
  onGarderLibelle: (v: boolean) => void
  libelleGarde: string
  onLibelleGarde: (libelle: string) => void
  dernieresVisibles: boolean
  onBasculerDernieres: () => void
}

/** Astérisque des champs obligatoires. */
const Obligatoire = () => <span className="text-danger">*</span>

/** Bouton de la barre d'outils verticale à gauche de la grille. */
function OutilGrille({ titre, onClick, disabled, children }: { titre: string; onClick: () => void; disabled?: boolean; children: ReactNode }) {
  return (
    <button
      type="button"
      title={titre}
      aria-label={titre}
      onClick={onClick}
      disabled={disabled}
      className="flex size-8 items-center justify-center rounded-md text-ink hover:bg-accent-soft hover:text-accent disabled:pointer-events-none disabled:opacity-30 [&_svg]:size-4"
    >
      {children}
    </button>
  )
}

/** Carte du bandeau de totaux (bas d'écran). */
function CarteTotal({ icone, libelle, valeur, couleur }: { icone: ReactNode; libelle: string; valeur: ReactNode; couleur: string }) {
  return (
    <div className="flex min-w-0 items-center justify-center gap-2 rounded-lg border border-line border-l-4 bg-surface px-3 py-2 text-[13px] shadow-sm" style={{ borderLeftColor: couleur }}>
      <span className="flex size-6 shrink-0 items-center justify-center rounded-md [&_svg]:size-4" style={{ color: couleur, background: `color-mix(in srgb, ${couleur} 12%, transparent)` }}>
        {icone}
      </span>
      <span className="font-semibold text-ink">{libelle} :</span>
      <span className="truncate font-semibold tabular" style={{ color: couleur }}>
        {valeur}
      </span>
    </div>
  )
}

/** Une pièce en cours d'édition. Remontée (key) à chaque changement de pièce : l'état part des props. */
function EditeurPiece({
  ecriture,
  traitement,
  exercice,
  comptes,
  tiers,
  journaux,
  operations,
  peutEcrire,
  onNouvelle,
  onOuvrir,
  garderLibelle,
  onGarderLibelle,
  libelleGarde,
  onLibelleGarde,
  dernieresVisibles,
  onBasculerDernieres,
}: EditeurProps) {
  const qc = useQueryClient()
  const grille = useRef<GrilleSaisieHandle>(null)
  const journalParDefaut = journaux.find((j) => j.type === 'od') ?? journaux[0]

  const [enTete, setEnTete] = useState<EnTete>(() =>
    ecriture
      ? {
          journal_id: String(ecriture.journal_id),
          date: ecriture.date,
          date_operation: ecriture.date_operation ?? '',
          libelle: ecriture.libelle,
          reference: ecriture.reference ?? '',
        }
      : traitement
        ? {
            journal_id: String(traitement.proposition.journal_id ?? journalParDefaut?.id ?? ''),
            date:
              traitement.proposition.date && traitement.proposition.date >= exercice.date_debut && traitement.proposition.date <= exercice.date_fin
                ? traitement.proposition.date
                : dateParDefaut(exercice),
            date_operation: traitement.proposition.date ?? aujourdhui(),
            libelle: traitement.proposition.libelle,
            reference: traitement.proposition.reference ?? '',
          }
        : {
            journal_id: journalParDefaut ? String(journalParDefaut.id) : '',
            date: dateParDefaut(exercice),
            date_operation: aujourdhui(),
            libelle: garderLibelle ? libelleGarde : '',
            reference: '',
          },
  )
  const [lignes, setLignes] = useState<LigneSaisie[]>(() =>
    ecriture
      ? versGrille(ecriture.lignes ?? [])
      : traitement && traitement.proposition.lignes.length > 0
        ? versGrille(traitement.proposition.lignes)
        : [ligneVide(), ligneVide()],
  )
  const [erreurs, setErreurs] = useState<Erreurs>(SANS_ERREUR)
  const [dialogue, setDialogue] = useState<'modele' | 'enreg-modele' | 'contrepasser' | 'supprimer' | 'vider' | null>(null)
  const [ligneActive, setLigneActive] = useState<string | null>(null)

  const lectureSeule = !peutEcrire || ecriture?.statut === 'validee'
  const { debit, credit, ecart } = totaux(lignes)
  const journalCourant = journaux.find((j) => String(j.id) === enTete.journal_id)
  const rafraichirListes = () => qc.invalidateQueries({ queryKey: ['ressource', '/ecritures'] })
  const mois = useMemo(() => moisExercice(exercice.date_debut, exercice.date_fin), [exercice.date_debut, exercice.date_fin])

  // « Mvt » : numéro que recevra la pièce dans le journal et le mois choisis (attribué à l'enregistrement)
  const memeNumerotation = ecriture && String(ecriture.journal_id) === enTete.journal_id && ecriture.date.slice(0, 7) === enTete.date.slice(0, 7)
  const prochain = useQuery({
    queryKey: ['ressource', '/ecritures', 'prochain-numero', enTete.journal_id, enTete.date.slice(0, 7)],
    queryFn: async () =>
      (await http.get<{ data: ProchainNumero }>('/ecritures/prochain-numero', { params: { journal_id: enTete.journal_id, date: enTete.date } })).data.data,
    enabled: !!enTete.journal_id && !memeNumerotation,
  })
  const mvt = memeNumerotation ? ecriture.numero_piece : prochain.data?.numero_piece

  // Réf/N°doc : proposée « mois-mvt » tant que l'utilisateur ne l'a pas saisie lui-même
  const [refManuelle, setRefManuelle] = useState(() => !!ecriture || !!traitement?.proposition.reference)
  const reference = refManuelle || mvt === undefined ? enTete.reference : referenceAuto(enTete.date, mvt)

  // Bandeau : solde du compte de la ligne active (« Mvt Compte »)
  const active = lignes.find((l) => l.cle === ligneActive && l.compte_id !== null)
  const compteActif = active ? comptes.find((c) => c.id === active.compte_id) : undefined
  const soldeCompte = useQuery({
    queryKey: ['solde-compte', exercice.id, active?.compte_id, active?.tiers_id],
    queryFn: async () =>
      (await http.get<{ data: { debit: string; credit: string; solde: string } }>(`/comptes/${active!.compte_id}/solde`, { params: active!.tiers_id ? { tiers_id: active!.tiers_id } : {} })).data.data,
    enabled: !!active,
    staleTime: 30_000,
  })

  const enregistrer = useMutation({
    mutationFn: async (validerApres: boolean) => {
      const donnees = {
        ...enTete,
        reference,
        date_operation: enTete.date_operation || null,
        journal_id: Number(enTete.journal_id),
        lignes: versApi(lignes),
        ...(traitement ? { document_id: traitement.document.id } : {}),
      }
      const e = ecriture
        ? (await http.put<{ data: Ecriture }>(`/ecritures/${ecriture.id}`, donnees)).data.data
        : (await http.post<{ data: Ecriture }>('/ecritures', donnees)).data.data
      if (validerApres) await http.post('/ecritures/valider', { ids: [e.id] })
      return { e, validerApres }
    },
    onSuccess: async ({ e, validerApres }) => {
      toast.success(
        `Pièce ${e.journal?.code ?? ''} n° ${numeroPiece(e)} ${validerApres ? 'enregistrée et validée' : 'enregistrée au brouillard'}${traitement ? ` — document ${traitement.document.numero} comptabilisé` : ''}.`,
      )
      onLibelleGarde(enTete.libelle)
      if (traitement) await qc.invalidateQueries({ queryKey: ['documents'] })
      await rafraichirListes()
      await qc.invalidateQueries({ queryKey: ['solde-compte'] })
      onNouvelle()
    },
    onError: (err) => {
      const brutes = estErreurApi(err) ? err.response?.data?.errors : undefined
      if (!brutes) return void toast.error(messageErreur(err))
      const { parLigne, globales } = erreursParLigne(lignes, brutes)
      const entete: Record<string, string> = {}
      for (const champ of ['journal_id', 'date', 'date_operation', 'libelle', 'reference', 'ecriture']) {
        if (brutes[champ]) entete[champ] = brutes[champ]![0]!
      }
      setErreurs({ parLigne, globales: globales.filter((g) => !Object.values(entete).includes(g)), entete })
      toast.error('La pièce contient des erreurs.')
    },
  })

  const supprimer = useMutation({
    mutationFn: () => http.delete(`/ecritures/${ecriture!.id}`),
    onSuccess: async () => {
      toast.success('Pièce supprimée.')
      await rafraichirListes()
      onNouvelle()
    },
    onError: (e) => toast.error(messageErreur(e)),
    onSettled: () => setDialogue(null),
  })

  // --- Barre d'outils de la grille (mêmes fonctions et raccourcis que Kompta) ---
  const indexActif = () => {
    const i = lignes.findIndex((l) => l.cle === ligneActive)
    if (i >= 0) return i
    const pleines = lignes.map((l, k) => (estVide(l) ? -1 : k)).filter((k) => k >= 0)
    return pleines.length ? pleines[pleines.length - 1]! : 0
  }

  const ajouterLigne = () => {
    const suite = avecLigneFinale(lignes)
    setLignes(suite)
    setTimeout(() => grille.current?.focusLigne(suite.length - 1), 30)
  }

  const supprimerLignes = () => {
    const cles = new Set(grille.current?.selection() ?? [])
    if (cles.size === 0) return void toast.info('Cochez les lignes à supprimer.')
    const reste = lignes.filter((l) => !cles.has(l.cle))
    setLignes(avecLigneFinale(reste.length ? reste : [ligneVide(), ligneVide()]))
  }

  const equilibrer = () => {
    if (ecart === 0n) return void toast.info('La pièce est déjà équilibrée.')
    const i = indexActif()
    const montantDebit = montantEquilibre(lignes, i, 'debit')
    const montantCredit = montantEquilibre(lignes, i, 'credit')
    if (!montantDebit && !montantCredit) return
    setLignes(
      avecLigneFinale(
        lignes.map((l, k) =>
          k === i ? { ...l, debit: montantDebit ?? '', credit: montantCredit ?? '', libelle: l.libelle || enTete.libelle } : l,
        ),
      ),
    )
  }

  const ajouterEquilibree = () => {
    if (ecart === 0n) return void toast.info('La pièce est déjà équilibrée.')
    const pleines = lignes.filter((l) => !estVide(l))
    const nouvelleLigne: LigneSaisie = {
      ...ligneVide(),
      libelle: enTete.libelle,
      debit: ecart < 0n ? depuisMillimes(-ecart) : '',
      credit: ecart > 0n ? depuisMillimes(ecart) : '',
    }
    const suite = avecLigneFinale([...pleines, nouvelleLigne])
    setLignes(suite)
    setTimeout(() => grille.current?.focusLigne(pleines.length), 30)
  }

  // Focus sur la première cellule d'une nouvelle pièce
  useEffect(() => {
    if (!ecriture) setTimeout(() => grille.current?.focusPremiereCellule(), 50)
  }, [ecriture])

  // Raccourcis clavier : Ctrl+S enregistrer, Alt+N nouvelle pièce, Ctrl+M / Ctrl+Entrée / Ctrl+Q (grille)
  const actions = useRef({ enregistrer, equilibrer, ajouterEquilibree, supprimerLignes })
  useEffect(() => {
    actions.current = { enregistrer, equilibrer, ajouterEquilibree, supprimerLignes }
  })
  useEffect(() => {
    const touche = (e: KeyboardEvent) => {
      const ctrl = e.ctrlKey || e.metaKey
      const k = e.key.toLowerCase()
      if (ctrl && k === 's') {
        e.preventDefault()
        if (!lectureSeule && !actions.current.enregistrer.isPending) actions.current.enregistrer.mutate(false)
      } else if (e.altKey && k === 'n') {
        e.preventDefault()
        onNouvelle()
      } else if (!lectureSeule && ctrl && k === 'm') {
        e.preventDefault()
        actions.current.equilibrer()
      } else if (!lectureSeule && ctrl && k === 'enter') {
        e.preventDefault()
        actions.current.ajouterEquilibree()
      } else if (!lectureSeule && ctrl && k === 'q') {
        e.preventDefault()
        actions.current.supprimerLignes()
      }
    }
    document.addEventListener('keydown', touche)
    return () => document.removeEventListener('keydown', touche)
  }, [lectureSeule, onNouvelle])

  const appliquerModele = (r: LignesGenerees) => {
    if (r.journal_id) setEnTete((e) => ({ ...e, journal_id: String(r.journal_id) }))
    setLignes(versGrille(r.lignes))
  }

  const champEnTete = (nom: keyof EnTete) => ({
    id: `entete-${nom}`,
    value: enTete[nom],
    disabled: lectureSeule,
    'aria-invalid': !!erreurs.entete[nom],
    onChange: (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => setEnTete((x) => ({ ...x, [nom]: e.target.value })),
  })

  const soldePiece = debit - credit

  return (
    <div className="space-y-3">
      <Card className="overflow-hidden">
        {/* Barre de titre et d'actions */}
        <div className="flex flex-wrap items-center gap-2 border-b border-line px-4 py-2.5">
          <h1 className="flex items-center gap-2 text-[17px] font-semibold">
            <PencilLine className="size-4 text-ink-muted" /> Saisie des écritures
          </h1>
          {ecriture ? (
            <>
              <span className="text-sm text-ink-muted">
                · Pièce {journalCourant?.code} n° {numeroPiece(ecriture)}
              </span>
              {ecriture.statut === 'validee' ? (
                <Badge ton="succes">
                  <Lock className="mr-1 size-3" /> Validée
                </Badge>
              ) : (
                <Badge ton="alerte">Brouillard</Badge>
              )}
              {ecriture.contrepassation_de_id && <Badge ton="accent">Contrepassation</Badge>}
            </>
          ) : (
            traitement && <span className="text-sm text-ink-muted">· Traitement du document {traitement.document.numero}</span>
          )}
          {journalCourant?.provisoire && <Badge ton="alerte">Journal provisoire : non validable</Badge>}
          {journalCourant?.integre && <Badge ton="alerte">Journal intégré : saisie manuelle interdite</Badge>}

          <div className="ml-auto flex flex-wrap items-center gap-2 [&_button]:h-8 [&_button]:rounded-md [&_button]:px-3 [&_button]:text-[13px] [&_button]:font-semibold">
            <Button variant="outline" title={RACCOURCIS} onClick={() => toast.info(RACCOURCIS.replaceAll('\n', ' · '))}>
              <Keyboard /> Raccourcis
            </Button>
            <Button variant="outline" onClick={onNouvelle} title="Nouvelle pièce (Alt+N)">
              <FilePlus2 /> Nouvelle
            </Button>
            {(ecriture?.statut === 'brouillard' && peutEcrire) || (!ecriture && !lectureSeule) ? (
              <Button
                variant="outline"
                className="!px-2.5"
                title={ecriture ? 'Supprimer la pièce' : 'Vider la saisie'}
                aria-label={ecriture ? 'Supprimer la pièce' : 'Vider la saisie'}
                onClick={() => setDialogue(ecriture ? 'supprimer' : 'vider')}
              >
                <Trash2 />
              </Button>
            ) : null}
            {!lectureSeule && (
              <Button variant="outline" onClick={() => setDialogue('modele')}>
                <Search /> Appel Modèle
              </Button>
            )}
            {peutEcrire && (
              <Button
                variant="outline"
                className="!border-amber-300 !bg-amber-50 !text-amber-700 hover:!bg-amber-100 dark:!border-amber-700 dark:!bg-amber-950/40 dark:!text-amber-300"
                onClick={() => setDialogue('enreg-modele')}
                disabled={ecart !== 0n || debit === 0n}
              >
                <BookmarkPlus /> Enreg. Modèle
              </Button>
            )}
            {ecriture?.statut === 'validee' && peutEcrire && !ecriture.contrepassation_de_id && (
              <Button variant="outline" onClick={() => setDialogue('contrepasser')}>
                <Undo2 /> Contrepasser
              </Button>
            )}
            {!lectureSeule && (
              <>
                <Button onClick={() => enregistrer.mutate(false)} disabled={enregistrer.isPending} title="Ctrl+S">
                  {enregistrer.isPending ? <Loader2 className="animate-spin" /> : <Save />}
                  Enregistrer
                </Button>
                <Button variant="outline" onClick={() => enregistrer.mutate(true)} disabled={enregistrer.isPending || ecart !== 0n} title="Enregistrer puis valider la pièce">
                  <CheckCheck /> Valider
                </Button>
              </>
            )}
          </div>
        </div>

        {/* En-tête de pièce, une seule ligne comme Kompta */}
        <div className="grid gap-3 px-4 py-3 sm:grid-cols-4 xl:grid-cols-[minmax(130px,1fr)_minmax(150px,1.3fr)_minmax(130px,1.1fr)_minmax(72px,0.6fr)_minmax(72px,0.7fr)_minmax(56px,0.45fr)_minmax(100px,1fr)_minmax(160px,2.2fr)] [&_input]:h-9 [&_label]:flex [&_label]:h-5 [&_label]:items-center [&_label]:gap-1 [&_label]:text-[13px] [&_label]:font-semibold [&_label]:text-ink [&_select]:h-9">
          <div className="space-y-1">
            <Label htmlFor="entete-date_operation">
              Date opération <Obligatoire />
            </Label>
            <Input type="date" {...champEnTete('date_operation')} className="tabular" />
          </div>
          <div className="space-y-1">
            <Label htmlFor="entete-journal_id">
              Journal <Obligatoire />
            </Label>
            <Select {...champEnTete('journal_id')}>
              {journaux.map((j) => (
                <option key={j.id} value={j.id} title={j.libelle}>
                  {j.code}
                </option>
              ))}
            </Select>
          </div>
          <div className="space-y-1">
            <Label htmlFor="entete-mois">
              Mois <Obligatoire />
            </Label>
            <Select
              id="entete-mois"
              value={enTete.date.slice(0, 7)}
              disabled={lectureSeule}
              aria-invalid={!!erreurs.entete.date}
              onChange={(e) => setEnTete((x) => ({ ...x, date: dateDepuisMoisJour(e.target.value, Number(x.date.slice(8, 10))) }))}
            >
              {mois.map((m) => (
                <option key={m} value={m}>
                  {libelleMois(m)}
                </option>
              ))}
            </Select>
          </div>
          <div className="space-y-1">
            <Label htmlFor="entete-devise">
              Devise <Obligatoire />
            </Label>
            <Select id="entete-devise" value="TND" disabled title="Tenue en dinar tunisien" className="disabled:opacity-100">
              <option value="TND">TND</option>
            </Select>
          </div>
          <div className="space-y-1">
            <Label htmlFor="entete-mvt">
              Mvt <Obligatoire />
            </Label>
            <Input
              id="entete-mvt"
              readOnly
              tabIndex={-1}
              value={mvt ?? ''}
              title={prochain.data?.numerotation === 'annuelle' ? 'N° de mouvement dans le journal (numérotation annuelle)' : 'N° de mouvement dans le journal pour le mois choisi'}
              className="bg-surface-muted tabular"
            />
          </div>
          <div className="space-y-1">
            <Label htmlFor="entete-jour">
              Jour <Obligatoire />
            </Label>
            <Input
              id="entete-jour"
              type="number"
              min={1}
              max={31}
              placeholder="dd"
              value={Number(enTete.date.slice(8, 10))}
              disabled={lectureSeule}
              aria-invalid={!!erreurs.entete.date}
              onChange={(e) => setEnTete((x) => ({ ...x, date: dateDepuisMoisJour(x.date.slice(0, 7), Number(e.target.value)) }))}
              className="tabular"
            />
          </div>
          <div className="space-y-1">
            <Label htmlFor="entete-reference">
              Réf/N°doc <Obligatoire />
            </Label>
            <Input
              {...champEnTete('reference')}
              value={reference}
              onChange={(e) => {
                setRefManuelle(e.target.value !== '')
                setEnTete((x) => ({ ...x, reference: e.target.value }))
              }}
            />
          </div>
          <div className="space-y-1">
            <div className="flex h-5 items-center gap-2">
              <input
                type="checkbox"
                checked={garderLibelle}
                onChange={(e) => onGarderLibelle(e.target.checked)}
                title="Garder le libellé pour l'écriture suivante"
                aria-label="Garder le libellé pour l'écriture suivante"
                className="size-3.5 accent-[var(--accent)]"
              />
              <Label htmlFor="entete-libelle">
                Libellé <Obligatoire />
              </Label>
            </div>
            <Input {...champEnTete('libelle')} />
          </div>
        </div>
        {(traitement?.proposition.avertissements.length || Object.keys(erreurs.entete).length > 0) && (
          <div className="space-y-1 px-4 pb-3">
            {traitement?.proposition.avertissements.map((m) => (
              <p key={m} className="rounded-lg bg-amber-500/10 px-3 py-2 text-sm text-amber-700 dark:text-amber-400">
                {m}
              </p>
            ))}
            {Object.values(erreurs.entete).map((m) => (
              <p key={m} className="text-sm text-danger">
                {m}
              </p>
            ))}
          </div>
        )}
      </Card>

      <Card className="overflow-hidden">
        <div className="flex">
          {/* Barre d'outils verticale (Kompta) */}
          <div className="flex w-11 shrink-0 flex-col items-center gap-1 border-r border-line py-2">
            <OutilGrille titre="Appel modèle" onClick={() => setDialogue('modele')} disabled={lectureSeule}>
              <Search />
            </OutilGrille>
            <OutilGrille titre="Ajouter une ligne" onClick={ajouterLigne} disabled={lectureSeule}>
              <Plus />
            </OutilGrille>
            <OutilGrille titre="Supprimer les lignes cochées (Ctrl+Q)" onClick={supprimerLignes} disabled={lectureSeule}>
              <Trash2 />
            </OutilGrille>
            <OutilGrille titre="Équilibrer la ligne active (Ctrl+M)" onClick={equilibrer} disabled={lectureSeule}>
              <Scale />
            </OutilGrille>
            <OutilGrille titre="Ajouter une ligne équilibrée (Ctrl+Entrée)" onClick={ajouterEquilibree} disabled={lectureSeule}>
              <SquarePlus />
            </OutilGrille>
            <OutilGrille titre="Dernières écritures" onClick={onBasculerDernieres}>
              {dernieresVisibles ? <ChevronsUp /> : <ChevronsDown />}
            </OutilGrille>
          </div>

          <div className="min-w-0 flex-1">
            <GrilleSaisie
              ref={grille}
              lignes={lignes}
              onChange={setLignes}
              comptes={comptes}
              tiers={tiers}
              lectureSeule={lectureSeule}
              erreurs={erreurs.parLigne}
              libelleParDefaut={enTete.libelle}
              operations={operations}
              onLigneActive={(l) => setLigneActive(l?.cle ?? null)}
            />
            {erreurs.globales.map((m) => (
              <p key={m} role="alert" className="mx-3 mb-2 rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger">
                {m}
              </p>
            ))}

            <button
              type="button"
              onClick={onBasculerDernieres}
              className="flex w-full items-center justify-center gap-1.5 border-y border-line bg-surface-muted py-1.5 text-[11px] font-semibold uppercase tracking-wide text-ink-muted hover:text-accent"
              aria-expanded={dernieresVisibles}
            >
              <History className="size-3.5" /> Dernières écritures
            </button>
            {dernieresVisibles && (
              <DernieresEcritures
                journalId={enTete.journal_id ? Number(enTete.journal_id) : null}
                mois={enTete.date.slice(0, 7)}
                ecritureOuverte={ecriture?.id ?? null}
                peutEcrire={peutEcrire}
                onOuvrir={onOuvrir}
                onSupprimee={(id) => id === ecriture?.id && onNouvelle()}
              />
            )}
          </div>
        </div>
      </Card>

      {/* Bandeau de totaux fixé en bas d'écran */}
      <div className="sticky bottom-0 z-10 -mx-1 grid gap-2 rounded-t-lg bg-surface-muted/95 p-2 shadow-[0_-2px_8px_rgba(0,0,0,0.08)] backdrop-blur sm:grid-cols-2 lg:grid-cols-4" aria-live="polite">
        <CarteTotal
          icone={<ArrowLeftRight />}
          couleur="#3f51b5"
          libelle={compteActif ? `Mvt Compte ${compteActif.numero}` : 'Mvt Compte'}
          valeur={
            compteActif && soldeCompte.data
              ? `${formatMontant(soldeCompte.data.solde.replace('-', ''))} ${soldeCompte.data.solde.startsWith('-') ? 'C' : 'D'} TND`
              : compteActif
                ? '…'
                : '0,000 TND'
          }
        />
        <CarteTotal icone={<ArrowUp />} couleur="#1a9d52" libelle="Tot Débit" valeur={`${formatMontant(depuisMillimes(debit))} TND`} />
        <CarteTotal icone={<ArrowDown />} couleur="#d63031" libelle="Tot Crédit" valeur={`${formatMontant(depuisMillimes(credit))} TND`} />
        <CarteTotal
          icone={<Scale />}
          couleur="#7b1fa2"
          libelle="Solde"
          valeur={`${soldePiece < 0n ? '-' : ''}${formatMontant(depuisMillimes(soldePiece < 0n ? -soldePiece : soldePiece))} TND`}
        />
      </div>

      {dialogue === 'enreg-modele' && (
        <DialogueEnregModele
          lignes={lignes}
          journalId={enTete.journal_id ? Number(enTete.journal_id) : null}
          libelleDefaut={enTete.libelle}
          onFermer={() => setDialogue(null)}
        />
      )}
      {dialogue === 'modele' && <DialogueModele date={enTete.date} libelle={enTete.libelle} tiers={tiers} onFermer={() => setDialogue(null)} onGenere={appliquerModele} />}
      {dialogue === 'contrepasser' && ecriture && (
        <DialogueContrepassation
          ecriture={ecriture}
          dateDefaut={dateParDefaut(exercice)}
          onFermer={() => setDialogue(null)}
          onFait={async (id) => {
            await rafraichirListes()
            onOuvrir(id)
          }}
        />
      )}
      <Confirm
        ouvert={dialogue === 'supprimer'}
        titre="Supprimer la pièce"
        message={`Supprimer définitivement la pièce n° ${ecriture?.numero_piece ?? ''} (brouillard) ?`}
        enCours={supprimer.isPending}
        onConfirmer={() => supprimer.mutate()}
        onFermer={() => setDialogue(null)}
      />
      <Confirm
        ouvert={dialogue === 'vider'}
        titre="Vider la saisie"
        message="Effacer l'en-tête et toutes les lignes de la pièce en cours ? Rien n'a encore été enregistré."
        libelleAction="Vider"
        onConfirmer={() => {
          setDialogue(null)
          onNouvelle()
        }}
        onFermer={() => setDialogue(null)}
      />
    </div>
  )
}

function DialogueEnregModele({ lignes, journalId, libelleDefaut, onFermer }: { lignes: LigneSaisie[]; journalId: number | null; libelleDefaut: string; onFermer: () => void }) {
  const qc = useQueryClient()
  const [code, setCode] = useState('')
  const [libelle, setLibelle] = useState(libelleDefaut)
  const enregistrer = useMutation({
    mutationFn: async () =>
      http.post('/modeles-ecriture/depuis-piece', {
        code,
        libelle,
        journal_id: journalId,
        lignes: versApi(lignes).map((l) => ({ compte_id: l.compte_id, debit: l.debit, credit: l.credit, libelle: l.libelle })),
      }),
    onSuccess: async () => {
      toast.success(`Modèle « ${code} » enregistré : rappelez-le avec « Appel modèle » et un nouveau montant total.`)
      await qc.invalidateQueries({ queryKey: ['ressource', '/modeles-ecriture'] })
      onFermer()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  return (
    <Dialog open onOpenChange={(o) => !o && onFermer()}>
      <DialogContent
        titre="Enregistrer la pièce comme modèle"
        description="Chaque ligne garde sa part du total : au rappel, saisissez un nouveau montant total et les lignes sont recalculées au millime."
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button onClick={() => enregistrer.mutate()} disabled={enregistrer.isPending || !code.trim() || !libelle.trim()}>
              {enregistrer.isPending ? <Loader2 className="animate-spin" /> : <BookmarkPlus />}
              Enregistrer le modèle
            </Button>
          </>
        }
      >
        <div className="grid gap-3 sm:grid-cols-[140px_1fr]">
          <div className="space-y-1.5">
            <Label htmlFor="modele-code">Code</Label>
            <Input id="modele-code" value={code} maxLength={20} onChange={(e) => setCode(e.target.value.toUpperCase())} />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="modele-libelle">Libellé</Label>
            <Input id="modele-libelle" value={libelle} onChange={(e) => setLibelle(e.target.value)} />
          </div>
        </div>
      </DialogContent>
    </Dialog>
  )
}

function DialogueContrepassation({ ecriture, dateDefaut, onFermer, onFait }: { ecriture: Ecriture; dateDefaut: string; onFermer: () => void; onFait: (id: number) => void }) {
  const [date, setDate] = useState(dateDefaut)
  const contrepasser = useMutation({
    mutationFn: async () => (await http.post<{ data: Ecriture }>(`/ecritures/${ecriture.id}/contrepasser`, { date })).data.data,
    onSuccess: (e) => {
      toast.success(`Contrepassation créée (pièce n° ${e.numero_piece}, au brouillard).`)
      onFermer()
      onFait(e.id)
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  return (
    <Dialog open onOpenChange={(o) => !o && onFermer()}>
      <DialogContent
        titre={`Contrepasser la pièce n° ${ecriture.numero_piece}`}
        description="Une écriture inverse (débit ↔ crédit) est créée au brouillard. L'écriture d'origine reste inchangée."
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button onClick={() => contrepasser.mutate()} disabled={contrepasser.isPending}>
              {contrepasser.isPending ? <Loader2 className="animate-spin" /> : <Undo2 />}
              Contrepasser
            </Button>
          </>
        }
      >
        <div className="max-w-48 space-y-1.5">
          <Label htmlFor="date-cp">Date de la contrepassation</Label>
          <Input id="date-cp" type="date" value={date} onChange={(e) => setDate(e.target.value)} />
        </div>
      </DialogContent>
    </Dialog>
  )
}
