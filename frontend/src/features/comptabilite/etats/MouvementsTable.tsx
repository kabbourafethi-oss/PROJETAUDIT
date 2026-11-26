import { Link2 } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { Montant } from '@/components/money/Montant'
import { Badge } from '@/components/ui/select'
import { fr } from '../api'

export type Mouvement = {
  id: number
  ecriture_id: number
  date: string
  journal: string
  numero_piece: number
  reference: string | null
  libelle: string | null
  compte: string
  tiers: string | null
  debit: string
  credit: string
  solde: string
  lettre: boolean
  statut: string
}

export type BlocCompte = { id: number; numero: string; libelle: string; report: string; lignes: Mouvement[]; total_debit: string; total_credit: string; solde: string }

/** Mouvements d'un compte avec report, solde progressif et total ; clic → ouvre la pièce. */
export function MouvementsTable({ bloc, afficherTitre = true }: { bloc: BlocCompte; afficherTitre?: boolean }) {
  const navigate = useNavigate()

  return (
    <table className="w-full text-sm">
      <thead className="text-left text-xs uppercase tracking-wide text-ink-muted">
        {afficherTitre && (
          <tr className="bg-accent-soft/60 normal-case tracking-normal">
            <th colSpan={9} className="px-3 py-2 text-sm font-semibold text-ink">
              <span className="font-mono">{bloc.numero}</span> — {bloc.libelle}
            </th>
          </tr>
        )}
        <tr className="bg-surface-muted">
          <th className="px-3 py-1.5">Date</th>
          <th className="px-3 py-1.5">Jnl</th>
          <th className="px-3 py-1.5 text-right">Pièce</th>
          <th className="px-3 py-1.5">Libellé</th>
          <th className="px-3 py-1.5">Tiers</th>
          <th className="px-3 py-1.5 text-right">Débit</th>
          <th className="px-3 py-1.5 text-right">Crédit</th>
          <th className="px-3 py-1.5 text-right">Solde</th>
          <th className="w-8 px-1" />
        </tr>
      </thead>
      <tbody>
        <tr className="border-t border-line text-ink-muted">
          <td colSpan={7} className="px-3 py-1.5 italic">
            Report à nouveau
          </td>
          <td className="px-3 py-1.5 text-right">
            <Montant valeur={bloc.report} />
          </td>
          <td />
        </tr>
        {bloc.lignes.map((m) => (
          <tr
            key={m.id}
            className="cursor-pointer border-t border-line hover:bg-surface-muted/60"
            onClick={() => navigate(`/comptabilite/saisie?ecriture=${m.ecriture_id}`)}
            title="Ouvrir la pièce"
          >
            <td className="px-3 py-1.5 tabular">{fr(m.date)}</td>
            <td className="px-3 py-1.5 font-mono">{m.journal}</td>
            <td className="px-3 py-1.5 text-right tabular">{m.numero_piece}</td>
            <td className="max-w-80 truncate px-3 py-1.5">
              {m.libelle}
              {m.statut === 'brouillard' && (
                <Badge ton="alerte" className="ml-2">
                  brouillard
                </Badge>
              )}
            </td>
            <td className="px-3 py-1.5 text-ink-muted">{m.tiers}</td>
            <td className="px-3 py-1.5 text-right">
              <Montant valeur={m.debit} masquerZero />
            </td>
            <td className="px-3 py-1.5 text-right">
              <Montant valeur={m.credit} masquerZero />
            </td>
            <td className="px-3 py-1.5 text-right">
              <Montant valeur={m.solde} />
            </td>
            <td className="px-1 text-accent">{m.lettre && <Link2 className="size-3.5" aria-label="Lettrée" />}</td>
          </tr>
        ))}
        <tr className="border-t border-ink/30 font-semibold">
          <td colSpan={5} className="px-3 py-1.5">
            Total {bloc.numero}
          </td>
          <td className="px-3 py-1.5 text-right">
            <Montant valeur={bloc.total_debit} />
          </td>
          <td className="px-3 py-1.5 text-right">
            <Montant valeur={bloc.total_credit} />
          </td>
          <td className="px-3 py-1.5 text-right">
            <Montant valeur={bloc.solde} />
          </td>
          <td />
        </tr>
      </tbody>
    </table>
  )
}
