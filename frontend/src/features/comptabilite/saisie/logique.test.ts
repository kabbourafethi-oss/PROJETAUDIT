import { describe, expect, it } from 'vitest'
import { dateDepuisMoisJour, erreursParLigne, ligneVide, moisExercice, montantEquilibre, normaliserMontant, totaux, versApi, type LigneSaisie } from './logique'

const l = (debit: string, credit: string, compte_id: number | null = 1): LigneSaisie => ({ ...ligneVide(), compte_id, debit, credit })

describe('saisie — logique', () => {
  it('calcule les totaux exacts', () => {
    const t = totaux([l('0.1', ''), l('0.2', ''), l('', '0.3')])
    expect(t.ecart).toBe(0n)
    expect(t.debit).toBe(300n)
  })

  it('propose le montant qui équilibre la pièce (touche =)', () => {
    const lignes = [l('1190', ''), l('', '1000'), l('', '')]
    expect(montantEquilibre(lignes, 2, 'credit')).toBe('190.000')
    expect(montantEquilibre(lignes, 2, 'debit')).toBeNull()
    expect(montantEquilibre([l('100', ''), l('', '100')], 1, 'credit')).toBe('100.000')
  })

  it('normalise les saisies de montants', () => {
    expect(normaliserMontant('1 234,5')).toBe('1234.500')
    expect(normaliserMontant('')).toBe('')
    expect(normaliserMontant('abc')).toBe('abc')
  })

  it("prépare les lignes pour l'API en retirant les lignes vides", () => {
    const lignes = [l('10', ''), ligneVide(), l('', '10', 2)]
    expect(versApi(lignes)).toEqual([
      { compte_id: 1, tiers_id: null, libelle: null, debit: '10', credit: '0', echeance: null, operation_tresorerie_id: null },
      { compte_id: 2, tiers_id: null, libelle: null, debit: '0', credit: '10', echeance: null, operation_tresorerie_id: null },
    ])
  })

  it("liste les mois de l'exercice, y compris à cheval sur deux années", () => {
    expect(moisExercice('2026-01-01', '2026-12-31')).toHaveLength(12)
    expect(moisExercice('2025-07-01', '2026-06-30')).toEqual([
      '2025-07', '2025-08', '2025-09', '2025-10', '2025-11', '2025-12', '2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06',
    ])
  })

  it('compose la date à partir du mois et du jour, bornée à la fin du mois', () => {
    expect(dateDepuisMoisJour('2026-03', 7)).toBe('2026-03-07')
    expect(dateDepuisMoisJour('2026-02', 31)).toBe('2026-02-28')
    expect(dateDepuisMoisJour('2028-02', 30)).toBe('2028-02-29')
    expect(dateDepuisMoisJour('2026-04', 0)).toBe('2026-04-01')
  })

  it('rattache les erreurs API à la bonne ligne malgré les lignes vides', () => {
    const lignes = [l('10', ''), ligneVide(), l('', '10', 2)]
    const { parLigne, globales } = erreursParLigne(lignes, {
      'lignes.1.compte_id': ['Compte inconnu'],
      lignes: ['Écriture déséquilibrée'],
    })
    expect(parLigne[lignes[2]!.cle]).toEqual({ compte_id: 'Compte inconnu' })
    expect(globales).toEqual(['Écriture déséquilibrée'])
  })
})
