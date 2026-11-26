import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import ar from './ar.json'
import en from './en.json'
import fr from './fr.json'

export const LANGUES = { fr: 'Français', ar: 'العربية', en: 'English' } as const
export type Langue = keyof typeof LANGUES

void i18n.use(initReactI18next).init({
  resources: { fr: { translation: fr }, ar: { translation: ar }, en: { translation: en } },
  lng: 'fr',
  fallbackLng: 'fr',
  interpolation: { escapeValue: false },
})

/** Applique la langue et le sens d'écriture (RTL pour l'arabe). */
export function changerLangue(langue: Langue): void {
  void i18n.changeLanguage(langue)
  document.documentElement.lang = langue
  document.documentElement.dir = langue === 'ar' ? 'rtl' : 'ltr'
}

export default i18n
