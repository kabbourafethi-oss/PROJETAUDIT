import type { CustomCellEditorProps } from 'ag-grid-react'
import { useEffect, useMemo, useRef, useState } from 'react'
import { normaliser } from '@/components/layout/menu'
import { cn } from '@/lib/utils'
import type { CompteRef, TiersRef } from '../api'
import { montantEquilibre, normaliserMontant, type LigneSaisie } from './logique'

/** Contexte partagé avec les éditeurs via `context` d'AG Grid. */
export type ContexteGrille = {
  comptes: CompteRef[]
  tiers: TiersRef[]
  lignes: () => LigneSaisie[]
}

type Option = { id: number; code: string; libelle: string }

/**
 * Éditeur à autocomplétion (compte ou tiers) : filtre par début de code ou par libellé,
 * flèches pour naviguer, Entrée / Tab pour valider.
 */
function EditeurListe({ props, options }: { props: CustomCellEditorProps<LigneSaisie, number | null, ContexteGrille>; options: Option[] }) {
  const initial = props.eventKey && props.eventKey.length === 1 ? props.eventKey : ''
  const [terme, setTerme] = useState(initial)
  const [actif, setActif] = useState(0)
  const champ = useRef<HTMLInputElement>(null)

  const resultats = useMemo(() => {
    const t = normaliser(terme.trim())
    if (!t) return options.slice(0, 50)
    return options.filter((o) => o.code.toLowerCase().startsWith(t) || normaliser(o.libelle).includes(t)).slice(0, 50)
  }, [terme, options])

  // Sélection courante lue par l'écouteur natif ci-dessous
  const selection = useRef<Option | undefined>(undefined)
  useEffect(() => {
    selection.current = resultats[actif]
  }, [resultats, actif])

  // Entrée / Tab : écouteur NATIF sur le champ. React délègue ses événements à la racine,
  // alors qu'AG Grid écoute plus bas dans le DOM et fermerait l'éditeur avant que
  // la valeur soit transmise. Un écouteur sur la cible elle-même passe en premier.
  const onValueChange = props.onValueChange
  useEffect(() => {
    const el = champ.current
    el?.focus()
    const valider = (e: KeyboardEvent) => {
      if ((e.key === 'Enter' || e.key === 'Tab') && selection.current) onValueChange(selection.current.id)
    }
    el?.addEventListener('keydown', valider)
    return () => el?.removeEventListener('keydown', valider)
  }, [onValueChange])

  const choisir = (o: Option | undefined) => {
    if (o) props.onValueChange(o.id)
    props.stopEditing()
  }

  return (
    <div className="w-80 rounded-lg border border-line bg-surface text-sm shadow-xl">
      <input
        ref={champ}
        value={terme}
        onChange={(e) => {
          setTerme(e.target.value)
          setActif(0)
        }}
        onKeyDown={(e) => {
          if (e.key === 'ArrowDown') {
            e.preventDefault()
            e.stopPropagation()
            setActif((a) => Math.min(a + 1, resultats.length - 1))
          } else if (e.key === 'ArrowUp') {
            e.preventDefault()
            e.stopPropagation()
            setActif((a) => Math.max(a - 1, 0))
          }
        }}
        placeholder="Numéro ou libellé…"
        className="h-9 w-full rounded-t-lg border-b border-line bg-transparent px-3 outline-none"
      />
      <ul className="max-h-64 overflow-y-auto py-1" role="listbox">
        {resultats.length === 0 && <li className="px-3 py-2 text-ink-muted">Aucun résultat</li>}
        {resultats.map((o, i) => (
          <li
            key={o.id}
            role="option"
            aria-selected={i === actif}
            onMouseDown={(e) => {
              e.preventDefault()
              choisir(o)
            }}
            className={cn('flex cursor-pointer gap-2 px-3 py-1.5', i === actif ? 'bg-accent-soft text-accent' : 'hover:bg-surface-muted')}
          >
            <span className="w-16 shrink-0 font-mono">{o.code}</span>
            <span className="truncate">{o.libelle}</span>
          </li>
        ))}
      </ul>
    </div>
  )
}

export function EditeurCompte(props: CustomCellEditorProps<LigneSaisie, number | null, ContexteGrille>) {
  const options = useMemo(
    () => props.context.comptes.filter((c) => c.actif).map((c) => ({ id: c.id, code: c.numero, libelle: c.libelle })),
    [props.context.comptes],
  )
  return <EditeurListe props={props} options={options} />
}

export function EditeurTiers(props: CustomCellEditorProps<LigneSaisie, number | null, ContexteGrille>) {
  const compteId = props.data.compte_id
  const options = useMemo(
    () => props.context.tiers.filter((t) => t.compte_id === compteId).map((t) => ({ id: t.id, code: t.code, libelle: t.nom })),
    [props.context.tiers, compteId],
  )
  return <EditeurListe props={props} options={options} />
}

/**
 * Éditeur de date (AAAA-MM-JJ) : champ date natif du navigateur.
 * Remplace l'éditeur intégré d'AG Grid, qui exige un type de colonne « dateString ».
 */
export function EditeurDate(props: CustomCellEditorProps<LigneSaisie, string, ContexteGrille>) {
  const champ = useRef<HTMLInputElement>(null)
  useEffect(() => champ.current?.focus(), [])

  return (
    <input
      ref={champ}
      type="date"
      defaultValue={props.value ?? ''}
      onChange={(e) => props.onValueChange(e.target.value)}
      className="h-full w-full bg-transparent px-2 outline-none"
    />
  )
}

/**
 * Éditeur de montant : saisie libre ("1 234,5"), normalisée à la sortie.
 * La touche « = » inscrit le montant qui équilibre la pièce.
 */
export function EditeurMontant(props: CustomCellEditorProps<LigneSaisie, string, ContexteGrille>) {
  const sens = props.column.getColId() as 'debit' | 'credit'
  const initial = props.eventKey && /^[\d,.]$/.test(props.eventKey) ? props.eventKey : (props.value ?? '')
  const [valeur, setValeur] = useState(initial)
  const champ = useRef<HTMLInputElement>(null)

  useEffect(() => {
    if (props.eventKey === '=') {
      const lignes = props.context.lignes()
      const montant = montantEquilibre(lignes, props.node.rowIndex ?? -1, sens)
      if (montant) props.onValueChange(montant)
      props.stopEditing()
      return
    }
    champ.current?.focus()
    if (!props.eventKey) champ.current?.select()
    // Exécuté une seule fois à l'ouverture de l'éditeur
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  return (
    <input
      ref={champ}
      value={valeur}
      inputMode="decimal"
      onChange={(e) => {
        const v = e.target.value
        if (v.endsWith('=')) {
          const montant = montantEquilibre(props.context.lignes(), props.node.rowIndex ?? -1, sens)
          if (montant) props.onValueChange(montant)
          props.stopEditing()
          return
        }
        setValeur(v)
        props.onValueChange(normaliserMontant(v))
      }}
      className="h-full w-full bg-transparent px-2 text-right tabular outline-none"
    />
  )
}
