import { describe, expect, it } from 'vitest'
import { depuisMillimes, estNegatif, formatMontant, sommeMillimes, versMillimes } from './money'

const S = ' '

describe('formatMontant', () => {
  it('formate avec 3 décimales et séparateur de milliers', () => {
    expect(formatMontant('1234567.5')).toBe(`1${S}234${S}567,500`)
    expect(formatMontant('0')).toBe('0,000')
    expect(formatMontant('999')).toBe('999,000')
  })

  it('gère les négatifs', () => {
    expect(formatMontant('-1500.25')).toBe(`-1${S}500,250`)
    expect(estNegatif('-0.001')).toBe(true)
    expect(estNegatif('12')).toBe(false)
  })

  it('arrondit au millime le plus proche', () => {
    expect(formatMontant('0.0005')).toBe('0,001')
    expect(formatMontant('0.0004')).toBe('0,000')
    expect(formatMontant('-2.9995')).toBe('-3,000')
  })

  it('ne perd pas de précision sur les grands montants', () => {
    expect(formatMontant('123456789012.345')).toBe(`123${S}456${S}789${S}012,345`)
    expect(versMillimes('0.1') + versMillimes('0.2')).toBe(versMillimes('0.3'))
  })

  it('accepte la virgule et renvoie vide pour null', () => {
    expect(formatMontant('12,5')).toBe('12,500')
    expect(formatMontant(null)).toBe('')
  })

  it('additionne exactement et reconvertit', () => {
    expect(depuisMillimes(sommeMillimes(['0.1', '0.2', '', null, 'abc']))).toBe('0.300')
    expect(depuisMillimes(-1500n)).toBe('-1.500')
    expect(depuisMillimes(0n)).toBe('0.000')
  })

  it('rejette une saisie invalide', () => {
    expect(() => formatMontant('abc')).toThrow()
  })
})
