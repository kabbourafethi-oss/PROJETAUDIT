import { useMemo } from 'react'
import { useTranslation } from 'react-i18next'
import { traduireMenu } from './menu'

/** Menu dans la langue de l'interface (recalculé au changement de langue). */
export function useMenu() {
  const { t, i18n } = useTranslation()
  // eslint-disable-next-line react-hooks/exhaustive-deps -- recalcul à chaque changement de langue
  return useMemo(() => traduireMenu((cle, options) => t(cle, options)), [t, i18n.language])
}
