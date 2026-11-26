import { useState } from 'react'
import { useContextStore } from '@/stores/contextStore'

export const MOIS = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre']

/** Mois / année de travail des écrans de paie : année de l'exercice, mois courant. */
export function usePeriode() {
  const exercice = useContextStore((s) => s.exercice)
  const [annee, setAnnee] = useState(() => Number((exercice?.date_debut ?? new Date().toISOString()).slice(0, 4)))
  const [mois, setMois] = useState(() => new Date().getMonth() + 1)
  return { annee, setAnnee, mois, setMois }
}
