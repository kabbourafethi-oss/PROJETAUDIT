export const MOIS = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre']

export type Resume = {
  id: number
  annee: number
  mois: number
  type: 'principale' | 'rectificative'
  version: number
  statut: 'brouillon' | 'cloturee' | 'ignoree'
  total_retenues: string
  tva_due: string
  credit_tva_anterieur: string
  credit_tva_reporte: string
  total_taxes: string
  total_a_payer: string
  lignes_brouillard: number
  lignes_non_affectees: number
  ecriture_id: number | null
  reference_depot: string | null
  deposee_le: string | null
}

export type LigneDm = { id: number; code: string; libelle: string; section: 'retenue' | 'tva' | 'taxe'; code_rapport: string | null; assiette: string; taux: string | null; montant: string; saisie: boolean }

export type Detail = Resume & {
  lignes: LigneDm[]
  versions: { id: number; version: number; type: string; statut: string; total_a_payer: string }[]
  types_montant: Record<string, 'compte' | 'paie' | 'fixe'>
}

export const STATUTS: Record<string, { libelle: string; ton: 'neutre' | 'succes' | 'alerte' | 'accent' }> = {
  brouillon: { libelle: 'Brouillon', ton: 'alerte' },
  cloturee: { libelle: 'Clôturée', ton: 'succes' },
  ignoree: { libelle: 'Ignorée', ton: 'neutre' },
}
