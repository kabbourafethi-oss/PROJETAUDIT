import { useMutation, useQueryClient } from '@tanstack/react-query'
import { CalendarCheck, CalendarDays, FileText, Info, Loader2, Lock, Pencil, Scale, Tag, Trash2 } from 'lucide-react'
import { useState, type ReactNode } from 'react'
import { toast } from 'sonner'
import { Confirm } from '@/components/ui/confirm'
import { useListe } from '@/lib/crud'
import { http, messageErreur } from '@/lib/http'
import { formatMontant } from '@/lib/money'
import { cn } from '@/lib/utils'
import { fr, type Ecriture, type LigneEcriture } from '../api'

type EcritureListe = Ecriture & { id: number; lignes?: LigneEcriture[] }

const PAR_PAGE = 10

/** Dernier jour du mois AAAA-MM. */
const finDeMois = (mois: string) => {
  const jours = new Date(Date.UTC(Number(mois.slice(0, 4)), Number(mois.slice(5, 7)), 0)).getUTCDate()
  return `${mois}-${String(jours).padStart(2, '0')}`
}

/**
 * « Dernières écritures » sous la grille de saisie, présentation Axeane Kompta : les pièces du journal
 * et du mois choisis dans l'en-tête, chacune en carte (bandeau date opération / date pièce / n° doc
 * comptable / libellé / solde, puis ses lignes).
 */
export function DernieresEcritures({
  journalId,
  mois,
  ecritureOuverte,
  peutEcrire,
  onOuvrir,
  onSupprimee,
}: {
  journalId: number | null
  /** Mois AAAA-MM de l'en-tête. */
  mois: string
  ecritureOuverte: number | null
  peutEcrire: boolean
  onOuvrir: (id: number) => void
  onSupprimee: (id: number) => void
}) {
  const qc = useQueryClient()
  const [nombre, setNombre] = useState(PAR_PAGE)
  const [aSupprimer, setASupprimer] = useState<EcritureListe | null>(null)
  const liste = useListe<EcritureListe>(
    '/ecritures',
    { journal_id: journalId ?? undefined, du: `${mois}-01`, au: finDeMois(mois), avec_lignes: 1, per_page: nombre, sort: 'numero_piece', dir: 'desc' },
    true,
    journalId !== null,
  )

  const supprimer = useMutation({
    mutationFn: (id: number) => http.delete(`/ecritures/${id}`),
    onSuccess: async (_r, id) => {
      toast.success('Pièce supprimée.')
      await qc.invalidateQueries({ queryKey: ['ressource', '/ecritures'] })
      onSupprimee(id)
    },
    onError: (e) => toast.error(messageErreur(e)),
    onSettled: () => setASupprimer(null),
  })

  const pieces = liste.data?.data ?? []
  const total = liste.data?.meta.total ?? 0

  if (liste.isPending && journalId !== null) {
    return (
      <div className="flex justify-center py-8 text-ink-muted">
        <Loader2 className="animate-spin" />
      </div>
    )
  }

  if (pieces.length === 0) {
    return (
      <p className="flex items-center justify-center gap-2 py-8 text-sm text-ink-muted">
        <Info className="size-4" /> Aucune écriture existante selon ce critère
      </p>
    )
  }

  return (
    <div className="space-y-2 p-2">
      {pieces.map((e) => (
        <CartePiece
          key={e.id}
          ecriture={e}
          ouverte={ecritureOuverte === e.id}
          peutEcrire={peutEcrire}
          onModifier={() => onOuvrir(e.id)}
          onSupprimer={() => setASupprimer(e)}
        />
      ))}
      {pieces.length < total && (
        <button
          type="button"
          onClick={() => setNombre((n) => n + PAR_PAGE)}
          className="mx-auto block rounded-md border border-line bg-surface px-4 py-1.5 text-[13px] font-semibold text-accent hover:bg-accent-soft"
        >
          {liste.isFetching ? <Loader2 className="size-4 animate-spin" /> : `Voir plus (${total - pieces.length})`}
        </button>
      )}

      <Confirm
        ouvert={aSupprimer !== null}
        titre="Supprimer la pièce"
        message={`Supprimer définitivement la pièce n° ${aSupprimer?.reference ?? aSupprimer?.numero_piece ?? ''} (brouillard) ?`}
        enCours={supprimer.isPending}
        onConfirmer={() => aSupprimer && supprimer.mutate(aSupprimer.id)}
        onFermer={() => setASupprimer(null)}
      />
    </div>
  )
}

function Info_({ icone, libelle, children, className }: { icone: ReactNode; libelle: string; children: ReactNode; className?: string }) {
  return (
    <div className={cn('min-w-0 px-3', className)}>
      <span className="flex items-center gap-1 text-[11px] font-semibold uppercase text-slate-400 [&_svg]:size-3 [&_svg]:text-accent">
        {icone}
        {libelle}
      </span>
      <span className="block truncate text-[13px] font-semibold text-slate-900 dark:text-ink">{children}</span>
    </div>
  )
}

function CartePiece({
  ecriture: e,
  ouverte,
  peutEcrire,
  onModifier,
  onSupprimer,
}: {
  ecriture: EcritureListe
  ouverte: boolean
  peutEcrire: boolean
  onModifier: () => void
  onSupprimer: () => void
}) {
  const lignes = e.lignes ?? []
  return (
    <div className={cn('overflow-hidden rounded-md border bg-surface shadow-sm', ouverte ? 'border-accent ring-1 ring-accent/30' : 'border-[#e5e7eb] dark:border-line')}>
      <div className="flex items-center border-b border-[#e5e7eb] bg-gradient-to-br from-[#f8fafc] to-[#eef2f7] py-1.5 dark:border-line dark:from-surface-muted dark:to-surface-muted">
        <div className="grid min-w-0 flex-1 grid-cols-2 gap-y-1 md:grid-cols-[1fr_1fr_1fr_2.4fr_1fr]">
          <Info_ icone={<CalendarDays />} libelle="Date opération">
            {e.date_operation ? fr(e.date_operation) : '—'}
          </Info_>
          <Info_ icone={<CalendarCheck />} libelle="Date pièce">
            {fr(e.date)}
          </Info_>
          <Info_ icone={<FileText />} libelle="N° doc comptable">
            <span className="font-bold text-accent">{e.reference ?? e.numero_piece}</span>
          </Info_>
          <Info_ icone={<Tag />} libelle="Libellé">
            {e.libelle}
          </Info_>
          <Info_ icone={<Scale />} libelle="Solde">
            <span className="font-bold text-[#388e3c]">{formatMontant(e.total ?? '0')} TND</span>
          </Info_>
        </div>
        <div className="flex shrink-0 items-center gap-1.5 px-3">
          {e.statut === 'validee' && (
            <span title="Pièce validée" className="text-emerald-600">
              <Lock className="size-3.5" />
            </span>
          )}
          <button
            type="button"
            title={e.statut === 'validee' ? 'Consulter' : 'Modifier'}
            aria-label={`Modifier la pièce ${e.reference ?? e.numero_piece}`}
            onClick={onModifier}
            className="flex size-[26px] items-center justify-center rounded-md border border-blue-500/40 bg-blue-50 text-blue-600 hover:bg-blue-100 dark:bg-blue-950/40"
          >
            <Pencil className="size-3.5" />
          </button>
          {peutEcrire && e.statut === 'brouillard' && (
            <button
              type="button"
              title="Supprimer"
              aria-label={`Supprimer la pièce ${e.reference ?? e.numero_piece}`}
              onClick={onSupprimer}
              className="flex size-[26px] items-center justify-center rounded-md border border-red-500/40 bg-red-50 text-red-600 hover:bg-red-100 dark:bg-red-950/40"
            >
              <Trash2 className="size-3.5" />
            </button>
          )}
        </div>
      </div>
      <div className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead>
            <tr className="bg-slate-100 text-xs font-bold uppercase text-slate-600 dark:bg-surface-muted dark:text-ink-muted">
              <th className="w-12 px-2 py-1 text-center">N</th>
              <th className="w-16 px-2 py-1 text-center">Mvt</th>
              <th className="px-2 py-1 text-center">Compte</th>
              <th className="px-2 py-1 text-center">Libellé</th>
              <th className="px-2 py-1 text-center">Trésorerie</th>
              <th className="px-2 py-1 text-center">Débit</th>
              <th className="px-2 py-1 text-center">Crédit</th>
            </tr>
          </thead>
          <tbody className="text-ink">
            {lignes.map((l, i) => (
              <tr key={l.id ?? i} className="border-b border-[#f0f0f0] last:border-0 dark:border-line">
                <td className="px-2 py-1 text-center">{i + 1}</td>
                <td className="px-2 py-1 text-center">{e.numero_piece}</td>
                <td className="px-2 py-1">
                  {l.compte ? `${l.compte.numero} ${l.compte.libelle}` : ''}
                  {l.tiers && <span className="text-ink-muted"> · {l.tiers.code} {l.tiers.nom}</span>}
                </td>
                <td className="px-2 py-1">{l.libelle}</td>
                <td className="px-2 py-1">{l.operation_tresorerie ? `${l.operation_tresorerie.code} ${l.operation_tresorerie.libelle}` : ''}</td>
                <td className="px-2 py-1 text-right font-semibold tabular">{Number(l.debit) ? formatMontant(l.debit) : ''}</td>
                <td className="px-2 py-1 text-right font-semibold tabular">{Number(l.credit) ? formatMontant(l.credit) : ''}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  )
}
