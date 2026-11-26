import { toast } from 'sonner'
import { http, messageErreur } from './http'

/**
 * Télécharge un état exporté (xlsx / pdf). Passe par axios pour transmettre
 * les cookies de session et les en-têtes de contexte comptable.
 */
export async function telechargerEtat(chemin: string, params: Record<string, unknown>, format: 'xlsx' | 'pdf'): Promise<void> {
  try {
    const reponse = await http.get<Blob>(chemin, { params: { ...nettoyer(params), format }, responseType: 'blob' })
    const disposition = String(reponse.headers['content-disposition'] ?? '')
    const nom = /filename="?([^";]+)"?/.exec(disposition)?.[1] ?? `etat.${format}`

    const url = URL.createObjectURL(reponse.data)
    const lien = document.createElement('a')
    lien.href = url
    lien.download = nom
    lien.click()
    URL.revokeObjectURL(url)
  } catch (e) {
    toast.error(messageErreur(e))
  }
}

/** Retire les paramètres vides et convertit les booléens (Laravel attend 0/1). */
export function nettoyer(params: Record<string, unknown>): Record<string, unknown> {
  return Object.fromEntries(
    Object.entries(params)
      .filter(([, v]) => v !== '' && v !== null && v !== undefined)
      .map(([k, v]) => [k, typeof v === 'boolean' ? Number(v) : v]),
  )
}
