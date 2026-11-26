import { describe, expect, it } from 'vitest'
import { completerDisposition, DISPOSITION_DEFAUT } from './catalogue'

describe('disposition du tableau de bord', () => {
  it('utilise la disposition par défaut sans préférence enregistrée', () => {
    expect(completerDisposition(null)).toEqual(DISPOSITION_DEFAUT)
  })

  it('ajoute en bas les widgets apparus depuis l’enregistrement', () => {
    const d = completerDisposition({ disposition: [{ i: 'releves', x: 0, y: 0, w: 12, h: 10 }], masques: [] })
    const ids = d.disposition.map((l) => l.i)

    expect(ids[0]).toBe('releves')
    expect(ids).toContain('ca')
    expect(Math.min(...d.disposition.filter((l) => l.i !== 'releves').map((l) => l.y))).toBeGreaterThanOrEqual(10)
  })

  it('ignore les widgets et masques inconnus (widget retiré)', () => {
    const d = completerDisposition({ disposition: [{ i: 'ancien', x: 0, y: 0, w: 4, h: 4 }], masques: ['ancien', 'taches'] })
    expect(d.disposition.some((l) => l.i === 'ancien')).toBe(false)
    expect(d.masques).toEqual(['taches'])
  })
})
