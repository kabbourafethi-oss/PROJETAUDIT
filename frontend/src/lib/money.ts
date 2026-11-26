/**
 * Formatage des montants en TND (3 décimales = millimes).
 *
 * Règle : aucun calcul en virgule flottante. L'API renvoie les montants en chaîne
 * ("1234.500") ; on travaille en BigInt sur les millimes.
 */

const DECIMALES = 3
const ECHELLE = 10n ** BigInt(DECIMALES)
/** Espace insécable : séparateur de milliers. */
export const SEP_MILLIERS = ' '

/** Convertit "1234.5" / "-0.0005" / 12.3 en millimes (arrondi demi-supérieur, à partir de zéro). */
export function versMillimes(valeur: string | number): bigint {
  const texte = typeof valeur === 'number' ? valeur.toFixed(DECIMALES + 1) : valeur.trim().replace(',', '.')

  const m = /^([+-])?(\d*)(?:\.(\d*))?$/.exec(texte)
  if (!m || (m[2] === '' && (m[3] ?? '') === '')) {
    throw new Error(`Montant invalide : « ${valeur} »`)
  }

  const negatif = m[1] === '-'
  const entier = BigInt(m[2] || '0')
  const decimales = (m[3] ?? '').padEnd(DECIMALES + 1, '0')

  let millimes = entier * ECHELLE + BigInt(decimales.slice(0, DECIMALES))
  if (Number(decimales[DECIMALES]) >= 5) millimes += 1n

  return negatif ? -millimes : millimes
}

/** Formate en « 1 234 567,890 ». Renvoie '' pour null / undefined / ''. */
export function formatMontant(valeur: string | number | null | undefined): string {
  if (valeur === null || valeur === undefined || valeur === '') return ''

  const millimes = versMillimes(valeur)
  const negatif = millimes < 0n
  const abs = negatif ? -millimes : millimes

  const entier = (abs / ECHELLE).toString().replace(/\B(?=(\d{3})+(?!\d))/g, SEP_MILLIERS)
  const decimales = (abs % ECHELLE).toString().padStart(DECIMALES, '0')

  return `${negatif ? '-' : ''}${entier},${decimales}`
}

/** Millimes → chaîne canonique API ("1234.500"). */
export function depuisMillimes(millimes: bigint): string {
  const negatif = millimes < 0n
  const abs = negatif ? -millimes : millimes
  return `${negatif ? '-' : ''}${abs / ECHELLE}.${(abs % ECHELLE).toString().padStart(DECIMALES, '0')}`
}

/** Somme exacte de montants (chaînes vides ou invalides ignorées) → millimes. */
export function sommeMillimes(valeurs: Array<string | number | null | undefined>): bigint {
  let total = 0n
  for (const v of valeurs) {
    if (v === null || v === undefined || v === '') continue
    try {
      total += versMillimes(v)
    } catch {
      /* saisie invalide : ignorée dans le total, signalée par l'API */
    }
  }
  return total
}

export function estNegatif(valeur: string | number | null | undefined): boolean {
  if (valeur === null || valeur === undefined || valeur === '') return false
  return versMillimes(valeur) < 0n
}
