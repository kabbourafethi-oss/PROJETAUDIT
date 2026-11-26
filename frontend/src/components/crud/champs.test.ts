import { describe, expect, it } from 'vitest'
import { schemaDepuisChamps, versApi, versFormulaire, type Champ } from './champs'

const champs: Champ[] = [
  { nom: 'numero', libelle: 'Numéro', type: 'texte', requis: true, motif: { regex: /^[1-7]\d{1,9}$/, message: 'Numéro invalide' } },
  { nom: 'compte_id', libelle: 'Compte', type: 'reference' },
  { nom: 'taux', libelle: 'Taux', type: 'decimal' },
  { nom: 'code', libelle: 'Code', type: 'texte', majuscules: true },
  { nom: 'actif', libelle: 'Actif', type: 'case' },
]

describe('champs de formulaire', () => {
  it('valide obligatoire et motif', () => {
    const schema = schemaDepuisChamps(champs)
    const base = { numero: '', compte_id: '', taux: '', code: '', actif: true }
    expect(schema.safeParse(base).success).toBe(false)
    expect(schema.safeParse({ ...base, numero: '801' }).success).toBe(false)
    expect(schema.safeParse({ ...base, numero: '411' }).success).toBe(true)
    expect(schema.safeParse({ ...base, numero: '411', taux: 'abc' }).success).toBe(false)
  })

  it("convertit vers l'API", () => {
    expect(versApi(champs, { numero: ' 411 ', compte_id: '12', taux: '19,5', code: 'bq2', actif: false })).toEqual({
      numero: '411',
      compte_id: 12,
      taux: '19.5',
      code: 'BQ2',
      actif: false,
    })
    expect(versApi(champs, { numero: '411', compte_id: '', taux: '', code: '', actif: true }).compte_id).toBeNull()
  })

  it('prépare les valeurs du formulaire depuis un enregistrement', () => {
    expect(versFormulaire(champs, { numero: '411', compte_id: 3, taux: null, actif: 1 })).toEqual({
      numero: '411',
      compte_id: '3',
      taux: '',
      code: '',
      actif: true,
    })
  })
})
