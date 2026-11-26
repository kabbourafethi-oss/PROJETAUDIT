import { beforeEach, describe, expect, it } from 'vitest'
import { useContextStore } from './contextStore'

const ent = (id: number) => ({ id, code: `D${id}`, raison_sociale: `Société ${id}`, couleur: null })
const exo = { id: 10, code: '2026', date_debut: '2026-01-01', date_fin: '2026-12-31', statut: 'ouvert' }

describe('contextStore', () => {
  beforeEach(() => useContextStore.getState().reinitialiser())

  it("réinitialise l'exercice quand l'entreprise change", () => {
    const s = useContextStore.getState()
    s.choisirEntreprise(ent(1))
    s.choisirExercice(exo)
    useContextStore.getState().choisirEntreprise(ent(2))

    expect(useContextStore.getState().entreprise?.id).toBe(2)
    expect(useContextStore.getState().exercice).toBeNull()
  })

  it("conserve l'exercice si on re-sélectionne la même entreprise", () => {
    const s = useContextStore.getState()
    s.choisirEntreprise(ent(1))
    s.choisirExercice(exo)
    useContextStore.getState().choisirEntreprise(ent(1))

    expect(useContextStore.getState().exercice?.id).toBe(10)
  })

  it('persiste le contexte dans le localStorage', () => {
    useContextStore.getState().choisirEntreprise(ent(3))
    expect(localStorage.getItem('comptapro.contexte')).toContain('"id":3')
  })
})
