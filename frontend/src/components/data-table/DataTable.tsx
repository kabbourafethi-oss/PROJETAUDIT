import {
  flexRender,
  getCoreRowModel,
  useReactTable,
  type ColumnDef,
  type SortingState,
  type VisibilityState,
} from '@tanstack/react-table'
import { ArrowDown, ArrowUp, ChevronLeft, ChevronRight, Columns3, Search } from 'lucide-react'
import { useEffect, useState, type ReactNode } from 'react'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { Skeleton } from '@/components/ui/card'
import { cn } from '@/lib/utils'

export type MetaPagination = { current_page: number; last_page: number; per_page: number; total: number }

type DataTableProps<T> = {
  colonnes: ColumnDef<T, unknown>[]
  donnees: T[]
  meta?: MetaPagination
  chargement?: boolean
  /** Tri / page / recherche pilotés côté serveur */
  tri: SortingState
  onTri: (tri: SortingState) => void
  page: number
  onPage: (page: number) => void
  recherche: string
  onRecherche: (terme: string) => void
  barreOutils?: ReactNode
  vide?: string
  /** Clé de stockage des colonnes masquées (préférence par écran) */
  cleVue?: string
}

/**
 * Tableau générique (TanStack Table) : tri, recherche et pagination côté serveur,
 * colonnes masquables mémorisées par écran.
 */
export function DataTable<T>({
  colonnes,
  donnees,
  meta,
  chargement,
  tri,
  onTri,
  page,
  onPage,
  recherche,
  onRecherche,
  barreOutils,
  vide = 'Aucune donnée.',
  cleVue,
}: DataTableProps<T>) {
  const [visibilite, setVisibilite] = useState<VisibilityState>(() => lireVue(cleVue))
  const [saisie, setSaisie] = useState(recherche)

  // Recherche avec anti-rebond (300 ms)
  useEffect(() => {
    const t = setTimeout(() => saisie !== recherche && onRecherche(saisie), 300)
    return () => clearTimeout(t)
  }, [saisie, recherche, onRecherche])

  useEffect(() => ecrireVue(cleVue, visibilite), [cleVue, visibilite])

  // TanStack Table n'est pas compatible React Compiler (non utilisé dans ce projet).
  // oxlint-disable-next-line react/incompatible-library
  const table = useReactTable({
    data: donnees,
    columns: colonnes,
    state: { sorting: tri, columnVisibility: visibilite },
    manualSorting: true,
    manualPagination: true,
    enableSortingRemoval: false,
    onSortingChange: (maj) => onTri(typeof maj === 'function' ? maj(tri) : maj),
    onColumnVisibilityChange: setVisibilite,
    getCoreRowModel: getCoreRowModel(),
  })

  const nbColonnes = table.getVisibleLeafColumns().length

  return (
    <div className="rounded-2xl border border-line bg-surface shadow-sm">
      <div className="flex flex-wrap items-center gap-2 border-b border-line p-3">
        <div className="relative min-w-56 flex-1 sm:max-w-xs">
          <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-ink-muted" />
          <input
            value={saisie}
            onChange={(e) => setSaisie(e.target.value)}
            placeholder="Rechercher…"
            aria-label="Rechercher"
            className="h-9 w-full rounded-lg border border-line bg-surface pl-8 pr-3 text-sm outline-none focus:border-accent focus:ring-2 focus:ring-accent/20"
          />
        </div>
        {barreOutils}
        <Popover>
          <PopoverTrigger asChild>
            <button type="button" className="ml-auto flex h-9 items-center gap-2 rounded-lg border border-line px-3 text-sm hover:bg-surface-muted">
              <Columns3 className="size-4" /> Colonnes
            </button>
          </PopoverTrigger>
          <PopoverContent align="end" className="w-56 p-2">
            {table
              .getAllLeafColumns()
              .filter((c) => c.getCanHide())
              .map((c) => (
                <label key={c.id} className="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-surface-muted">
                  <input type="checkbox" checked={c.getIsVisible()} onChange={c.getToggleVisibilityHandler()} className="accent-[var(--accent)]" />
                  {String(c.columnDef.header)}
                </label>
              ))}
          </PopoverContent>
        </Popover>
      </div>

      <div className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            {table.getHeaderGroups().map((groupe) => (
              <tr key={groupe.id}>
                {groupe.headers.map((h) => {
                  const triable = h.column.getCanSort()
                  const sens = h.column.getIsSorted()
                  const alignDroite = (h.column.columnDef.meta as { align?: string } | undefined)?.align === 'right'
                  return (
                    <th key={h.id} className={cn('whitespace-nowrap px-4 py-2.5 font-semibold', alignDroite && 'text-right')}>
                      {triable ? (
                        <button
                          type="button"
                          onClick={h.column.getToggleSortingHandler()}
                          className={cn('inline-flex items-center gap-1 uppercase hover:text-ink', sens && 'text-ink')}
                        >
                          {flexRender(h.column.columnDef.header, h.getContext())}
                          {sens === 'asc' && <ArrowUp className="size-3.5" />}
                          {sens === 'desc' && <ArrowDown className="size-3.5" />}
                        </button>
                      ) : (
                        flexRender(h.column.columnDef.header, h.getContext())
                      )}
                    </th>
                  )
                })}
              </tr>
            ))}
          </thead>
          <tbody>
            {chargement && donnees.length === 0
              ? Array.from({ length: 6 }, (_, i) => (
                  <tr key={i} className="border-t border-line">
                    <td colSpan={nbColonnes} className="px-4 py-3">
                      <Skeleton className="h-4 w-full" />
                    </td>
                  </tr>
                ))
              : table.getRowModel().rows.map((ligne) => (
                  <tr key={ligne.id} className="border-t border-line hover:bg-surface-muted/60">
                    {ligne.getVisibleCells().map((cellule) => {
                      const alignDroite = (cellule.column.columnDef.meta as { align?: string } | undefined)?.align === 'right'
                      return (
                        <td key={cellule.id} className={cn('px-4 py-2.5', alignDroite && 'text-right tabular')}>
                          {flexRender(cellule.column.columnDef.cell, cellule.getContext())}
                        </td>
                      )
                    })}
                  </tr>
                ))}
            {!chargement && donnees.length === 0 && (
              <tr>
                <td colSpan={nbColonnes} className="px-4 py-10 text-center text-ink-muted">
                  {vide}
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      {meta && (
        <div className="flex items-center justify-between border-t border-line px-4 py-2.5 text-sm text-ink-muted">
          <span>
            {meta.total} élément{meta.total > 1 ? 's' : ''}
          </span>
          <div className="flex items-center gap-2">
            <button
              type="button"
              disabled={page <= 1}
              onClick={() => onPage(page - 1)}
              className="rounded-lg p-1.5 hover:bg-surface-muted disabled:opacity-40"
              aria-label="Page précédente"
            >
              <ChevronLeft className="size-4" />
            </button>
            <span>
              Page {meta.current_page} / {Math.max(meta.last_page, 1)}
            </span>
            <button
              type="button"
              disabled={page >= meta.last_page}
              onClick={() => onPage(page + 1)}
              className="rounded-lg p-1.5 hover:bg-surface-muted disabled:opacity-40"
              aria-label="Page suivante"
            >
              <ChevronRight className="size-4" />
            </button>
          </div>
        </div>
      )}
    </div>
  )
}

function lireVue(cle?: string): VisibilityState {
  if (!cle) return {}
  try {
    return JSON.parse(localStorage.getItem(`comptapro.vue.${cle}`) ?? '{}') as VisibilityState
  } catch {
    return {}
  }
}

function ecrireVue(cle: string | undefined, vue: VisibilityState) {
  if (!cle) return
  try {
    localStorage.setItem(`comptapro.vue.${cle}`, JSON.stringify(vue))
  } catch {
    /* stockage indisponible : préférence non mémorisée */
  }
}
