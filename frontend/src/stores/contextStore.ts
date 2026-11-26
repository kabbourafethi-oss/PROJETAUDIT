import { create } from 'zustand'
import { createJSONStorage, persist } from 'zustand/middleware'

/**
 * Contexte comptable : entreprise + exercice en cours.
 * Persisté en localStorage et envoyé à l'API via X-Entreprise-Id / X-Exercice-Id.
 */

export type EntrepriseRef = { id: number; code: string; raison_sociale: string; couleur: string | null }
export type ExerciceRef = { id: number; code: string; date_debut: string; date_fin: string; statut: string }

type ContextState = {
  entreprise: EntrepriseRef | null
  exercice: ExerciceRef | null
  choisirEntreprise: (e: EntrepriseRef | null) => void
  choisirExercice: (e: ExerciceRef | null) => void
  reinitialiser: () => void
}

/** localStorage peut être indisponible (navigation privée, stockage bloqué). */
const stockageSur = createJSONStorage(() => {
  try {
    return localStorage
  } catch {
    return sessionStorage
  }
})

export const useContextStore = create<ContextState>()(
  persist(
    (set, get) => ({
      entreprise: null,
      exercice: null,
      choisirEntreprise: (entreprise) => {
        // Changer d'entreprise invalide l'exercice choisi.
        if (entreprise?.id !== get().entreprise?.id) set({ entreprise, exercice: null })
      },
      choisirExercice: (exercice) => set({ exercice }),
      reinitialiser: () => set({ entreprise: null, exercice: null }),
    }),
    { name: 'comptapro.contexte', storage: stockageSur, version: 1 },
  ),
)

/** Vrai si entreprise ET exercice sont choisis. */
export const useContexteComplet = () => useContextStore((s) => s.entreprise !== null && s.exercice !== null)
