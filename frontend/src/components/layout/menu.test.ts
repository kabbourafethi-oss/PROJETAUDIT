import { describe, expect, it } from 'vitest'
import { MENU, rechercherMenu, tousLesEcrans, trouverEcran } from './menu'

describe('menu', () => {
  it('contient les 14 modules du cahier des charges', () => {
    expect(MENU).toHaveLength(14)
  })

  it('a des chemins uniques', () => {
    const chemins = tousLesEcrans().map((e) => e.path)
    expect(new Set(chemins).size).toBe(chemins.length)
  })

  it('recherche sans tenir compte des accents ni de la casse', () => {
    const res = rechercherMenu('etat de resultat').map((e) => e.path)
    expect(res).toContain('/comptabilite/etats/resultat')
    expect(res).toContain('/modeles/etat-resultat')
  })

  it('recherche aussi par nom de module', () => {
    expect(rechercherMenu('paie').length).toBeGreaterThan(10)
  })

  it('renvoie une liste vide pour une recherche vide', () => {
    expect(rechercherMenu('  ')).toEqual([])
  })

  it('marque la saisie comme nécessitant un contexte', () => {
    expect(trouverEcran('/comptabilite/saisie')?.contexte).toBe(true)
    expect(trouverEcran('/configuration/entreprises')?.contexte).toBe(false)
  })
})
