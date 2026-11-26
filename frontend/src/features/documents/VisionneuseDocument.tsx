import { ExternalLink, Loader2 } from 'lucide-react'
import { Montant } from '@/components/money/Montant'
import { Card } from '@/components/ui/card'
import { Badge } from '@/components/ui/select'
import { STATUTS_OCR, type DocumentResume } from './api'
import { useFichierDocument } from './useFichierDocument'

/** Panneau « pièce comptable » : aperçu du fichier et données lues par l'OCR. */
export function VisionneuseDocument({ document, className }: { document: DocumentResume; className?: string }) {
  const { url, chargement } = useFichierDocument(document.id)
  const ocr = document.donnees_ocr
  const statut = STATUTS_OCR[document.statut_ocr]

  return (
    <Card className={className}>
      <div className="flex items-center gap-2 border-b border-line px-3 py-2 text-sm">
        <span className="font-mono text-xs">{document.numero}</span>
        <span className="truncate text-ink-muted" title={document.nom_fichier}>
          {document.nom_fichier}
        </span>
        {statut && (
          <Badge ton={statut.ton} className="ml-auto">
            OCR : {statut.libelle}
          </Badge>
        )}
        {url && (
          <a href={url} target="_blank" rel="noreferrer" title="Ouvrir dans un onglet" className="text-ink-muted hover:text-ink">
            <ExternalLink className="size-4" />
          </a>
        )}
      </div>
      {ocr && (
        <dl className="grid grid-cols-3 gap-x-3 gap-y-1 border-b border-line px-3 py-2 text-xs">
          <div>
            <dt className="text-ink-muted">Date</dt>
            <dd>{ocr.date ? ocr.date.split('-').reverse().join('/') : '—'}</dd>
          </div>
          <div>
            <dt className="text-ink-muted">N° pièce</dt>
            <dd className="truncate">{ocr.numero ?? '—'}</dd>
          </div>
          <div>
            <dt className="text-ink-muted">Matricule</dt>
            <dd className="truncate">{ocr.matricules[0] ?? '—'}</dd>
          </div>
          <div>
            <dt className="text-ink-muted">HT</dt>
            <dd>{ocr.ht ? <Montant valeur={ocr.ht} /> : '—'}</dd>
          </div>
          <div>
            <dt className="text-ink-muted">TVA</dt>
            <dd>{ocr.tva ? <Montant valeur={ocr.tva} /> : '—'}</dd>
          </div>
          <div>
            <dt className="text-ink-muted">TTC</dt>
            <dd className="font-semibold">{ocr.ttc ? <Montant valeur={ocr.ttc} /> : '—'}</dd>
          </div>
        </dl>
      )}
      {document.message_ocr && <p className="border-b border-line bg-amber-500/10 px-3 py-2 text-xs text-amber-700 dark:text-amber-400">{document.message_ocr}</p>}
      <div className="h-[70vh] bg-surface-muted">
        {chargement || !url ? (
          <Loader2 className="mx-auto mt-24 animate-spin text-ink-muted" />
        ) : document.mime === 'application/pdf' ? (
          <iframe title={`Document ${document.numero}`} src={url} className="size-full" />
        ) : document.mime.startsWith('image/') ? (
          <img src={url} alt={`Document ${document.numero}`} className="size-full object-contain" />
        ) : (
          <p className="p-6 text-center text-sm text-ink-muted">Aperçu indisponible pour ce format.</p>
        )}
      </div>
    </Card>
  )
}
