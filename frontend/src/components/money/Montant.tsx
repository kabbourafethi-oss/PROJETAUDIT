import { estNegatif, formatMontant } from '@/lib/money'
import { cn } from '@/lib/utils'

/** Montant aligné à droite, 3 décimales, séparateur de milliers, négatif en rouge. Zéro affiché vide si `masquerZero`. */
export function Montant({ valeur, masquerZero = false, className }: { valeur: string | null | undefined; masquerZero?: boolean; className?: string }) {
  if (valeur === null || valeur === undefined || valeur === '') return null
  const texte = formatMontant(valeur)
  if (masquerZero && texte === '0,000') return null
  return <span className={cn('tabular whitespace-nowrap', estNegatif(valeur) && 'text-danger', className)}>{texte}</span>
}
