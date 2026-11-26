import * as Popover from '@radix-ui/react-popover'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, CheckCheck } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { http } from '@/lib/http'
import { cn } from '@/lib/utils'

type Notification = { id: string; lue: boolean; date: string; categorie: string; titre: string; message: string; lien?: string }
type Reponse = { non_lues: number; notifications: Notification[] }

const CLE = ['notifications'] as const

/** Cloche de la barre supérieure : notifications de l'utilisateur (envois de pièces, rejets…). */
export function MenuNotifications({ className }: { className?: string }) {
  const qc = useQueryClient()
  const navigate = useNavigate()
  const requete = useQuery({
    queryKey: CLE,
    queryFn: async () => (await http.get<{ data: Reponse }>('/notifications')).data.data,
    refetchInterval: 60_000,
  })
  const maj = (r: { data: { data: Reponse } }) => qc.setQueryData(CLE, r.data.data)
  const lire = useMutation({ mutationFn: (id: string) => http.post<{ data: Reponse }>(`/notifications/${id}/lire`), onSuccess: maj })
  const toutLire = useMutation({ mutationFn: () => http.post<{ data: Reponse }>('/notifications/tout-lire'), onSuccess: maj })
  const nonLues = requete.data?.non_lues ?? 0

  return (
    <Popover.Root>
      <Popover.Trigger asChild>
        <button type="button" className={cn('relative', className)} aria-label={`Notifications${nonLues ? ` (${nonLues} non lues)` : ''}`}>
          <Bell />
          {nonLues > 0 && (
            <span className="absolute -right-0.5 -top-0.5 flex min-w-4 items-center justify-center rounded-full bg-danger px-1 text-[10px] font-semibold leading-4 text-white">
              {nonLues > 99 ? '99+' : nonLues}
            </span>
          )}
        </button>
      </Popover.Trigger>
      <Popover.Portal>
        <Popover.Content align="end" sideOffset={8} className="z-50 w-96 max-w-[calc(100vw-2rem)] rounded-xl border border-line bg-surface text-ink shadow-lg">
          <div className="flex items-center border-b border-line px-3 py-2">
            <span className="text-sm font-semibold">Notifications</span>
            {nonLues > 0 && (
              <button onClick={() => toutLire.mutate()} className="ml-auto flex items-center gap-1 text-xs text-accent hover:underline">
                <CheckCheck className="size-3.5" /> Tout marquer comme lu
              </button>
            )}
          </div>
          <ul className="max-h-96 overflow-y-auto">
            {(requete.data?.notifications ?? []).map((n) => (
              <li key={n.id}>
                <button
                  onClick={() => {
                    if (!n.lue) lire.mutate(n.id)
                    if (n.lien) navigate(n.lien)
                  }}
                  className={cn('block w-full border-b border-line px-3 py-2 text-left text-sm last:border-0 hover:bg-surface-muted', !n.lue && 'bg-accent-soft/40')}
                >
                  <span className="flex items-center gap-2">
                    {!n.lue && <span className="size-2 shrink-0 rounded-full bg-accent" />}
                    <span className="font-medium">{n.titre}</span>
                  </span>
                  <span className="mt-0.5 block text-xs text-ink-muted">{n.message}</span>
                  <span className="mt-0.5 block text-[11px] text-ink-muted">{new Date(n.date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' })}</span>
                </button>
              </li>
            ))}
            {requete.data && requete.data.notifications.length === 0 && <li className="px-3 py-6 text-center text-sm text-ink-muted">Aucune notification.</li>}
          </ul>
        </Popover.Content>
      </Popover.Portal>
    </Popover.Root>
  )
}
