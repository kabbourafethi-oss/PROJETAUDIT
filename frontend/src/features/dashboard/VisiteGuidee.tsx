import { X } from 'lucide-react'
import { useEffect, useLayoutEffect, useState } from 'react'
import { createPortal } from 'react-dom'
import { Button } from '@/components/ui/button'

export type EtapeVisite = { cible: string; titre: string; texte: string }

/**
 * Visite guidée légère : met en évidence un élément ([data-visite="…"]) et affiche une bulle
 * d'explication. Navigation : Suivant / Précédent, flèches du clavier, Échap pour quitter.
 */
export function VisiteGuidee({ etapes, onFin }: { etapes: EtapeVisite[]; onFin: () => void }) {
  const [index, setIndex] = useState(0)
  const [rect, setRect] = useState<DOMRect | null>(null)
  const etape = etapes[index]!

  // Position de la cible (recalculée au défilement et au redimensionnement)
  useLayoutEffect(() => {
    const el = document.querySelector(`[data-visite="${etape.cible}"]`)
    if (!el) return
    el.scrollIntoView({ block: 'center', behavior: 'smooth' })
    const maj = () => setRect(el.getBoundingClientRect())
    const t = setTimeout(maj, 250)
    window.addEventListener('resize', maj)
    window.addEventListener('scroll', maj, true)
    return () => {
      clearTimeout(t)
      window.removeEventListener('resize', maj)
      window.removeEventListener('scroll', maj, true)
    }
  }, [etape.cible])

  useEffect(() => {
    const touche = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onFin()
      if (e.key === 'ArrowRight') setIndex((i) => Math.min(i + 1, etapes.length - 1))
      if (e.key === 'ArrowLeft') setIndex((i) => Math.max(i - 1, 0))
    }
    document.addEventListener('keydown', touche)
    return () => document.removeEventListener('keydown', touche)
  }, [etapes.length, onFin])

  const marge = 6
  const bulleEnBas = rect ? rect.bottom + 220 < window.innerHeight : true
  const largeur = 340

  return createPortal(
    <div className="fixed inset-0 z-[60]" role="dialog" aria-modal="true" aria-label={`Visite guidée, étape ${index + 1} sur ${etapes.length}`}>
      {/* Zone mise en évidence : l'ombre géante assombrit tout le reste */}
      {rect && (
        <div
          className="pointer-events-none fixed rounded-2xl ring-2 ring-accent transition-all duration-200"
          style={{ top: rect.top - marge, left: rect.left - marge, width: rect.width + marge * 2, height: rect.height + marge * 2, boxShadow: '0 0 0 9999px rgba(10, 14, 30, 0.55)' }}
        />
      )}
      <div
        className="fixed rounded-2xl border border-line bg-surface p-4 text-ink shadow-2xl"
        style={{
          width: largeur,
          left: rect ? Math.min(Math.max(12, rect.left), window.innerWidth - largeur - 12) : '50%',
          top: rect ? (bulleEnBas ? rect.bottom + marge + 10 : undefined) : '40%',
          bottom: rect && !bulleEnBas ? window.innerHeight - rect.top + marge + 10 : undefined,
        }}
      >
        <div className="flex items-start gap-2">
          <p className="font-semibold">{etape.titre}</p>
          <button type="button" onClick={onFin} className="ml-auto text-ink-muted hover:text-ink" aria-label="Quitter la visite">
            <X className="size-4" />
          </button>
        </div>
        <p className="mt-1 text-sm text-ink-muted">{etape.texte}</p>
        <div className="mt-4 flex items-center gap-2">
          <span className="text-xs text-ink-muted">
            {index + 1} / {etapes.length}
          </span>
          <div className="ml-auto flex gap-2">
            {index > 0 && (
              <Button size="sm" variant="outline" onClick={() => setIndex(index - 1)}>
                Précédent
              </Button>
            )}
            {index < etapes.length - 1 ? (
              <Button size="sm" onClick={() => setIndex(index + 1)} autoFocus>
                Suivant
              </Button>
            ) : (
              <Button size="sm" onClick={onFin} autoFocus>
                Terminer
              </Button>
            )}
          </div>
        </div>
      </div>
    </div>,
    document.body,
  )
}
