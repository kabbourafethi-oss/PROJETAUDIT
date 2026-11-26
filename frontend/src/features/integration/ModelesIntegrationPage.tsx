import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Loader2, Plus, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { useComptes, useJournaux } from '@/features/comptabilite/api'
import { useDroits } from '@/lib/droits'
import { http, messageErreur } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'
import { FAMILLES, useReferencesIntegration, type LigneModele, type Modele } from './api'

/**
 * Génération écriture → Modèles d'écritures (Kompta) : pour chaque type de pièce externe, le journal,
 * le libellé et les lignes « type de montant → compte, sens » de l'écriture générée.
 */
export function ModelesIntegrationPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const [recherche, setRecherche] = useState('')
  const [edition, setEdition] = useState<Modele | 'nouveau' | null>(null)
  const [suppression, setSuppression] = useState<Modele | null>(null)

  const cle = ['integration', 'modeles', entreprise.id]
  const modeles = useQuery({ queryKey: cle, queryFn: async () => (await http.get<{ data: Modele[] }>('/integration/modeles')).data.data })
  const supprimer = useMutation({
    mutationFn: (id: number) => http.delete(`/integration/modeles/${id}`),
    onSuccess: async () => {
      setSuppression(null)
      toast.success('Modèle supprimé.')
      await qc.invalidateQueries({ queryKey: cle })
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const q = recherche.trim().toLowerCase()
  const liste = (modeles.data ?? []).filter((m) => !q || m.code.toLowerCase().includes(q) || m.libelle.toLowerCase().includes(q))

  return (
    <div className="mx-auto max-w-6xl space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <div className="mr-auto">
          <h1 className="text-2xl font-semibold">Modèles d’écritures d’intégration</h1>
          <p className="text-sm text-ink-muted">
            Un modèle décrit l’écriture générée pour un type de pièce externe (achat, vente, encaissement, décaissement, retenue à la source) : journal, comptes, sens et libellé.
          </p>
        </div>
        <Input placeholder="Rechercher un modèle…" value={recherche} onChange={(e) => setRecherche(e.target.value)} className="w-64" />
        {ecrireDossier && (
          <Button onClick={() => setEdition('nouveau')}>
            <Plus /> Ajouter un modèle
          </Button>
        )}
      </div>

      <Card className="overflow-x-auto">
        {modeles.isLoading ? (
          <Loader2 className="mx-auto my-10 animate-spin text-ink-muted" />
        ) : (
          <table className="w-full text-sm">
            <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
              <tr>
                <th className="px-3 py-2">Code</th>
                <th className="px-3 py-2">Libellé</th>
                <th className="px-3 py-2">Journal</th>
                <th className="px-3 py-2">Type de modèle</th>
                <th className="px-3 py-2">État</th>
                <th className="w-20 px-3 py-2" />
              </tr>
            </thead>
            <tbody>
              {liste.map((m) => (
                <tr key={m.id} className="cursor-pointer border-t border-line hover:bg-surface-muted/50" onClick={() => setEdition(m)}>
                  <td className="px-3 py-2 font-mono text-xs">{m.code}</td>
                  <td className="px-3 py-2">{m.libelle}</td>
                  <td className="px-3 py-2 font-mono text-xs">{m.journal.code}</td>
                  <td className="px-3 py-2 text-ink-muted">
                    {FAMILLES[m.type.famille] ?? m.type.famille} · {m.type.libelle}
                  </td>
                  <td className="space-x-1 px-3 py-2">
                    {m.actif ? <Badge ton="succes">Actif</Badge> : <Badge>Inactif</Badge>}
                    {m.par_defaut && <Badge ton="accent">Par défaut</Badge>}
                  </td>
                  <td className="px-3 py-2 text-right">
                    {ecrireDossier && (
                      <button
                        title="Supprimer"
                        onClick={(e) => {
                          e.stopPropagation()
                          setSuppression(m)
                        }}
                        className="rounded p-1 text-ink-muted hover:text-danger"
                      >
                        <Trash2 className="size-4" />
                      </button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </Card>

      {edition && <EditeurModele modele={edition === 'nouveau' ? null : edition} lectureSeule={!ecrireDossier} onFermer={() => setEdition(null)} onEnregistre={() => qc.invalidateQueries({ queryKey: cle })} />}
      <Confirm
        ouvert={suppression !== null}
        titre="Supprimer le modèle"
        message={`Le modèle ${suppression?.code ?? ''} sera supprimé. Les écritures déjà générées ne sont pas modifiées.`}
        enCours={supprimer.isPending}
        onConfirmer={() => suppression && supprimer.mutate(suppression.id)}
        onFermer={() => setSuppression(null)}
      />
    </div>
  )
}

function EditeurModele({ modele, lectureSeule, onFermer, onEnregistre }: { modele: Modele | null; lectureSeule: boolean; onFermer: () => void; onEnregistre: () => void }) {
  const references = useReferencesIntegration()
  const comptes = useComptes()
  const journaux = useJournaux()
  const [f, setF] = useState({
    type_modele_id: modele ? String(modele.type_modele_id) : '',
    code: modele?.code ?? '',
    libelle: modele?.libelle ?? '',
    libelle_ecriture: modele?.libelle_ecriture ?? '{numero} {tiers}',
    journal_id: modele ? String(modele.journal_id) : '',
    par_defaut: modele?.par_defaut ?? false,
    actif: modele?.actif ?? true,
  })
  const [lignes, setLignes] = useState<LigneModele[]>(
    modele?.lignes.map((l) => ({ type_montant: l.type_montant, compte_id: l.compte_id, operation_tresorerie_id: l.operation_tresorerie_id, sens: l.sens })) ?? [
      { type_montant: 'ttc', compte_id: null, operation_tresorerie_id: null, sens: 'credit' },
    ],
  )
  const maj = (i: number, patch: Partial<LigneModele>) => setLignes((l) => l.map((x, j) => (j === i ? { ...x, ...patch } : x)))

  const enregistrer = useMutation({
    mutationFn: () => {
      const corps = { ...f, type_modele_id: Number(f.type_modele_id), journal_id: Number(f.journal_id), lignes }
      return modele ? http.put(`/integration/modeles/${modele.id}`, corps) : http.post('/integration/modeles', corps)
    },
    onSuccess: () => {
      toast.success('Modèle enregistré.')
      onEnregistre()
      onFermer()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const typesMontant = references.data?.types_montant ?? {}

  return (
    <Dialog open onOpenChange={(v) => !v && onFermer()}>
      <DialogContent
        titre={modele ? `Modèle ${modele.code}` : 'Ajouter un modèle'}
        description="Sans compte, la ligne « Montant TTC » va au compte du tiers de la pièce (créé au besoin). Les autres lignes doivent avoir un compte pour être générées."
        taille="xl"
        pied={
          !lectureSeule && (
            <>
              <Button variant="outline" onClick={onFermer}>
                Annuler
              </Button>
              <Button onClick={() => enregistrer.mutate()} disabled={enregistrer.isPending || !f.type_modele_id || !f.journal_id}>
                Enregistrer
              </Button>
            </>
          )
        }
      >
        <div className="space-y-4">
          <div className="grid gap-3 sm:grid-cols-3">
            <div className="space-y-1">
              <Label htmlFor="mi-type">Type de modèle *</Label>
              <Select
                id="mi-type"
                value={f.type_modele_id}
                disabled={lectureSeule}
                onChange={(e) => {
                  const t = references.data?.types_modele.find((x) => String(x.id) === e.target.value)
                  setF({ ...f, type_modele_id: e.target.value, code: f.code || (t?.code ?? ''), libelle: f.libelle || (t?.libelle ?? '') })
                }}
              >
                <option value="">Choisir le type</option>
                {Object.entries(FAMILLES).map(([famille, libelle]) => (
                  <optgroup key={famille} label={libelle}>
                    {(references.data?.types_modele ?? [])
                      .filter((t) => t.famille === famille)
                      .map((t) => (
                        <option key={t.id} value={t.id}>
                          {t.libelle}
                        </option>
                      ))}
                  </optgroup>
                ))}
              </Select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="mi-code">Code *</Label>
              <Input id="mi-code" value={f.code} disabled={lectureSeule} onChange={(e) => setF({ ...f, code: e.target.value.toUpperCase() })} className="font-mono" />
            </div>
            <div className="space-y-1">
              <Label htmlFor="mi-libelle">Libellé du modèle *</Label>
              <Input id="mi-libelle" value={f.libelle} disabled={lectureSeule} onChange={(e) => setF({ ...f, libelle: e.target.value })} />
            </div>
            <div className="space-y-1 sm:col-span-2">
              <Label htmlFor="mi-lib-ecr">Libellé de l’écriture *</Label>
              <div className="flex gap-1">
                <Input id="mi-lib-ecr" value={f.libelle_ecriture} disabled={lectureSeule} onChange={(e) => setF({ ...f, libelle_ecriture: e.target.value })} />
                {!lectureSeule &&
                  [
                    ['{numero}', 'N° pièce'],
                    ['{tiers}', 'Tiers'],
                    ['{date}', 'Date'],
                  ].map(([v, l]) => (
                    <Button key={v} type="button" size="sm" variant="subtle" className="h-9" onClick={() => setF({ ...f, libelle_ecriture: `${f.libelle_ecriture} ${v}`.trim() })}>
                      {l}
                    </Button>
                  ))}
              </div>
            </div>
            <div className="space-y-1">
              <Label htmlFor="mi-journal">Journal *</Label>
              <Select id="mi-journal" value={f.journal_id} disabled={lectureSeule} onChange={(e) => setF({ ...f, journal_id: e.target.value })}>
                <option value="">Choisir le journal</option>
                {(journaux.data ?? []).map((j) => (
                  <option key={j.id} value={j.id}>
                    {j.code} — {j.libelle}
                  </option>
                ))}
              </Select>
            </div>
            <label className="flex items-center gap-2 text-sm">
              <input type="checkbox" checked={f.par_defaut} disabled={lectureSeule} onChange={(e) => setF({ ...f, par_defaut: e.target.checked })} />
              Modèle par défaut de sa nature de pièce
            </label>
            <label className="flex items-center gap-2 text-sm">
              <input type="checkbox" checked={f.actif} disabled={lectureSeule} onChange={(e) => setF({ ...f, actif: e.target.checked })} />
              Actif
            </label>
          </div>

          <div className="overflow-x-auto rounded-lg border border-line">
            <table className="w-full text-sm">
              <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
                <tr>
                  <th className="px-2 py-2">Type de montant</th>
                  <th className="px-2 py-2">Compte</th>
                  <th className="px-2 py-2">Sens</th>
                  <th className="w-10 px-2 py-2" />
                </tr>
              </thead>
              <tbody>
                {lignes.map((l, i) => (
                  <tr key={i} className="border-t border-line">
                    <td className="px-2 py-1">
                      <Select aria-label="Type de montant" value={l.type_montant} disabled={lectureSeule} onChange={(e) => maj(i, { type_montant: e.target.value })} className="h-8">
                        {Object.entries(typesMontant).map(([k, v]) => (
                          <option key={k} value={k}>
                            {v}
                          </option>
                        ))}
                      </Select>
                    </td>
                    <td className="px-2 py-1">
                      <Select
                        aria-label="Compte"
                        value={l.compte_id ?? ''}
                        disabled={lectureSeule}
                        onChange={(e) => maj(i, { compte_id: e.target.value ? Number(e.target.value) : null })}
                        className="h-8"
                      >
                        <option value="">{l.type_montant === 'ttc' ? '— Compte du tiers —' : '— À paramétrer —'}</option>
                        {(comptes.data ?? []).map((c) => (
                          <option key={c.id} value={c.id}>
                            {c.numero} {c.libelle}
                          </option>
                        ))}
                      </Select>
                    </td>
                    <td className="px-2 py-1">
                      <Select aria-label="Sens" value={l.sens} disabled={lectureSeule} onChange={(e) => maj(i, { sens: e.target.value })} className="h-8">
                        {Object.entries(references.data?.sens ?? {}).map(([k, v]) => (
                          <option key={k} value={k}>
                            {v}
                          </option>
                        ))}
                      </Select>
                    </td>
                    <td className="px-2 py-1 text-right">
                      {!lectureSeule && (
                        <button title="Retirer la ligne" onClick={() => setLignes((x) => x.filter((_, j) => j !== i))} className="rounded p-1 text-ink-muted hover:text-danger">
                          <Trash2 className="size-4" />
                        </button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {!lectureSeule && (
            <Button
              variant="outline"
              size="sm"
              onClick={() => setLignes((l) => [...l, { type_montant: 'ht_19', compte_id: null, operation_tresorerie_id: null, sens: 'debit' }])}
            >
              <Plus /> Ajouter une ligne
            </Button>
          )}
        </div>
      </DialogContent>
    </Dialog>
  )
}
