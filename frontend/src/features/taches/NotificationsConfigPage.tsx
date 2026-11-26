import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, Loader2, Mail, Save } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { http, messageErreur } from '@/lib/http'

type Evenement = { code: string; libelle: string; description: string; app: boolean; email: boolean; defaut: { app: boolean; email: boolean } }
type Reponse = { email: string; evenements: Evenement[] }

/** Configuration → Notifications : événements et canaux (application, e-mail) de l'utilisateur connecté. */
export function NotificationsConfigPage() {
  const qc = useQueryClient()
  const requete = useQuery({ queryKey: ['notifications', 'preferences'], queryFn: async () => (await http.get<{ data: Reponse }>('/notifications/preferences')).data.data })
  const [choix, setChoix] = useState<Record<string, { app: boolean; email: boolean }> | null>(null)
  const actuels = choix ?? Object.fromEntries((requete.data?.evenements ?? []).map((e) => [e.code, { app: e.app, email: e.email }]))
  const enregistrer = useMutation({
    mutationFn: async () => (await http.put<{ data: Reponse }>('/notifications/preferences', { preferences: actuels })).data.data,
    onSuccess: (r) => {
      qc.setQueryData(['notifications', 'preferences'], r)
      setChoix(null)
      toast.success('Préférences enregistrées.')
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const basculer = (code: string, canal: 'app' | 'email') => setChoix({ ...actuels, [code]: { ...actuels[code]!, [canal]: !actuels[code]![canal] } })

  return (
    <div className="mx-auto max-w-3xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div className="mr-auto">
          <h1 className="text-2xl font-semibold">Notifications</h1>
          <p className="text-sm text-ink-muted">
            Choisissez comment être prévenu de chaque événement : dans l’application (cloche) et / ou par e-mail{requete.data ? ` à ${requete.data.email}` : ''}.
          </p>
        </div>
        <Button onClick={() => enregistrer.mutate()} disabled={!choix || enregistrer.isPending}>
          <Save /> Enregistrer
        </Button>
      </div>
      <Card className="overflow-x-auto">
        {requete.isLoading ? (
          <Loader2 className="mx-auto my-10 animate-spin text-ink-muted" />
        ) : (
          <table className="w-full text-sm">
            <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
              <tr>
                <th className="px-4 py-2">Événement</th>
                <th className="w-28 px-4 py-2 text-center">
                  <Bell className="mx-auto size-4" aria-hidden /> Application
                </th>
                <th className="w-28 px-4 py-2 text-center">
                  <Mail className="mx-auto size-4" aria-hidden /> E-mail
                </th>
              </tr>
            </thead>
            <tbody>
              {(requete.data?.evenements ?? []).map((e) => (
                <tr key={e.code} className="border-t border-line">
                  <td className="px-4 py-3">
                    <span className="font-medium">{e.libelle}</span>
                    <span className="block text-xs text-ink-muted">{e.description}</span>
                  </td>
                  {(['app', 'email'] as const).map((canal) => (
                    <td key={canal} className="px-4 py-3 text-center">
                      <input
                        type="checkbox"
                        className="size-4"
                        aria-label={`${e.libelle} — ${canal === 'app' ? 'application' : 'e-mail'}`}
                        checked={actuels[e.code]?.[canal] ?? false}
                        onChange={() => basculer(e.code, canal)}
                      />
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </Card>
      <p className="text-xs text-ink-muted">Les e-mails sont envoyés par le serveur de messagerie configuré pour la plateforme (paramètre MAIL_* du serveur).</p>
    </div>
  )
}
