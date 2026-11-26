import { depuisMillimes, sommeMillimes, versMillimes } from '@/lib/money'

/**
 * Logique pure de la grille de saisie (sans React ni AG Grid) : testable unitairement.
 */

export type LigneSaisie = {
  cle: string
  compte_id: number | null
  tiers_id: number | null
  libelle: string
  debit: string
  credit: string
  echeance: string
  operation_tresorerie_id: number | null
}

let compteur = 0
export const nouvelleCle = () => `l${Date.now().toString(36)}${(compteur++).toString(36)}`

export const ligneVide = (): LigneSaisie => ({
  cle: nouvelleCle(),
  compte_id: null,
  tiers_id: null,
  libelle: '',
  debit: '',
  credit: '',
  echeance: '',
  operation_tresorerie_id: null,
})

/** Mois (AAAA-MM) couverts par l'exercice, dans l'ordre. */
export function moisExercice(debut: string, fin: string): string[] {
  const mois: string[] = []
  let [a, m] = [Number(debut.slice(0, 4)), Number(debut.slice(5, 7))]
  const [af, mf] = [Number(fin.slice(0, 4)), Number(fin.slice(5, 7))]
  while (a < af || (a === af && m <= mf)) {
    mois.push(`${a}-${String(m).padStart(2, '0')}`)
    m += 1
    if (m > 12) [a, m] = [a + 1, 1]
  }
  return mois
}

/** Date AAAA-MM-JJ à partir d'un mois (AAAA-MM) et d'un jour, bornée au dernier jour du mois. */
export function dateDepuisMoisJour(mois: string, jour: number): string {
  const dernier = new Date(Date.UTC(Number(mois.slice(0, 4)), Number(mois.slice(5, 7)), 0)).getUTCDate()
  const j = Math.min(Math.max(1, Math.trunc(jour) || 1), dernier)
  return `${mois}-${String(j).padStart(2, '0')}`
}

/** Garantit une ligne vide en fin de grille (Tab y passe naturellement). */
export function avecLigneFinale(lignes: LigneSaisie[]): LigneSaisie[] {
  return lignes.length === 0 || !estVide(lignes[lignes.length - 1]!) ? [...lignes, ligneVide()] : lignes
}

export const estVide = (l: LigneSaisie) => l.compte_id === null && montantNul(l.debit) && montantNul(l.credit)

function montantNul(v: string): boolean {
  if (v.trim() === '') return true
  try {
    return versMillimes(v) === 0n
  } catch {
    return false
  }
}

/** Totaux exacts de la pièce (millimes). */
export function totaux(lignes: LigneSaisie[]) {
  const debit = sommeMillimes(lignes.map((l) => l.debit))
  const credit = sommeMillimes(lignes.map((l) => l.credit))
  return { debit, credit, ecart: debit - credit }
}

/**
 * Montant qui équilibre la pièce si on le place sur la ligne `index`, dans la colonne `sens`
 * (touche « = »). Renvoie null si la pièce est déjà équilibrée ou si le sens ne convient pas.
 */
export function montantEquilibre(lignes: LigneSaisie[], index: number, sens: 'debit' | 'credit'): string | null {
  const autres = lignes.filter((_, i) => i !== index)
  const { ecart } = totaux(autres)
  const montant = sens === 'debit' ? -ecart : ecart
  return montant > 0n ? depuisMillimes(montant) : null
}

/** Normalise une saisie de montant ("1 234,5" → "1234.500"), '' si vide, inchangée si invalide. */
export function normaliserMontant(v: string): string {
  const t = v.replace(/[\s  ]/g, '').replace(',', '.')
  if (t === '') return ''
  try {
    return depuisMillimes(versMillimes(t))
  } catch {
    return v
  }
}

/** Lignes envoyées à l'API (lignes vides retirées). */
export function versApi(lignes: LigneSaisie[]) {
  return lignes
    .filter((l) => !estVide(l))
    .map((l) => ({
      compte_id: l.compte_id,
      tiers_id: l.tiers_id,
      libelle: l.libelle || null,
      debit: l.debit || '0',
      credit: l.credit || '0',
      echeance: l.echeance || null,
      operation_tresorerie_id: l.operation_tresorerie_id,
    }))
}

/**
 * Erreurs API « lignes.N.champ » → { cléLigne: { champ: message } }.
 * N est l'index parmi les lignes NON vides envoyées.
 */
export function erreursParLigne(lignes: LigneSaisie[], erreurs: Record<string, string[]>) {
  const envoyees = lignes.filter((l) => !estVide(l))
  const parLigne: Record<string, Record<string, string>> = {}
  const globales: string[] = []

  for (const [cle, messages] of Object.entries(erreurs)) {
    const m = /^lignes\.(\d+)\.(\w+)$/.exec(cle)
    const ligne = m ? envoyees[Number(m[1])] : undefined
    if (m && ligne) {
      parLigne[ligne.cle] = { ...parLigne[ligne.cle], [m[2]!]: messages[0] ?? '' }
    } else {
      globales.push(...messages)
    }
  }
  return { parLigne, globales }
}
