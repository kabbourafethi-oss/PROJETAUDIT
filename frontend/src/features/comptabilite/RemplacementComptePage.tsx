import { useMutation, useQueryClient } from '@tanstack/react-query'
import { ArrowRight, ArrowRightLeft, Loader2, Replace, ScanSearch } from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Input, Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { estErreurApi, http, messageErreur } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'
import { fr, useComptes, useJournaux } from './api'

type Apercu = {
  ancien: { numero: string; libelle: string }
  nouveau: { numero: string; libelle: string }
  modifiables: number
  validees: number
  bloquees: number
  solde_a_reclasser: string
  lignes: { id: number; date: string; journal: string; numero_piece: number; libelle: string | null; debit: string; credit: string; statut: string; modifiable: boolean }[]
}

/**
 * Remplacement d'un compte par un autre sur une période :
 *  - les lignes au brouillard (non lettrées, non rapprochées) sont modifiées directement ;
 *  - le solde des lignes validées est transféré par une écriture de reclassement (comme Kompta),
 *    passée au brouillard dans le journal et à la date choisis.
 */
export function RemplacementComptePage() {
  const exercice = useContextStore((s) => s.exercice)!
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const navigate = useNavigate()
  const comptes = useComptes()
  const journaux = useJournaux()
  const [p, setP] = useState({ ancien_compte_id: '', nouveau_compte_id: '', du: exercice.date_debut, au: exercice.date_fin, journal_id: '' })
  const [apercu, setApercu] = useState<Apercu | null>(null)
  const [erreurs, setErreurs] = useState<Record<string, string>>({})
  const [confirmer, setConfirmer] = useState(false)

  const params = () => ({ ...p, ancien_compte_id: Number(p.ancien_compte_id), nouveau_compte_id: Number(p.nouveau_compte_id), journal_id: p.journal_id ? Number(p.journal_id) : null })
  const surErreur = (e: unknown) => {
    const errs = estErreurApi(e) ? e.response?.data?.errors : undefined
    if (errs) setErreurs(Object.fromEntries(Object.entries(errs).map(([k, v]) => [k, v[0] ?? ''])))
    else toast.error(messageErreur(e))
  }

  const previsualiser = useMutation({
    mutationFn: async () => (await http.post<{ data: Apercu }>('/remplacement-compte/apercu', params())).data.data,
    onSuccess: (a) => {
      setErreurs({})
      setApercu(a)
    },
    onError: surErreur,
  })

  const executer = useMutation({
    mutationFn: async () => (await http.post<{ data: { lignes_modifiees: number } }>('/remplacement-compte', params())).data.data,
    onSuccess: async (r) => {
      toast.success(`${r.lignes_modifiees} ligne(s) basculée(s) sur le nouveau compte.`)
      setConfirmer(false)
      await qc.invalidateQueries({ queryKey: ['ressource', '/ecritures'] })
      previsualiser.mutate()
    },
    onError: (e) => {
      setConfirmer(false)
      surErreur(e)
    },
  })

  const journalOd = journaux.data?.find((j) => j.type === 'od')
  const [reclassement, setReclassement] = useState({ journal_id: '', date_piece: exercice.date_fin, reference: '' })
  const reclasser = useMutation({
    mutationFn: async () =>
      (
        await http.post<{ data: { ecriture_id: number; numero_piece: number } }>('/remplacement-compte/reclasser', {
          ...params(),
          journal_reclassement_id: Number(reclassement.journal_id || journalOd?.id),
          date_piece: reclassement.date_piece,
          reference: reclassement.reference || null,
        })
      ).data.data,
    onSuccess: async (r) => {
      toast.success(`Écriture de reclassement n° ${r.numero_piece} passée au brouillard : vérifiez-la puis validez-la.`)
      await qc.invalidateQueries({ queryKey: ['ressource', '/ecritures'] })
      navigate(`/comptabilite/saisie?ecriture=${r.ecriture_id}`)
    },
    onError: surErreur,
  })

  const maj = (cle: keyof typeof p, v: string) => {
    setP((x) => ({ ...x, [cle]: v }))
    setApercu(null)
  }

  const choixCompte = (cle: 'ancien_compte_id' | 'nouveau_compte_id', libelle: string) => (
    <div className="space-y-1">
      <Label htmlFor={cle}>{libelle}</Label>
      <Select id={cle} value={p[cle]} onChange={(e) => maj(cle, e.target.value)} aria-invalid={!!erreurs[cle]}>
        <option value="">Choisir…</option>
        {comptes.data?.map((c) => (
          <option key={c.id} value={c.id}>
            {c.numero} — {c.libelle}
          </option>
        ))}
      </Select>
      {erreurs[cle] && <p className="text-xs text-danger">{erreurs[cle]}</p>}
    </div>
  )

  return (
    <div className="mx-auto max-w-6xl space-y-4">
      <div>
        <h1 className="text-2xl font-semibold">Remplacement de compte</h1>
        <p className="text-sm text-ink-muted">
          Les lignes au brouillard (non lettrées, non rapprochées) sont remplacées directement. Les écritures validées restent intactes : leur solde est transféré par une écriture
          de reclassement. Tout est tracé dans le journal d'audit.
        </p>
      </div>

      <Card className="space-y-4 p-4">
        <div className="grid items-end gap-3 md:grid-cols-[1fr_auto_1fr]">
          {choixCompte('ancien_compte_id', 'Compte à remplacer')}
          <ArrowRight className="mb-3 hidden size-5 text-ink-muted md:block" />
          {choixCompte('nouveau_compte_id', 'Nouveau compte')}
        </div>
        <div className="flex flex-wrap items-end gap-3">
          <div className="space-y-1">
            <Label htmlFor="r-du">Du</Label>
            <Input id="r-du" type="date" value={p.du} onChange={(e) => maj('du', e.target.value)} className="w-40" />
          </div>
          <div className="space-y-1">
            <Label htmlFor="r-au">Au</Label>
            <Input id="r-au" type="date" value={p.au} onChange={(e) => maj('au', e.target.value)} className="w-40" />
          </div>
          <div className="w-60 space-y-1">
            <Label htmlFor="r-journal">Journal (facultatif)</Label>
            <Select id="r-journal" value={p.journal_id} onChange={(e) => maj('journal_id', e.target.value)}>
              <option value="">Tous les journaux</option>
              {journaux.data?.map((j) => (
                <option key={j.id} value={j.id}>
                  {j.code} — {j.libelle}
                </option>
              ))}
            </Select>
          </div>
          <div className="ml-auto flex gap-2">
            <Button variant="outline" onClick={() => previsualiser.mutate()} disabled={!p.ancien_compte_id || !p.nouveau_compte_id || previsualiser.isPending}>
              {previsualiser.isPending ? <Loader2 className="animate-spin" /> : <ScanSearch />}
              Prévisualiser
            </Button>
            {ecrireDossier && (
              <Button onClick={() => setConfirmer(true)} disabled={!apercu || apercu.modifiables === 0}>
                <Replace /> Remplacer {apercu ? `(${apercu.modifiables})` : ''}
              </Button>
            )}
          </div>
        </div>
      </Card>

      {apercu && ecrireDossier && Number(apercu.solde_a_reclasser) !== 0 && (
        <Card className="space-y-3 p-4">
          <div>
            <h2 className="font-semibold">Reclassement des écritures validées</h2>
            <p className="text-sm text-ink-muted">
              Solde validé du compte {apercu.ancien.numero} sur la période :{' '}
              <strong className="text-ink">
                <Montant valeur={apercu.solde_a_reclasser.replace('-', '')} /> {apercu.solde_a_reclasser.startsWith('-') ? 'créditeur' : 'débiteur'}
              </strong>
              . Une écriture le transfère vers {apercu.nouveau.numero} (une ligne par tiers).
            </p>
          </div>
          <div className="flex flex-wrap items-end gap-3">
            <div className="w-60 space-y-1">
              <Label htmlFor="rc-journal">Code journal</Label>
              <Select id="rc-journal" value={reclassement.journal_id || String(journalOd?.id ?? '')} onChange={(e) => setReclassement((x) => ({ ...x, journal_id: e.target.value }))} aria-invalid={!!erreurs.journal_id}>
                {journaux.data?.map((j) => (
                  <option key={j.id} value={j.id}>
                    {j.code} — {j.libelle}
                  </option>
                ))}
              </Select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="rc-date">Date pièce</Label>
              <Input id="rc-date" type="date" min={exercice.date_debut} max={exercice.date_fin} value={reclassement.date_piece} onChange={(e) => setReclassement((x) => ({ ...x, date_piece: e.target.value }))} className="w-40" aria-invalid={!!erreurs.date} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="rc-ref">N° doc (facultatif)</Label>
              <Input id="rc-ref" value={reclassement.reference} placeholder={`RECL-${apercu.ancien.numero}-${apercu.nouveau.numero}`} onChange={(e) => setReclassement((x) => ({ ...x, reference: e.target.value }))} className="w-56" />
            </div>
            <Button className="ml-auto" onClick={() => reclasser.mutate()} disabled={reclasser.isPending}>
              {reclasser.isPending ? <Loader2 className="animate-spin" /> : <ArrowRightLeft />}
              Passer l'écriture de reclassement
            </Button>
          </div>
          {['journal_id', 'date', 'reference', 'lignes'].map((k) => erreurs[k] && <p key={k} className="text-sm text-danger">{erreurs[k]}</p>)}
        </Card>
      )}

      {apercu && (
        <Card className="overflow-hidden">
          <div className="flex flex-wrap gap-3 border-b border-line p-3 text-sm">
            <Badge ton="succes">{apercu.modifiables} modifiable(s)</Badge>
            {apercu.validees > 0 && <Badge ton="alerte">{apercu.validees} dans des écritures validées (transférées par reclassement)</Badge>}
            {apercu.bloquees > 0 && <Badge>{apercu.bloquees} lettrée(s) ou rapprochée(s) (non modifiées)</Badge>}
          </div>
          <div className="max-h-[50vh] overflow-y-auto">
            <table className="w-full text-sm">
              <thead className="sticky top-0 bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
                <tr>
                  <th className="px-3 py-2">Date</th>
                  <th className="px-3 py-2">Pièce</th>
                  <th className="px-3 py-2">Libellé</th>
                  <th className="px-3 py-2 text-right">Débit</th>
                  <th className="px-3 py-2 text-right">Crédit</th>
                  <th className="px-3 py-2">Sort</th>
                </tr>
              </thead>
              <tbody>
                {apercu.lignes.map((l) => (
                  <tr key={l.id} className="border-t border-line">
                    <td className="px-3 py-1.5 tabular">{fr(l.date)}</td>
                    <td className="px-3 py-1.5 font-mono">{l.journal} {l.numero_piece}</td>
                    <td className="max-w-80 truncate px-3 py-1.5">{l.libelle}</td>
                    <td className="px-3 py-1.5 text-right"><Montant valeur={l.debit} masquerZero /></td>
                    <td className="px-3 py-1.5 text-right"><Montant valeur={l.credit} masquerZero /></td>
                    <td className="px-3 py-1.5">
                      {l.modifiable ? <Badge ton="succes">Sera remplacée</Badge> : l.statut === 'validee' ? <Badge ton="accent">Par reclassement</Badge> : <Badge>Inchangée</Badge>}
                    </td>
                  </tr>
                ))}
                {apercu.lignes.length === 0 && (
                  <tr>
                    <td colSpan={6} className="px-3 py-8 text-center text-ink-muted">
                      Aucune ligne sur ce compte pour la période.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </Card>
      )}

      <Confirm
        ouvert={confirmer}
        titre="Confirmer le remplacement"
        message={apercu ? `Remplacer le compte ${apercu.ancien.numero} par ${apercu.nouveau.numero} sur ${apercu.modifiables} ligne(s) ?` : ''}
        libelleAction="Remplacer"
        enCours={executer.isPending}
        onConfirmer={() => executer.mutate()}
        onFermer={() => setConfirmer(false)}
      />
    </div>
  )
}
