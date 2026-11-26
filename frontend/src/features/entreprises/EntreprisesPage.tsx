import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import type { ColumnDef, SortingState } from '@tanstack/react-table'
import { FolderOpen, Loader2, Pencil, Plus } from 'lucide-react'
import { useCallback, useMemo, useState } from 'react'
import { useForm } from 'react-hook-form'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { schemaDepuisChamps, versApi, versFormulaire, type Champ, type Valeurs } from '@/components/crud/champs'
import { FormulaireChamps } from '@/components/crud/FormulaireChamps'
import { DataTable } from '@/components/data-table/DataTable'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Badge, Select } from '@/components/ui/select'
import { useEnregistrer, useListe, type Ligne } from '@/lib/crud'
import { useDroits } from '@/lib/droits'
import { estErreurApi, messageErreur } from '@/lib/http'
import { initiales } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'

type EntrepriseLigne = Ligne & {
  code: string
  raison_sociale: string
  matricule_fiscal: string | null
  ville: string | null
  statut: string
  couleur: string | null
  regime_fiscal: string
  forme_juridique: { code: string } | null
  activite: { libelle: string } | null
}

const MOTIF_MF = { regex: /^\d{7}[A-Za-z]?\/[A-Za-z]\/[A-Za-z]\/\d{3}$/, message: 'Format attendu : 1234567/A/M/000.' }
const ref = (endpoint: string) => ({ endpoint, libelle: (r: Record<string, unknown>) => `${r.code} — ${r.libelle}` })

const CHAMPS_ENTREPRISE: Champ[] = [
  { nom: 'code', libelle: 'Code dossier', type: 'texte', requis: true, majuscules: true },
  { nom: 'raison_sociale', libelle: 'Raison sociale', type: 'texte', requis: true },
  { nom: 'nom_commercial', libelle: 'Nom commercial', type: 'texte' },
  { nom: 'matricule_fiscal', libelle: 'Matricule fiscal', type: 'texte', majuscules: true, placeholder: '1234567/A/M/000', motif: MOTIF_MF },
  { nom: 'rne', libelle: 'Identifiant RNE', type: 'texte' },
  { nom: 'forme_juridique_id', libelle: 'Forme juridique', type: 'reference', source: ref('/formes-juridiques') },
  { nom: 'activite_id', libelle: 'Activité', type: 'reference', source: ref('/activites') },
  { nom: 'devise_id', libelle: 'Devise de tenue', type: 'reference', source: ref('/devises'), aide: 'TND par défaut.' },
  {
    nom: 'regime_fiscal',
    libelle: 'Régime fiscal',
    type: 'liste',
    requis: true,
    options: [
      { valeur: 'reel', libelle: 'Régime réel' },
      { valeur: 'forfaitaire', libelle: 'Régime forfaitaire' },
    ],
  },
  { nom: 'assujetti_tva', libelle: 'Assujetti à la TVA', type: 'case' },
  { nom: 'adresse', libelle: 'Adresse', type: 'texte', pleineLargeur: true },
  { nom: 'ville', libelle: 'Ville', type: 'texte' },
  { nom: 'date_creation', libelle: 'Date de création', type: 'date' },
  { nom: 'capital', libelle: 'Capital (DT)', type: 'decimal' },
  { nom: 'couleur', libelle: 'Couleur', type: 'couleur' },
]

const annee = new Date().getFullYear()
const CHAMPS_CREATION: Champ[] = [
  { nom: 'exercice_code', libelle: 'Code du premier exercice', type: 'texte', requis: true },
  { nom: 'exercice_debut', libelle: 'Début', type: 'date', requis: true },
  { nom: 'exercice_fin', libelle: 'Fin', type: 'date', requis: true },
  { nom: 'appliquer_modeles', libelle: 'Copier les modèles du cabinet (plan comptable, journaux)', type: 'case', pleineLargeur: true },
]

export function EntreprisesPage() {
  const { gererCabinet } = useDroits()
  const navigate = useNavigate()
  const choisirEntreprise = useContextStore((s) => s.choisirEntreprise)
  const [tri, setTri] = useState<SortingState>([{ id: 'raison_sociale', desc: false }])
  const [page, setPage] = useState(1)
  const [recherche, setRecherche] = useState('')
  const [statut, setStatut] = useState('actif')
  const [edition, setEdition] = useState<EntrepriseLigne | 'nouveau' | null>(null)

  const liste = useListe<EntrepriseLigne>('/entreprises', {
    page,
    per_page: 50,
    search: recherche,
    statut,
    sort: tri[0]?.id,
    dir: tri[0]?.desc ? 'desc' : 'asc',
  })

  const onRecherche = useCallback((t: string) => {
    setRecherche(t)
    setPage(1)
  }, [])

  const ouvrir = useCallback(
    (e: EntrepriseLigne) => {
      choisirEntreprise({ id: e.id, code: e.code, raison_sociale: e.raison_sociale, couleur: e.couleur })
      toast.success(`Dossier ${e.raison_sociale} ouvert.`)
      navigate('/')
    },
    [choisirEntreprise, navigate],
  )

  const colonnes = useMemo<ColumnDef<EntrepriseLigne, unknown>[]>(
    () => [
      {
        id: 'raison_sociale',
        header: 'Entreprise',
        enableHiding: false,
        cell: ({ row: { original: e } }) => (
          <div className="flex items-center gap-3">
            <span className="flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold text-white" style={{ background: e.couleur ?? 'var(--accent)' }}>
              {initiales(e.raison_sociale)}
            </span>
            <div>
              <p className="font-medium">{e.raison_sociale}</p>
              <p className="text-xs text-ink-muted">{e.code}</p>
            </div>
          </div>
        ),
      },
      { id: 'matricule_fiscal', header: 'Matricule fiscal', enableSorting: false, cell: ({ row }) => <span className="font-mono text-xs">{row.original.matricule_fiscal ?? '—'}</span> },
      { id: 'forme', header: 'Forme', enableSorting: false, cell: ({ row }) => row.original.forme_juridique?.code ?? '—' },
      { id: 'activite', header: 'Activité', enableSorting: false, cell: ({ row }) => row.original.activite?.libelle ?? '—' },
      { id: 'ville', header: 'Ville', cell: ({ row }) => row.original.ville ?? '—' },
      {
        id: 'statut',
        header: 'Statut',
        enableSorting: false,
        cell: ({ row }) => (row.original.statut === 'actif' ? <Badge ton="succes">Actif</Badge> : <Badge>Archivé</Badge>),
      },
      {
        id: 'actions',
        header: '',
        enableSorting: false,
        enableHiding: false,
        cell: ({ row }) => (
          <div className="flex justify-end gap-1">
            <Button variant="subtle" size="sm" onClick={() => ouvrir(row.original)}>
              <FolderOpen /> Ouvrir
            </Button>
            {gererCabinet && (
              <button type="button" onClick={() => setEdition(row.original)} className="rounded-lg p-1.5 text-ink-muted hover:bg-surface-muted hover:text-accent" aria-label="Modifier">
                <Pencil className="size-4" />
              </button>
            )}
          </div>
        ),
      },
    ],
    [gererCabinet, ouvrir],
  )

  return (
    <div className="mx-auto max-w-7xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Entreprises</h1>
          <p className="mt-1 text-sm text-ink-muted">Dossiers clients du cabinet.</p>
        </div>
        {gererCabinet && (
          <Button className="ml-auto" onClick={() => setEdition('nouveau')}>
            <Plus /> Nouveau dossier
          </Button>
        )}
      </div>

      <DataTable
        colonnes={colonnes}
        donnees={liste.data?.data ?? []}
        meta={liste.data?.meta}
        chargement={liste.isFetching}
        tri={tri}
        onTri={setTri}
        page={page}
        onPage={setPage}
        recherche={recherche}
        onRecherche={onRecherche}
        cleVue="entreprises"
        vide="Aucun dossier."
        barreOutils={
          <div className="w-40">
            <Select aria-label="Statut" value={statut} onChange={(e) => setStatut(e.target.value)} className="h-9">
              <option value="actif">Actifs</option>
              <option value="archive">Archivés</option>
              <option value="">Tous</option>
            </Select>
          </div>
        }
      />

      {edition && <FormulaireEntreprise element={edition === 'nouveau' ? null : edition} onFermer={() => setEdition(null)} />}
    </div>
  )
}

function FormulaireEntreprise({ element, onFermer }: { element: EntrepriseLigne | null; onFermer: () => void }) {
  const creation = element === null
  const champs = useMemo(() => (creation ? [...CHAMPS_ENTREPRISE, ...CHAMPS_CREATION] : CHAMPS_ENTREPRISE), [creation])
  const enregistrer = useEnregistrer<EntrepriseLigne>('/entreprises')
  const qc = useQueryClient()
  const { register, handleSubmit, watch, setError, formState } = useForm<Valeurs>({
    resolver: zodResolver(schemaDepuisChamps(champs)) as never,
    defaultValues: versFormulaire(
      champs,
      element ?? {
        regime_fiscal: 'reel',
        assujetti_tva: true,
        couleur: '#4f46e5',
        exercice_code: String(annee),
        exercice_debut: `${annee}-01-01`,
        exercice_fin: `${annee}-12-31`,
        appliquer_modeles: true,
      },
    ),
  })

  const soumettre = handleSubmit((valeurs) => {
    const donnees = versApi(CHAMPS_ENTREPRISE, valeurs)
    if (creation) {
      donnees.exercice = { code: valeurs.exercice_code, date_debut: valeurs.exercice_debut, date_fin: valeurs.exercice_fin }
      donnees.appliquer_modeles = valeurs.appliquer_modeles
    }

    enregistrer.mutate(
      { id: element?.id, donnees },
      {
        onSuccess: (e) => {
          // Rafraîchit aussi le sélecteur de contexte (barre du haut et menu).
          void qc.invalidateQueries({ queryKey: ['entreprises'] })
          toast.success(creation ? `Dossier ${e.raison_sociale} créé.` : 'Dossier modifié.')
          onFermer()
        },
        onError: (err) => {
          const erreurs = estErreurApi(err) ? err.response?.data?.errors : undefined
          const correspondance: Record<string, string> = { 'exercice.code': 'exercice_code', 'exercice.date_debut': 'exercice_debut', 'exercice.date_fin': 'exercice_fin' }
          let placees = false
          for (const [cle, messages] of Object.entries(erreurs ?? {})) {
            const champ = correspondance[cle] ?? cle
            if (champs.some((c) => c.nom === champ)) {
              setError(champ, { message: messages[0] })
              placees = true
            }
          }
          if (!placees) toast.error(messageErreur(err))
        },
      },
    )
  })

  return (
    <Dialog open onOpenChange={(o) => !o && onFermer()}>
      <DialogContent
        titre={creation ? 'Nouveau dossier' : `Modifier — ${element.raison_sociale}`}
        description={creation ? 'Le premier exercice et ses périodes mensuelles sont créés automatiquement.' : undefined}
        taille="xl"
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button type="submit" form="formulaire-entreprise" disabled={enregistrer.isPending}>
              {enregistrer.isPending && <Loader2 className="animate-spin" />}
              {creation ? 'Créer le dossier' : 'Enregistrer'}
            </Button>
          </>
        }
      >
        <form id="formulaire-entreprise" onSubmit={soumettre} noValidate className="space-y-6">
          <FormulaireChamps champs={CHAMPS_ENTREPRISE} register={register} watch={watch} errors={formState.errors} />
          {creation && (
            <fieldset className="rounded-xl border border-line p-4">
              <legend className="px-1 text-sm font-semibold">Premier exercice</legend>
              <FormulaireChamps champs={CHAMPS_CREATION} register={register} watch={watch} errors={formState.errors} />
            </fieldset>
          )}
        </form>
      </DialogContent>
    </Dialog>
  )
}
