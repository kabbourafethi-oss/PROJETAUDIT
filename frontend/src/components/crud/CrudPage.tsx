import { zodResolver } from '@hookform/resolvers/zod'
import type { ColumnDef, SortingState } from '@tanstack/react-table'
import { Loader2, Pencil, Plus, Trash2 } from 'lucide-react'
import { useCallback, useMemo, useState, type ReactNode } from 'react'
import { useForm } from 'react-hook-form'
import { toast } from 'sonner'
import { DataTable } from '@/components/data-table/DataTable'
import { Button } from '@/components/ui/button'
import { Confirm } from '@/components/ui/confirm'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Select } from '@/components/ui/select'
import { useEnregistrer, useListe, useSupprimer, type Ligne } from '@/lib/crud'
import { useDroits } from '@/lib/droits'
import { estErreurApi, messageErreur } from '@/lib/http'
import { schemaDepuisChamps, versApi, versFormulaire, type Champ, type OptionListe, type Valeurs } from './champs'
import { FormulaireChamps } from './FormulaireChamps'

export type CrudConfig<T extends Ligne> = {
  titre: string
  description?: ReactNode
  endpoint: string
  parDossier?: boolean
  /** Droit d'écriture : référentiel du cabinet ou du dossier */
  ecriture: 'cabinet' | 'dossier'
  colonnes: ColumnDef<T, unknown>[]
  champs: Champ[]
  defauts: Record<string, unknown>
  triDefaut: string
  filtres?: { nom: string; libelle: string; options: OptionListe[] }[]
  libelleElement: (ligne: T) => string
  cleVue: string
  /** Transforme un enregistrement avant affichage dans le formulaire (ex. objet imbriqué → champs plats) */
  adapterFormulaire?: (ligne: Record<string, unknown>) => Record<string, unknown>
  /** Transforme les données du formulaire avant envoi à l'API */
  adapterApi?: (donnees: Record<string, unknown>) => Record<string, unknown>
}

/**
 * Écran de référentiel générique : liste paginée côté serveur + création / modification
 * dans une modale + suppression confirmée. Les erreurs 422 s'affichent sous les champs.
 */
export function CrudPage<T extends Ligne>({ config }: { config: CrudConfig<T> }) {
  const droits = useDroits()
  const peutEcrire = config.ecriture === 'cabinet' ? droits.gererCabinet : droits.ecrireDossier

  const [tri, setTri] = useState<SortingState>([{ id: config.triDefaut, desc: false }])
  const [page, setPage] = useState(1)
  const [recherche, setRecherche] = useState('')
  const [filtres, setFiltres] = useState<Record<string, string>>({})
  const [edition, setEdition] = useState<T | 'nouveau' | null>(null)
  const [aSupprimer, setASupprimer] = useState<T | null>(null)

  const liste = useListe<T>(
    config.endpoint,
    { page, per_page: 50, search: recherche, sort: tri[0]?.id, dir: tri[0]?.desc ? 'desc' : 'asc', filtre: filtres },
    config.parDossier,
  )
  const supprimer = useSupprimer(config.endpoint, config.parDossier)

  const onRecherche = useCallback((t: string) => {
    setRecherche(t)
    setPage(1)
  }, [])

  const colonnes = useMemo<ColumnDef<T, unknown>[]>(
    () =>
      peutEcrire
        ? [
            ...config.colonnes,
            {
              id: 'actions',
              header: '',
              enableSorting: false,
              enableHiding: false,
              cell: ({ row }) => (
                <div className="flex justify-end gap-1">
                  <button type="button" onClick={() => setEdition(row.original)} className="rounded-lg p-1.5 text-ink-muted hover:bg-surface-muted hover:text-accent" aria-label="Modifier">
                    <Pencil className="size-4" />
                  </button>
                  <button type="button" onClick={() => setASupprimer(row.original)} className="rounded-lg p-1.5 text-ink-muted hover:bg-surface-muted hover:text-danger" aria-label="Supprimer">
                    <Trash2 className="size-4" />
                  </button>
                </div>
              ),
            },
          ]
        : config.colonnes,
    [config.colonnes, peutEcrire],
  )

  const confirmerSuppression = () => {
    if (!aSupprimer) return
    supprimer.mutate(aSupprimer.id, {
      onSuccess: () => toast.success(`${config.libelleElement(aSupprimer)} supprimé.`),
      onError: (e) => toast.error(messageErreur(e)),
      onSettled: () => setASupprimer(null),
    })
  }

  return (
    <div className="mx-auto max-w-7xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">{config.titre}</h1>
          {config.description && <p className="mt-1 text-sm text-ink-muted">{config.description}</p>}
        </div>
        {peutEcrire && (
          <Button className="ml-auto" onClick={() => setEdition('nouveau')}>
            <Plus /> Nouveau
          </Button>
        )}
      </div>

      <DataTable
        colonnes={colonnes}
        donnees={liste.data?.data ?? []}
        meta={liste.data?.meta}
        chargement={liste.isFetching}
        tri={tri}
        onTri={(t) => {
          setTri(t)
          setPage(1)
        }}
        page={page}
        onPage={setPage}
        recherche={recherche}
        onRecherche={onRecherche}
        cleVue={config.cleVue}
        barreOutils={config.filtres?.map((f) => (
          <div key={f.nom} className="w-44">
            <Select
              aria-label={f.libelle}
              value={filtres[f.nom] ?? ''}
              onChange={(e) => {
                setFiltres((x) => ({ ...x, [f.nom]: e.target.value }))
                setPage(1)
              }}
              className="h-9"
            >
              <option value="">{f.libelle} : tous</option>
              {f.options.map((o) => (
                <option key={o.valeur} value={o.valeur}>
                  {o.libelle}
                </option>
              ))}
            </Select>
          </div>
        ))}
      />

      {edition && <FormulaireEdition config={config} element={edition === 'nouveau' ? null : edition} onFermer={() => setEdition(null)} />}

      <Confirm
        ouvert={aSupprimer !== null}
        titre="Confirmer la suppression"
        message={aSupprimer ? `Supprimer « ${config.libelleElement(aSupprimer)} » ?` : ''}
        enCours={supprimer.isPending}
        onConfirmer={confirmerSuppression}
        onFermer={() => setASupprimer(null)}
      />
    </div>
  )
}

function FormulaireEdition<T extends Ligne>({ config, element, onFermer }: { config: CrudConfig<T>; element: T | null; onFermer: () => void }) {
  const enregistrer = useEnregistrer<T>(config.endpoint, config.parDossier)
  const schema = useMemo(() => schemaDepuisChamps(config.champs), [config.champs])

  const { register, handleSubmit, watch, setError, formState } = useForm<Valeurs>({
    resolver: zodResolver(schema) as never,
    defaultValues: versFormulaire(config.champs, element ? (config.adapterFormulaire?.(element) ?? element) : config.defauts),
  })

  const soumettre = handleSubmit((valeurs) => {
    const donnees = versApi(config.champs, valeurs)
    enregistrer.mutate(
      { id: element?.id, donnees: config.adapterApi?.(donnees) ?? donnees },
      {
        onSuccess: (ligne) => {
          toast.success(`${config.libelleElement(ligne)} ${element ? 'modifié' : 'créé'}.`)
          onFermer()
        },
        onError: (e) => {
          const erreurs = estErreurApi(e) ? e.response?.data?.errors : undefined
          let placees = false
          for (const [cle, messages] of Object.entries(erreurs ?? {})) {
            // « mapping.date » (API) ↔ « map_date » (formulaire)
            const champ = cle.startsWith('mapping.') ? `map_${cle.slice(8)}` : cle
            if (config.champs.some((c) => c.nom === champ)) {
              setError(champ, { message: messages[0] })
              placees = true
            }
          }
          if (!placees) toast.error(messageErreur(e))
        },
      },
    )
  })

  return (
    <Dialog open onOpenChange={(o) => !o && onFermer()}>
      <DialogContent
        titre={element ? `Modifier — ${config.libelleElement(element)}` : `Nouveau — ${config.titre}`}
        taille="lg"
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button type="submit" form="formulaire-crud" disabled={enregistrer.isPending}>
              {enregistrer.isPending && <Loader2 className="animate-spin" />}
              Enregistrer
            </Button>
          </>
        }
      >
        <form id="formulaire-crud" onSubmit={soumettre} noValidate>
          <FormulaireChamps champs={config.champs} register={register} watch={watch} errors={formState.errors} />
        </form>
      </DialogContent>
    </Dialog>
  )
}
