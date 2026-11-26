import { useMe } from '@/features/auth/api'

/**
 * Droits d'écriture côté interface (miroir des Gates Laravel « gerer-cabinet » et « ecrire-dossier »).
 * L'API reste la seule garante : ceci ne sert qu'à masquer les actions interdites.
 */
export function useDroits() {
  const { data: user } = useMe()
  const roles = user?.roles ?? []
  const gererCabinet = roles.some((r) => r === 'admin_cabinet' || r === 'expert_comptable')
  const ecrireDossier = gererCabinet || roles.some((r) => r === 'collaborateur' || r === 'assistant_paie')

  return { gererCabinet, ecrireDossier }
}
