import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Loader2, Pencil, Plus, Trash2, X } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { useListe, type Ligne } from '@/lib/crud'
import { useDroits } from '@/lib/droits'
import { estErreurApi, http, messageErreur } from '@/lib/http'
import { useComptes, useJournaux } from './api'
import { useModelesEcriture, type ModeleEcriture } from './saisie/modeles'

const FORMULES: Record<string, { libelle: string; taxe?: string }> = {
  ttc: { libelle: 'TTC saisi' },
  net: { libelle: 'Net à payer (TTC − RS)' },
  ht: { libelle: 'Hors taxes' },
  tva: { libelle: 'TVA', taxe: 'tva' },
  fodec: { libelle: 'FODEC', taxe: 'fodec' },
  timbre: { libelle: 'Timbre fiscal', taxe: 'timbre_fiscal' },
  rs: { libelle: 'Retenue à la source', taxe: 'retenue_source' },
}

type LigneForm = { compte_id: string; sens: 'debit' | 'credit'; formule: string; taux_taxe_code: string; libelle: string }

/** Modèles d'écriture du dossier : lignes calculées à partir du TTC (HT, TVA, FODEC, timbre, RS). */
export function ModelesEcriturePage() {
  const { ecrireDossier } = useDroits()
  const modeles = useModelesEcriture()
  const qc = useQueryClient()
  const [edition, setEdition] = useState<ModeleEcriture | 'nouveau' | null>(null)
  const [aSupprimer, setASupprimer] = useState<ModeleEcriture | null>(null)

  const supprimer = useMutation({
    mutationFn: (id: number) => http.delete(`/modeles-ecriture/${id}`),
    onSuccess: async () => {
      toast.success('Modèle supprimé.')
      setASupprimer(null)
      await qc.invalidateQueries({ queryKey: ['ressource', '/modeles-ecriture'] })
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  return (
    <div className="mx-auto max-w-6xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Modèles d'écriture</h1>
          <p className="text-sm text-ink-muted">Utilisés dans la saisie (bouton « Modèle ») : les montants sont calculés à partir du TTC avec les taux en vigueur.</p>
        </div>
        {ecrireDossier && (
          <Button className="ml-auto" onClick={() => setEdition('nouveau')}>
            <Plus /> Nouveau modèle
          </Button>
        )}
      </div>

      {modeles.isPending && <Loader2 className="mx-auto animate-spin text-ink-muted" />}
      <div className="grid gap-4 md:grid-cols-2">
        {modeles.data?.map((m) => (
          <Card key={m.id} className="p-4">
            <div className="mb-3 flex items-start gap-2">
              <div>
                <p className="font-semibold">
                  <span className="font-mono">{m.code}</span> — {m.libelle}
                </p>
                {m.journal_id && <p className="text-xs text-ink-muted">Journal {m.journal?.code}</p>}
              </div>
              {ecrireDossier && (
                <div className="ml-auto flex gap-1">
                  <button type="button" onClick={() => setEdition(m)} className="rounded-lg p-1.5 text-ink-muted hover:bg-surface-muted hover:text-accent" aria-label={`Modifier ${m.code}`}>
                    <Pencil className="size-4" />
                  </button>
                  <button type="button" onClick={() => setASupprimer(m)} className="rounded-lg p-1.5 text-ink-muted hover:bg-surface-muted hover:text-danger" aria-label={`Supprimer ${m.code}`}>
                    <Trash2 className="size-4" />
                  </button>
                </div>
              )}
            </div>
            <table className="w-full text-sm">
              <tbody>
                {m.lignes.map((l, i) => (
                  <tr key={i} className="border-t border-line">
                    <td className="py-1 pr-2 font-mono">{l.compte?.numero}</td>
                    <td className="py-1 pr-2 text-ink-muted">{l.compte?.libelle}</td>
                    <td className="py-1 pr-2">
                      <Badge ton={l.sens === 'debit' ? 'accent' : 'neutre'}>{l.sens === 'debit' ? 'Débit' : 'Crédit'}</Badge>
                    </td>
                    <td className="py-1 text-right">
                      {FORMULES[l.formule]?.libelle}
                      {l.taux_taxe_code && <span className="ml-1 text-xs text-ink-muted">({l.taux_taxe_code})</span>}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </Card>
        ))}
      </div>
      {modeles.data?.length === 0 && <Card className="p-10 text-center text-ink-muted">Aucun modèle d'écriture pour ce dossier.</Card>}

      {edition && <EditeurModele modele={edition === 'nouveau' ? null : edition} onFermer={() => setEdition(null)} />}
      <Confirm
        ouvert={aSupprimer !== null}
        titre="Supprimer le modèle"
        message={`Supprimer le modèle ${aSupprimer?.code ?? ''} ?`}
        enCours={supprimer.isPending}
        onConfirmer={() => aSupprimer && supprimer.mutate(aSupprimer.id)}
        onFermer={() => setASupprimer(null)}
      />
    </div>
  )
}

function EditeurModele({ modele, onFermer }: { modele: ModeleEcriture | null; onFermer: () => void }) {
  const qc = useQueryClient()
  const comptes = useComptes()
  const journaux = useJournaux()
  const taux = useListe<Ligne & { code: string; libelle: string; type: string }>('/taux-taxes', { per_page: 500, sort: 'code' })
  const [code, setCode] = useState(modele?.code ?? '')
  const [libelle, setLibelle] = useState(modele?.libelle ?? '')
  const [journalId, setJournalId] = useState(modele?.journal_id ? String(modele.journal_id) : '')
  const [lignes, setLignes] = useState<LigneForm[]>(
    modele?.lignes.map((l) => ({ compte_id: String(l.compte_id), sens: l.sens, formule: l.formule, taux_taxe_code: l.taux_taxe_code ?? '', libelle: l.libelle ?? '' })) ?? [
      { compte_id: '', sens: 'debit', formule: 'ht', taux_taxe_code: '', libelle: '' },
      { compte_id: '', sens: 'debit', formule: 'tva', taux_taxe_code: 'TVA19', libelle: '' },
      { compte_id: '', sens: 'credit', formule: 'ttc', taux_taxe_code: '', libelle: '' },
    ],
  )
  const [erreurs, setErreurs] = useState<Record<string, string>>({})

  // Un même code peut avoir plusieurs versions dans le temps : on ne garde que les codes distincts
  const codesTaux = (type: string) => [...new Set((taux.data?.data ?? []).filter((t) => t.type === type).map((t) => t.code))]

  const enregistrer = useMutation({
    mutationFn: () => {
      const donnees = {
        code,
        libelle,
        journal_id: journalId ? Number(journalId) : null,
        lignes: lignes.map((l) => ({ ...l, compte_id: Number(l.compte_id) || null, taux_taxe_code: FORMULES[l.formule]?.taxe ? l.taux_taxe_code || null : null, libelle: l.libelle || null })),
      }
      return modele ? http.put(`/modeles-ecriture/${modele.id}`, donnees) : http.post('/modeles-ecriture', donnees)
    },
    onSuccess: async () => {
      toast.success('Modèle enregistré.')
      await qc.invalidateQueries({ queryKey: ['ressource', '/modeles-ecriture'] })
      onFermer()
    },
    onError: (e) => {
      const errs = estErreurApi(e) ? e.response?.data?.errors : undefined
      if (errs) setErreurs(Object.fromEntries(Object.entries(errs).map(([k, v]) => [k, v[0] ?? ''])))
      else toast.error(messageErreur(e))
    },
  })

  const maj = (i: number, p: Partial<LigneForm>) => setLignes((ls) => ls.map((l, j) => (j === i ? { ...l, ...p } : l)))

  return (
    <Dialog open onOpenChange={(o) => !o && onFermer()}>
      <DialogContent
        titre={modele ? `Modifier le modèle ${modele.code}` : "Nouveau modèle d'écriture"}
        taille="xl"
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button onClick={() => enregistrer.mutate()} disabled={enregistrer.isPending}>
              {enregistrer.isPending && <Loader2 className="animate-spin" />}
              Enregistrer
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <div className="grid gap-3 sm:grid-cols-[140px_1fr_220px]">
            <div className="space-y-1">
              <Label htmlFor="m-code">Code</Label>
              <Input id="m-code" value={code} onChange={(e) => setCode(e.target.value.toUpperCase())} aria-invalid={!!erreurs.code} />
              {erreurs.code && <p className="text-xs text-danger">{erreurs.code}</p>}
            </div>
            <div className="space-y-1">
              <Label htmlFor="m-libelle">Libellé</Label>
              <Input id="m-libelle" value={libelle} onChange={(e) => setLibelle(e.target.value)} aria-invalid={!!erreurs.libelle} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="m-journal">Journal proposé</Label>
              <Select id="m-journal" value={journalId} onChange={(e) => setJournalId(e.target.value)}>
                <option value="">—</option>
                {journaux.data?.map((j) => (
                  <option key={j.id} value={j.id}>
                    {j.code} — {j.libelle}
                  </option>
                ))}
              </Select>
            </div>
          </div>

          <table className="w-full text-sm">
            <thead className="text-left text-xs uppercase text-ink-muted">
              <tr>
                <th className="pb-1">Compte</th>
                <th className="pb-1">Sens</th>
                <th className="pb-1">Montant</th>
                <th className="pb-1">Taux</th>
                <th className="pb-1">Libellé (facultatif)</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {lignes.map((l, i) => {
                const taxe = FORMULES[l.formule]?.taxe
                return (
                  <tr key={i}>
                    <td className="py-1 pr-2">
                      <Select value={l.compte_id} onChange={(e) => maj(i, { compte_id: e.target.value })} aria-label={`Compte ligne ${i + 1}`} aria-invalid={!!erreurs[`lignes.${i}.compte_id`]}>
                        <option value="">—</option>
                        {comptes.data?.map((c) => (
                          <option key={c.id} value={c.id}>
                            {c.numero} — {c.libelle}
                          </option>
                        ))}
                      </Select>
                    </td>
                    <td className="w-28 py-1 pr-2">
                      <Select value={l.sens} onChange={(e) => maj(i, { sens: e.target.value as LigneForm['sens'] })} aria-label={`Sens ligne ${i + 1}`}>
                        <option value="debit">Débit</option>
                        <option value="credit">Crédit</option>
                      </Select>
                    </td>
                    <td className="w-48 py-1 pr-2">
                      <Select value={l.formule} onChange={(e) => maj(i, { formule: e.target.value, taux_taxe_code: '' })} aria-label={`Montant ligne ${i + 1}`}>
                        {Object.entries(FORMULES).map(([v, f]) => (
                          <option key={v} value={v}>
                            {f.libelle}
                          </option>
                        ))}
                      </Select>
                    </td>
                    <td className="w-32 py-1 pr-2">
                      {taxe && (
                        <Select value={l.taux_taxe_code} onChange={(e) => maj(i, { taux_taxe_code: e.target.value })} aria-label={`Taux ligne ${i + 1}`}>
                          <option value="">—</option>
                          {codesTaux(taxe).map((c) => (
                            <option key={c} value={c}>
                              {c}
                            </option>
                          ))}
                        </Select>
                      )}
                    </td>
                    <td className="py-1 pr-2">
                      <Input value={l.libelle} onChange={(e) => maj(i, { libelle: e.target.value })} aria-label={`Libellé ligne ${i + 1}`} />
                    </td>
                    <td className="w-8 py-1">
                      {lignes.length > 2 && (
                        <button type="button" onClick={() => setLignes((ls) => ls.filter((_, j) => j !== i))} className="text-ink-muted hover:text-danger" aria-label={`Retirer la ligne ${i + 1}`}>
                          <X className="size-4" />
                        </button>
                      )}
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
          <Button variant="ghost" size="sm" onClick={() => setLignes((ls) => [...ls, { compte_id: '', sens: 'credit', formule: 'ttc', taux_taxe_code: '', libelle: '' }])}>
            <Plus /> Ajouter une ligne
          </Button>
          {Object.entries(erreurs)
            .filter(([k]) => k.startsWith('lignes'))
            .slice(0, 3)
            .map(([k, m]) => (
              <p key={k} className="text-xs text-danger">
                {m}
              </p>
            ))}
        </div>
      </DialogContent>
    </Dialog>
  )
}
