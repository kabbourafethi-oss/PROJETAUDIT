import { useQuery } from '@tanstack/react-query'
import { http } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'

export type Perimetre = 'all' | 'current'

export type Kpis = {
  pieces_a_traiter: { disponible: boolean; total: number; dossiers: number }
  lignes_a_lettrer: { total: number; dossiers: number }
  resultat: { exercice: string; montant: string } | null
}

export type DossierResume = { entreprise_id: number; code: string; raison_sociale: string; couleur: string | null }

export type Releves = {
  releves_non_traites: number
  lignes_a_rapprocher: number
  seuil_jours: number
  par_dossier: (DossierResume & { releves: number; lignes: number; dernier_releve: string | null })[]
  sans_releve: { entreprise_id: number; code: string; raison_sociale: string; jours: number | null }[]
}

export type Lettrage = {
  total: number
  dossiers_concernes: number
  dossiers_total: number
  categories: { clients: number; fournisseurs: number; debiteurs_crediteurs: number }
  par_dossier: (DossierResume & { comptes: number; lignes: number; clients: number; fournisseurs: number; debiteurs_crediteurs: number })[]
}

export type CaResultat = {
  exercice: string
  exercice_precedent: string | null
  mois: { rang: number; mois: string; ca: string; resultat: string; ca_n1: string | null; resultat_n1: string | null }[]
  totaux: { ca: string; resultat: string; ca_n1: string | null; resultat_n1: string | null }
}

export type Echeancier = { dossiers: number; echeances: { code: string; libelle: string; date: string; jours: number }[] }

export type Disposition = { disposition: { i: string; x: number; y: number; w: number; h: number }[]; masques: string[] }

export type Annonce = { id: number; titre: string; contenu: string; lien: string | null; libelle_lien: string | null; affichage: 'banniere' | 'popup' }

/** Requête d'un indicateur : la clé dépend du périmètre et du dossier ouvert. */
function useIndicateur<T>(chemin: string, perimetre: Perimetre, actif = true) {
  const entreprise = useContextStore((s) => s.entreprise?.id)
  const exercice = useContextStore((s) => s.exercice?.id)
  return useQuery({
    queryKey: ['dashboard', chemin, perimetre, perimetre === 'current' ? entreprise : null, exercice],
    queryFn: async () => (await http.get<{ data: T }>(`/dashboard/${chemin}`, { params: { scope: perimetre } })).data.data,
    enabled: actif && (perimetre === 'all' || entreprise !== undefined),
    staleTime: 60_000,
  })
}

export const useKpis = (p: Perimetre) => useIndicateur<Kpis>('kpis', p)
export const useReleves = (p: Perimetre) => useIndicateur<Releves>('releves', p)
export const useLettrage = (p: Perimetre) => useIndicateur<Lettrage>('lettrage', p)
export const useEcheancier = (p: Perimetre) => useIndicateur<Echeancier>('echeancier', p)
export function useCaResultat() {
  const exercice = useContextStore((s) => s.exercice?.id)
  return useIndicateur<CaResultat | null>('ca-resultat', 'current', exercice !== undefined)
}

export function useDisposition() {
  return useQuery({
    queryKey: ['dashboard', 'disposition'],
    queryFn: async () => (await http.get<{ data: Disposition | null }>('/dashboard/disposition')).data.data,
    staleTime: Infinity,
  })
}

export function useAnnonces() {
  return useQuery({
    queryKey: ['annonces', 'actives'],
    queryFn: async () => (await http.get<{ data: Annonce[] }>('/annonces/actives')).data.data,
    staleTime: 5 * 60_000,
  })
}

/** Libellé court d'un mois « 2026-03 » → « mars ». */
export const moisCourt = (m: string) => new Date(`${m}-01T00:00:00`).toLocaleDateString('fr-FR', { month: 'short' }).replace('.', '')
