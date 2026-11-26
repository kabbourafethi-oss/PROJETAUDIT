import { AllCommunityModule, ModuleRegistry, themeQuartz, type ColDef, type GridApi, type SuppressKeyboardEventParams } from 'ag-grid-community'
import { AgGridReact } from 'ag-grid-react'
import { forwardRef, useCallback, useImperativeHandle, useLayoutEffect, useMemo, useRef } from 'react'
import { formatMontant } from '@/lib/money'
import { fr, type CompteRef, type OperationTresorerieRef, type TiersRef } from '../api'
import { EditeurCompte, EditeurDate, EditeurMontant, EditeurTiers, type ContexteGrille } from './editeurs'
import { cn } from '@/lib/utils'
import { avecLigneFinale, type LigneSaisie } from './logique'

ModuleRegistry.registerModules([AllCommunityModule])

/** Thème AG Grid branché sur les variables CSS de l'application (clair / sombre). */
const theme = themeQuartz.withParams({
  accentColor: 'var(--accent)',
  backgroundColor: 'var(--surface)',
  foregroundColor: 'var(--ink)',
  borderColor: 'var(--line)',
  headerBackgroundColor: 'var(--surface)',
  headerTextColor: 'var(--ink)',
  headerFontWeight: 600,
  oddRowBackgroundColor: 'var(--surface)',
  fontFamily: 'inherit',
  fontSize: 13,
  rowHeight: 38,
  headerHeight: 40,
  wrapperBorder: false,
  wrapperBorderRadius: 0,
  columnBorder: false,
  headerColumnBorder: false,
})

export type GrilleSaisieHandle = {
  focusPremiereCellule: () => void
  /** Place le curseur sur la cellule `colonne` de la ligne `index`. */
  focusLigne: (index: number, colonne?: string) => void
  /** Clés des lignes cochées. */
  selection: () => string[]
}

type Props = {
  lignes: LigneSaisie[]
  onChange: (lignes: LigneSaisie[]) => void
  comptes: CompteRef[]
  tiers: TiersRef[]
  lectureSeule: boolean
  erreurs: Record<string, Record<string, string>>
  libelleParDefaut: string
  /** Opérations de trésorerie du dossier (colonne « Trésorerie »). */
  operations: OperationTresorerieRef[]
  /** Ligne active (pied de saisie : solde du compte). */
  onLigneActive?: (ligne: LigneSaisie | null) => void
}

export const GrilleSaisie = forwardRef<GrilleSaisieHandle, Props>(function GrilleSaisie(
  { lignes, onChange, comptes, tiers, lectureSeule, erreurs, libelleParDefaut, operations, onLigneActive },
  ref,
) {
  const operationsParId = useMemo(() => new Map(operations.map((o) => [o.id, o])), [operations])
  // Seules les opérations visibles sont proposées ; une opération masquée reste affichée sur les pièces existantes
  const choixOperations = useMemo(() => [null, ...operations.filter((o) => o.visible).map((o) => o.id)], [operations])
  const api = useRef<GridApi<LigneSaisie> | null>(null)
  // Dernière version des lignes, lue par les éditeurs et les callbacks AG Grid
  const lignesRef = useRef(lignes)
  useLayoutEffect(() => {
    lignesRef.current = lignes
  }, [lignes])

  const parId = useMemo(() => new Map(comptes.map((c) => [c.id, c])), [comptes])
  const tiersParId = useMemo(() => new Map(tiers.map((t) => [t.id, t])), [tiers])

  useImperativeHandle(ref, () => ({
    focusPremiereCellule: () => {
      api.current?.setFocusedCell(0, 'compte_id')
    },
    focusLigne: (index, colonne = 'compte_id') => {
      api.current?.ensureIndexVisible(index)
      api.current?.setFocusedCell(index, colonne)
    },
    selection: () => (api.current?.getSelectedRows() ?? []).map((l) => l.cle),
  }))

  const contexte = useMemo<ContexteGrille>(() => ({ comptes, tiers, lignes: () => lignesRef.current }), [comptes, tiers])

  const erreur = useCallback((cle: string, champ: string) => erreurs[cle]?.[champ], [erreurs])
  const classesErreur = (champ: string) => ({ 'cellule-erreur': (p: { data?: LigneSaisie }) => !!(p.data && erreur(p.data.cle, champ)) })
  const infobulle = (champ: string) => (p: { data?: LigneSaisie }) => (p.data ? erreur(p.data.cle, champ) : undefined)

  const colonnes = useMemo<ColDef<LigneSaisie>[]>(
    () => [
      {
        colId: 'numero',
        headerName: 'N°',
        width: 64,
        editable: false,
        cellRenderer: (p: { node?: { rowIndex: number | null } }) => (
          <span className="inline-flex h-6 min-w-6 items-center justify-center rounded bg-surface-muted px-1.5 text-xs font-semibold text-ink-muted">
            {(p.node?.rowIndex ?? 0) + 1}
          </span>
        ),
      },
      {
        field: 'compte_id',
        headerName: 'Compte',
        flex: 1.2,
        minWidth: 170,
        cellEditor: EditeurCompte,
        cellEditorPopup: true,
        valueFormatter: (p) => (p.value ? (parId.get(p.value as number)?.numero ?? '?') : ''),
        cellRenderer: (p: { value: number | null }) => {
          const c = p.value ? parId.get(p.value) : undefined
          return c ? (
            <span className="truncate">
              <span className="font-mono font-medium">{c.numero}</span> <span className="text-ink-muted">{c.libelle}</span>
            </span>
          ) : null
        },
        cellClass: 'cellule-champ',
        cellClassRules: classesErreur('compte_id'),
        tooltipValueGetter: (p) => erreur(p.data?.cle ?? '', 'compte_id') ?? (p.value ? parId.get(p.value as number)?.libelle : undefined),
      },
      {
        field: 'tiers_id',
        headerName: 'Tiers',
        width: 100,
        editable: (p) => !lectureSeule && !!(p.data?.compte_id && parId.get(p.data.compte_id)?.collectif),
        cellEditor: EditeurTiers,
        cellEditorPopup: true,
        valueFormatter: (p) => (p.value ? (tiersParId.get(p.value as number)?.code ?? '?') : ''),
        cellClass: 'cellule-champ',
        cellClassRules: classesErreur('tiers_id'),
        tooltipValueGetter: (p) =>
          erreur(p.data?.cle ?? '', 'tiers_id') ?? (p.value ? tiersParId.get(p.value as number)?.nom : undefined),
      },
      { field: 'libelle', headerName: 'Libellé', flex: 1.4, minWidth: 130, valueFormatter: (p) => p.value || '', cellClass: 'cellule-champ' },
      {
        field: 'echeance',
        headerName: 'Échéance',
        width: 110,
        cellClass: 'cellule-champ',
        cellEditor: EditeurDate,
        valueFormatter: (p) => fr(p.value as string),
      },
      {
        field: 'operation_tresorerie_id',
        headerName: 'Trésorerie',
        flex: 1,
        minWidth: 140,
        cellEditor: 'agSelectCellEditor',
        cellEditorParams: { values: choixOperations, formatValue: (v: number | null) => (v ? `${operationsParId.get(v)?.code} — ${operationsParId.get(v)?.libelle}` : '—') },
        cellRenderer: (p: { value: number | null }) => {
          const o = p.value ? operationsParId.get(p.value) : undefined
          return o ? (
            <span className="truncate">
              <span className="font-mono text-xs">{o.code}</span> <span className="text-ink-muted">{o.libelle}</span>
            </span>
          ) : (
            <span className="text-ink-muted">Trésorerie…</span>
          )
        },
        cellClass: 'cellule-champ',
        cellClassRules: classesErreur('operation_tresorerie_id'),
        tooltipValueGetter: (p) =>
          erreur(p.data?.cle ?? '', 'operation_tresorerie_id') ?? (p.value ? operationsParId.get(p.value as number)?.libelle : undefined),
      },
      ...(['debit', 'credit'] as const).map<ColDef<LigneSaisie>>((sens) => ({
        field: sens,
        colId: sens,
        headerName: sens === 'debit' ? 'Débit' : 'Crédit',
        width: 125,
        cellEditor: EditeurMontant,
        valueFormatter: (p) => formatMontant((p.value as string) || '0'),
        cellClass: (p) => cn('cellule-champ text-right tabular', !p.value && 'text-ink-muted'),
        headerClass: 'ag-right-aligned-header',
        cellClassRules: classesErreur(sens),
        tooltipValueGetter: infobulle(sens),
      })),
    ],
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [parId, tiersParId, operationsParId, choixOperations, lectureSeule, erreurs],
  )

  const defaultColDef = useMemo<ColDef<LigneSaisie>>(
    () => ({
      editable: !lectureSeule,
      // Pas d'inférence de type par AG Grid : chaque colonne déclare son éditeur et son format
      cellDataType: false,
      sortable: false,
      suppressMovable: true,
      resizable: true,
      // Entrée valide la cellule PUIS avance à la suivante (comme Tab)
      suppressKeyboardEvent: (p: SuppressKeyboardEventParams<LigneSaisie>) => {
        if (p.event.key === 'Enter' && p.event.type === 'keydown' && p.editing) {
          setTimeout(() => p.api.tabToNextCell())
        }
        return false
      },
    }),
    [lectureSeule],
  )

  return (
    <div className="grille-saisie h-[340px]">
      <AgGridReact<LigneSaisie>
        theme={theme}
        rowSelection={lectureSeule ? undefined : { mode: 'multiRow', checkboxes: true, headerCheckbox: true, enableClickSelection: false }}
        selectionColumnDef={{ width: 44, resizable: false, suppressHeaderMenuButton: true }}
        rowData={lignes}
        columnDefs={colonnes}
        defaultColDef={defaultColDef}
        context={contexte}
        getRowId={(p) => p.data.cle}
        singleClickEdit={false}
        stopEditingWhenCellsLoseFocus
        tooltipShowDelay={200}
        onGridReady={(e) => {
          api.current = e.api
        }}
        // Numéros de ligne recalculés après ajout / suppression
        onRowDataUpdated={(e) => e.api.refreshCells({ columns: ['numero'], force: true })}
        onCellFocused={(e) => {
          const ligne = e.rowIndex !== null && e.rowIndex !== undefined ? lignesRef.current[e.rowIndex] : undefined
          onLigneActive?.(ligne ?? null)
        }}
        onCellValueChanged={(e) => {
          const maj = { ...e.data }
          // Changement de compte : le tiers n'est conservé que s'il appartient au nouveau compte collectif
          if (e.colDef.field === 'compte_id') {
            const compte = parId.get(maj.compte_id ?? -1)
            if (!compte?.collectif || tiersParId.get(maj.tiers_id ?? -1)?.compte_id !== compte.id) maj.tiers_id = null
            if (!maj.libelle) maj.libelle = libelleParDefaut
          }
          // Un montant au débit efface le crédit (et inversement)
          if (e.colDef.field === 'debit' && maj.debit) maj.credit = ''
          if (e.colDef.field === 'credit' && maj.credit) maj.debit = ''
          onChange(avecLigneFinale(lignesRef.current.map((l) => (l.cle === maj.cle ? maj : l))))
        }}
      />
    </div>
  )
})
