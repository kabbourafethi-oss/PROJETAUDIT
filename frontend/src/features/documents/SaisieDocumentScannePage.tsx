import { useQuery } from '@tanstack/react-query'
import { FileText, Loader2, PenLine } from 'lucide-react'
import { Link, useNavigate } from 'react-router-dom'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Badge } from '@/components/ui/select'
import { http } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'
import { STATUTS_OCR, TON_STATUT, type DocumentResume } from './api'

const A_TRAITER = ['envoye', 'en_traitement', 'a_comptabiliser']

/**
 * Comptabilité générale → Saisie document scanné : file des pièces de l'exercice qui attendent leur
 * écriture, de la plus ancienne à la plus récente ; chacune s'ouvre en saisie avec la pièce à côté.
 */
export function SaisieDocumentScannePage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const navigate = useNavigate()
  const file = useQuery({
    queryKey: ['documents', 'a-saisir', entreprise.id],
    queryFn: async () =>
      (await http.get<{ data: DocumentResume[] }>('/documents', { params: { periode: 'exercice', per_page: 200 } })).data.data
        .filter((d) => A_TRAITER.includes(d.statut))
        .sort((a, b) => (a.envoye_le ?? '').localeCompare(b.envoye_le ?? '')),
  })
  const suivant = file.data?.[0]

  return (
    <div className="mx-auto max-w-5xl space-y-4">
      <div className="flex flex-wrap items-center gap-3">
        <div className="mr-auto">
          <h1 className="text-2xl font-semibold">Saisie des documents scannés</h1>
          <p className="text-sm text-ink-muted">
            Pièces de {entreprise.raison_sociale} en attente d’écriture{file.data ? ` : ${file.data.length}` : ''}. Chaque pièce s’ouvre en saisie, l’écriture proposée par la lecture OCR à côté du document.
          </p>
        </div>
        <Button onClick={() => suivant && navigate(`/comptabilite/saisie?document=${suivant.id}`)} disabled={!suivant}>
          <PenLine /> Saisir la pièce suivante
        </Button>
      </div>

      <Card className="overflow-x-auto">
        {file.isLoading ? (
          <Loader2 className="mx-auto my-10 animate-spin text-ink-muted" />
        ) : (
          <table className="w-full text-sm">
            <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
              <tr>
                <th className="px-3 py-2">N° pièce</th>
                <th className="px-3 py-2">Fichier</th>
                <th className="px-3 py-2">Type</th>
                <th className="px-3 py-2">Reçue le</th>
                <th className="px-3 py-2">Statut</th>
                <th className="px-3 py-2">Lecture OCR</th>
                <th className="w-24 px-3 py-2" />
              </tr>
            </thead>
            <tbody>
              {(file.data ?? []).map((d) => (
                <tr key={d.id} className="border-t border-line">
                  <td className="px-3 py-2 font-mono text-xs">{d.numero}</td>
                  <td className="max-w-64 truncate px-3 py-2" title={d.nom_fichier}>
                    <FileText className="me-1 inline size-4 text-ink-muted" />
                    {d.nom_fichier}
                  </td>
                  <td className="px-3 py-2">{d.type?.libelle ?? '—'}</td>
                  <td className="px-3 py-2 text-ink-muted">{d.envoye_le ? new Date(d.envoye_le).toLocaleDateString('fr-FR') : '—'}</td>
                  <td className="px-3 py-2">
                    <Badge ton={TON_STATUT[d.statut] ?? 'neutre'}>{d.statut_libelle}</Badge>
                  </td>
                  <td className="px-3 py-2">
                    <Badge ton={STATUTS_OCR[d.statut_ocr]?.ton ?? 'neutre'}>{STATUTS_OCR[d.statut_ocr]?.libelle}</Badge>
                  </td>
                  <td className="px-3 py-2 text-right">
                    <Button size="sm" variant="subtle" onClick={() => navigate(`/comptabilite/saisie?document=${d.id}`)}>
                      Saisir
                    </Button>
                  </td>
                </tr>
              ))}
              {file.data?.length === 0 && (
                <tr>
                  <td colSpan={7} className="px-3 py-10 text-center text-ink-muted">
                    Aucune pièce en attente. <Link to="/comptabilite/envoi-documents" className="text-accent hover:underline">Envoyer des documents</Link>
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        )}
      </Card>
    </div>
  )
}
