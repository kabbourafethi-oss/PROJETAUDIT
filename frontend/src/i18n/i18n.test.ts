import { describe, expect, it } from 'vitest'
import { MENU, tousLesEcrans, traduireMenu } from '@/components/layout/menu'
import ar from './ar.json'
import en from './en.json'
import fr from './fr.json'

type Arbre = { [cle: string]: string | Arbre }

/** Clés « a.b.c » d'un fichier de traduction. */
function cles(arbre: Arbre, prefixe = ''): string[] {
  return Object.entries(arbre).flatMap(([k, v]) => (typeof v === 'string' ? [prefixe + k] : cles(v, `${prefixe}${k}.`)))
}

describe('traductions', () => {
  it.each([
    ['en', en],
    ['ar', ar],
  ])('%s traduit tous les modules, sections et écrans du menu', (_, langue) => {
    const menu = langue.menu as unknown as { modules: Record<string, string>; sections: Record<string, string>; ecrans: Record<string, string> }
    expect(MENU.map((m) => m.id).filter((id) => !menu.modules[id])).toEqual([])
    expect([...new Set(MENU.flatMap((m) => (m.sections ?? []).map((s) => s.titre)))].filter((s) => !menu.sections[s])).toEqual([])
    expect(tousLesEcrans().map((e) => e.path).filter((p) => !menu.ecrans[p])).toEqual([])
  })

  it.each([
    ['en', en],
    ['ar', ar],
  ])('%s reprend toutes les clés de l’habillage français', (_, langue) => {
    const attendues = cles(fr as unknown as Arbre)
    const presentes = new Set(cles(langue as unknown as Arbre))
    expect(attendues.filter((c) => !presentes.has(c))).toEqual([])
  })

  it('traduit le menu avec repli sur le libellé français', () => {
    const t = (cle: string, o: { defaultValue: string }) => (cle === 'menu.modules.paie' ? 'Payroll' : o.defaultValue)
    const menu = traduireMenu(t)
    expect(menu.find((m) => m.id === 'paie')?.label).toBe('Payroll')
    expect(menu.find((m) => m.id === 'dm')?.label).toBe('Déclaration mensuelle')
  })
})
