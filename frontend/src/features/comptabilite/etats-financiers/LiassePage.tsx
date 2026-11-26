import { FileDown, FileSpreadsheet, Loader2 } from 'lucide-react'
import { useState } from 'react'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { telechargerEtat } from '@/lib/export'
import { useContextStore } from '@/stores/contextStore'

/**
 * États financiers globaux (liasse PDF) et classeur pour le dépôt au RNE.
 */
export function LiassePage({ mode }: { mode: 'globaux' | 'rne' }) {
  const entreprise = useContextStore((s) => s.entreprise)!
  const exercice = useContextStore((s) => s.exercice)!
  const [flux, setFlux] = useState<'autorise' | 'reference'>('autorise')
  const [enCours, setEnCours] = useState(false)

  const telecharger = async () => {
    setEnCours(true)
    try {
      if (mode === 'globaux') await telechargerEtat('/etats-financiers/liasse', { flux }, 'pdf')
      else await telechargerEtat('/etats-financiers/rne', {}, 'xlsx')
    } finally {
      setEnCours(false)
    }
  }

  return (
    <div className="mx-auto max-w-3xl space-y-4">
      <div>
        <h1 className="text-2xl font-semibold">{mode === 'globaux' ? 'États financiers globaux' : 'États RNE'}</h1>
        <p className="text-sm text-ink-muted">
          {entreprise.raison_sociale} — exercice {exercice.code}
        </p>
      </div>

      <Card className="space-y-4 p-6">
        {mode === 'globaux' ? (
          <>
            <p className="text-sm">
              Liasse PDF au format du Système comptable des entreprises : page de garde, bilan (actifs, capitaux propres et passifs), état de résultat et
              état des flux de trésorerie, colonnes N et N−1.
            </p>
            <fieldset className="space-y-2 text-sm">
              <legend className="mb-1 font-medium">État des flux de trésorerie</legend>
              {(['autorise', 'reference'] as const).map((m) => (
                <label key={m} className="flex items-center gap-2">
                  <input type="radio" name="flux" checked={flux === m} onChange={() => setFlux(m)} className="accent-[var(--accent)]" />
                  {m === 'autorise' ? 'Modèle autorisé (méthode indirecte)' : 'Modèle de référence (méthode directe)'}
                </label>
              ))}
            </fieldset>
          </>
        ) : (
          <>
            <p className="text-sm">
              Classeur Excel des états financiers (une feuille par état, colonnes N et N−1), à reprendre pour le dépôt des états financiers au Registre national
              des entreprises.
            </p>
            <p className="rounded-lg bg-surface-muted px-3 py-2 text-xs text-ink-muted">
              Le gabarit officiel de dépôt du RNE reste à confirmer : ce classeur reprend les rubriques des modèles d'états du cabinet.
            </p>
          </>
        )}
        <Button onClick={() => void telecharger()} disabled={enCours}>
          {enCours ? <Loader2 className="animate-spin" /> : mode === 'globaux' ? <FileDown /> : <FileSpreadsheet />}
          {mode === 'globaux' ? 'Télécharger la liasse PDF' : 'Télécharger le classeur'}
        </Button>
      </Card>
    </div>
  )
}
