export type DonneesOcr = {
  date: string | null
  numero: string | null
  matricules: string[]
  ht: string | null
  tva: string | null
  timbre: string | null
  ttc: string | null
  coherent: boolean
  tiers_id: number | null
}

export type DocumentResume = {
  id: number
  numero: string
  annee: number
  mois: number
  nom_fichier: string
  mime: string
  taille: number
  date_piece: string | null
  description: string | null
  statut: string
  statut_libelle: string
  motif_rejet: string | null
  statut_ocr: 'non_analyse' | 'en_cours' | 'termine' | 'echec'
  moteur_ocr: string | null
  message_ocr: string | null
  donnees_ocr: DonneesOcr | null
  statut_ecriture: 'non_genere' | 'a_valider' | 'genere'
  ecritures: { id: number; statut: string; reference: string | null }[]
  type: { id: number; code: string; libelle: string; famille: string | null } | null
  envoye_par: string | null
  envoye_le: string | null
}

export type PropositionDocument = {
  journal_id: number | null
  date: string | null
  reference: string | null
  libelle: string
  lignes: { compte_id: number | null; tiers_id: number | null; libelle: string; debit: string; credit: string }[]
  avertissements: string[]
}

export type TypeDocument ={ id: number; code: string; libelle: string; famille_document_id: number | null; nature: string | null; journal_code: string | null; actif: boolean }
export type Famille = { id: number; code: string; libelle: string; ordre: number; journal_code: string | null; types: TypeDocument[] }
export type Classeur = { familles: Famille[]; sans_famille: TypeDocument[]; statuts: Record<string, string> }

export const STATUTS_OCR: Record<string, { libelle: string; ton: 'neutre' | 'succes' | 'alerte' | 'accent' }> = {
  non_analyse: { libelle: 'Non analysé', ton: 'neutre' },
  en_cours: { libelle: 'En cours', ton: 'accent' },
  termine: { libelle: 'Terminé', ton: 'succes' },
  echec: { libelle: 'Échec', ton: 'alerte' },
}

export const STATUTS_ECRITURE: Record<string, { libelle: string; ton: 'neutre' | 'succes' | 'alerte' | 'accent' }> = {
  non_genere: { libelle: 'Non générée', ton: 'neutre' },
  a_valider: { libelle: 'À valider', ton: 'alerte' },
  genere: { libelle: 'Générée', ton: 'succes' },
}

export const TON_STATUT: Record<string, 'neutre' | 'succes' | 'alerte' | 'accent'> = {
  envoye: 'accent',
  en_traitement: 'alerte',
  a_comptabiliser: 'alerte',
  comptabilise: 'succes',
  traite: 'succes',
  rejete: 'neutre',
}

export const NATURES: Record<string, string> = {
  achat: 'Facture d’achat',
  avoir_achat: 'Avoir d’achat',
  vente: 'Facture de vente',
  avoir_vente: 'Avoir de vente',
}

export const taille = (octets: number) =>
  octets < 1024 ? `${octets} o` : octets < 1024 * 1024 ? `${(octets / 1024).toFixed(0)} Ko` : `${(octets / 1024 / 1024).toFixed(1)} Mo`
