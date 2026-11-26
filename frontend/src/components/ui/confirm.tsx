import { Loader2 } from 'lucide-react'
import { Button } from './button'
import { Dialog, DialogContent } from './dialog'

type ConfirmProps = {
  ouvert: boolean
  titre: string
  message: string
  libelleAction?: string
  enCours?: boolean
  onConfirmer: () => void
  onFermer: () => void
}

/** Confirmation dans une modale React (jamais window.confirm, qui bloque le navigateur). */
export function Confirm({ ouvert, titre, message, libelleAction = 'Supprimer', enCours, onConfirmer, onFermer }: ConfirmProps) {
  return (
    <Dialog open={ouvert} onOpenChange={(o) => !o && onFermer()}>
      <DialogContent
        titre={titre}
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button className="bg-danger hover:bg-danger/90" onClick={onConfirmer} disabled={enCours}>
              {enCours && <Loader2 className="animate-spin" />}
              {libelleAction}
            </Button>
          </>
        }
      >
        <p className="text-sm text-ink-muted">{message}</p>
      </DialogContent>
    </Dialog>
  )
}
