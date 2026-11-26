import { CalendarClock, FileStack, Landmark, Link2, ListTodo, TrendingUp } from 'lucide-react'
import type { Disposition } from './api'

/** Catalogue des widgets du tableau de bord. */
export const WIDGETS = {
  releves: { titre: 'Relevés bancaires à traiter', icone: Landmark },
  documents: { titre: 'Documents envoyés par client', icone: FileStack },
  lettrage: { titre: 'Lettrage à faire', icone: Link2 },
  ca: { titre: "Chiffre d'affaires et résultat", icone: TrendingUp },
  echeancier: { titre: 'Échéancier fiscal', icone: CalendarClock },
  taches: { titre: 'Mes tâches', icone: ListTodo },
} as const

export type IdWidget = keyof typeof WIDGETS

/** Disposition par défaut sur 12 colonnes (unité de hauteur : 36 px). */
export const DISPOSITION_DEFAUT: Disposition = {
  disposition: [
    { i: 'releves', x: 0, y: 0, w: 6, h: 9 },
    { i: 'lettrage', x: 6, y: 0, w: 6, h: 9 },
    { i: 'ca', x: 0, y: 9, w: 8, h: 9 },
    { i: 'echeancier', x: 8, y: 9, w: 4, h: 9 },
    { i: 'documents', x: 0, y: 18, w: 6, h: 5 },
    { i: 'taches', x: 6, y: 18, w: 6, h: 5 },
  ],
  masques: [],
}

/** Complète une disposition enregistrée avec les widgets apparus depuis (ajoutés en bas). */
export function completerDisposition(d: Disposition | null | undefined): Disposition {
  if (!d) return DISPOSITION_DEFAUT
  const presents = new Set(d.disposition.map((l) => l.i))
  const basY = Math.max(0, ...d.disposition.map((l) => l.y + l.h))
  const manquants = DISPOSITION_DEFAUT.disposition.filter((l) => !presents.has(l.i)).map((l) => ({ ...l, y: basY + l.y }))
  return { disposition: [...d.disposition.filter((l) => l.i in WIDGETS), ...manquants], masques: d.masques.filter((m) => m in WIDGETS) }
}
