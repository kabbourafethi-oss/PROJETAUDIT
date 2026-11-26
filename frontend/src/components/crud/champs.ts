import { z } from 'zod'

/**
 * Description déclarative d'un champ de formulaire de référentiel.
 */
export type OptionListe = { valeur: string; libelle: string }

export type Champ = {
  nom: string
  libelle: string
  type: 'texte' | 'nombre' | 'decimal' | 'date' | 'case' | 'liste' | 'reference' | 'couleur'
  requis?: boolean
  motif?: { regex: RegExp; message: string }
  majuscules?: boolean
  options?: OptionListe[]
  /** Champ « reference » : liste d'enregistrements d'une autre ressource (valeur = id) */
  source?: { endpoint: string; parDossier?: boolean; params?: Record<string, unknown>; libelle: (r: Record<string, unknown>) => string }
  aide?: string
  placeholder?: string
  pleineLargeur?: boolean
  /** Affiché seulement si la condition est vraie */
  visible?: (valeurs: Record<string, unknown>) => boolean
}

export type Valeurs = Record<string, string | boolean>

/** Schéma Zod construit à partir des champs (validation immédiate côté client). */
export function schemaDepuisChamps(champs: Champ[]) {
  const forme: Record<string, z.ZodTypeAny> = {}
  for (const c of champs) {
    if (c.type === 'case') {
      forme[c.nom] = z.boolean()
      continue
    }
    let s = z.string().trim()
    if (c.requis) s = s.min(1, 'Champ obligatoire.')
    if (c.motif) {
      const { regex, message } = c.motif
      forme[c.nom] = s.refine((v) => v === '' || regex.test(v), message)
      continue
    }
    if (c.type === 'decimal' || c.type === 'nombre') {
      forme[c.nom] = s.refine((v) => v === '' || /^-?\d+([.,]\d+)?$/.test(v), 'Nombre invalide.')
      continue
    }
    forme[c.nom] = s
  }
  return z.object(forme)
}

/** Valeurs de formulaire (chaînes / booléens) à partir d'un enregistrement ou des défauts. */
export function versFormulaire(champs: Champ[], source: Record<string, unknown>): Valeurs {
  const v: Valeurs = {}
  for (const c of champs) {
    const brut = source[c.nom]
    if (c.type === 'case') v[c.nom] = Boolean(brut)
    else v[c.nom] = brut === null || brut === undefined ? '' : String(brut)
  }
  return v
}

/** Données envoyées à l'API : chaînes vides → null, références → nombres. */
export function versApi(champs: Champ[], valeurs: Valeurs): Record<string, unknown> {
  const sortie: Record<string, unknown> = {}
  for (const c of champs) {
    const v = valeurs[c.nom]
    if (c.type === 'case') {
      sortie[c.nom] = Boolean(v)
      continue
    }
    const texte = typeof v === 'string' ? v.trim() : ''
    if (texte === '') sortie[c.nom] = null
    else if (c.type === 'reference' || c.type === 'nombre') sortie[c.nom] = Number(texte)
    else if (c.type === 'decimal') sortie[c.nom] = texte.replace(',', '.')
    else sortie[c.nom] = c.majuscules ? texte.toUpperCase() : texte
  }
  return sortie
}
