import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Calculator, CheckCheck, FileDown, Loader2, Lock, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Confirm } from '@/components/ui/confirm'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { telechargerEtat } from '@/lib/export'
import { http, messageErreur } from '@/lib/http'
import { depuisMillimes, sommeMillimes } from '@/lib/money'
import { useContextStore } from '@/stores/contextStore'

type Resume = { id: number; statut: 'brouillard' | 'valide'; brut: string; cot_sal: string; cot_pat: string; imposable: string; net: string; irpp: string; css: string }
type LigneListe = { salarie: { id: number; matricule: string; nom: string; prenom: string; fonction: string | null; salaire_base: string }; bulletin: Resume | null }
type Element = { code: string; libelle: string; defaut: string }
type LigneBulletin = { id: number; code: string; libelle: string; sens: string; nombre: string | null; base: string | null; taux: string | null; montant: string }
type Detail = Resume & { annee: number; mois: number; salarie: Record<string, unknown>; elements: Record<string, string>; lignes: LigneBulletin[] }

const MOIS = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre']
const nombre = (v: string | null) => (v === null ? '' : Number(v).toLocaleString('fr-FR', { maximumFractionDigits: 4 }))

/**
 * Paie → Fiche de paie : calcul des bulletins d'un mois, saisie des éléments variables,
 * validation (définitive) et fiche de paie PDF.
 */
export function FichePaiePage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const exercice = useContextStore((s) => s.exercice)
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const [annee, setAnnee] = useState(() => Number((exercice?.date_debut ?? new Date().toISOString()).slice(0, 4)))
  const [mois, setMois] = useState(() => new Date().getMonth() + 1)
  const [ouvert, setOuvert] = useState<number | null>(null)
  const [confirmer, setConfirmer] = useState(false)

  const cle = ['paie', 'bulletins', entreprise.id, annee, mois]
  const liste = useQuery({
    queryKey: cle,
    queryFn: async () => (await http.get<{ data: LigneListe[]; elements: Element[] }>('/paie/bulletins', { params: { annee, mois } })).data,
  })
  const rafraichir = () => qc.invalidateQueries({ queryKey: ['paie', 'bulletins'] })

  const calculer = useMutation({
    mutationFn: async () => (await http.post<{ data: { calcules: number; erreurs: { salarie_id: number; message: string }[] } }>('/paie/bulletins/calculer', { annee, mois })).data.data,
    onSuccess: async (r) => {
      if (r.erreurs.length) toast.error(`${r.erreurs.length} bulletin(s) en erreur : ${r.erreurs[0]!.message}`)
      if (r.calcules) toast.success(`${r.calcules} bulletin(s) calculé(s) au brouillard.`)
      await rafraichir()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const brouillards = liste.data?.data.filter((l) => l.bulletin?.statut === 'brouillard').map((l) => l.bulletin!.id) ?? []
  const valider = useMutation({
    mutationFn: async () => (await http.post<{ data: { valides: number } }>('/paie/bulletins/valider', { ids: brouillards })).data.data,
    onSuccess: async (r) => {
      toast.success(`${r.valides} bulletin(s) validé(s).`)
      setConfirmer(false)
      await rafraichir()
    },
    onError: (e) => {
      setConfirmer(false)
      toast.error(messageErreur(e))
    },
  })

  const lignes = liste.data?.data ?? []
  const total = (k: keyof Resume) => depuisMillimes(sommeMillimes(lignes.map((l) => (l.bulletin ? String(l.bulletin[k]) : '0'))))

  return (
    <div className="mx-auto max-w-7xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Fiche de paie</h1>
          <p className="text-sm text-ink-muted">{entreprise.raison_sociale} — calcul et validation des bulletins du mois</p>
        </div>
      </div>

      <Card className="flex flex-wrap items-end gap-3 p-4">
        <div className="space-y-1">
          <Label htmlFor="p-mois">Mois</Label>
          <Select id="p-mois" value={mois} onChange={(e) => setMois(Number(e.target.value))} className="w-40">
            {MOIS.map((m, i) => (
              <option key={m} value={i + 1}>
                {m}
              </option>
            ))}
          </Select>
        </div>
        <div className="space-y-1">
          <Label htmlFor="p-annee">Année</Label>
          <Input id="p-annee" type="number" value={annee} onChange={(e) => setAnnee(Number(e.target.value))} className="w-28" />
        </div>
        {ecrireDossier && (
          <div className="ml-auto flex gap-2">
            <Button variant="outline" onClick={() => calculer.mutate()} disabled={calculer.isPending || lignes.length === 0}>
              {calculer.isPending ? <Loader2 className="animate-spin" /> : <Calculator />} Calculer les bulletins
            </Button>
            <Button onClick={() => setConfirmer(true)} disabled={brouillards.length === 0}>
              <CheckCheck /> Valider ({brouillards.length})
            </Button>
          </div>
        )}
      </Card>

      <Card className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
            <tr>
              <th className="px-3 py-2">Salarié</th>
              <th className="px-3 py-2">Statut</th>
              <th className="px-3 py-2 text-right">Brut</th>
              <th className="px-3 py-2 text-right">CNSS</th>
              <th className="px-3 py-2 text-right">Imposable</th>
              <th className="px-3 py-2 text-right">IRPP</th>
              <th className="px-3 py-2 text-right">Net à payer</th>
              <th className="px-3 py-2 text-right">Charges pat.</th>
            </tr>
          </thead>
          <tbody>
            {liste.isPending && (
              <tr>
                <td colSpan={8} className="py-8">
                  <Loader2 className="mx-auto animate-spin text-ink-muted" />
                </td>
              </tr>
            )}
            {lignes.map(({ salarie: s, bulletin: b }) => (
              <tr key={s.id} className={b ? 'cursor-pointer border-t border-line hover:bg-surface-muted/60' : 'border-t border-line'} onClick={() => b && setOuvert(b.id)}>
                <td className="px-3 py-2">
                  <span className="font-mono text-xs text-ink-muted">{s.matricule}</span> <span className="font-medium">{s.nom} {s.prenom}</span>
                  {s.fonction && <span className="block text-xs text-ink-muted">{s.fonction}</span>}
                </td>
                <td className="px-3 py-2">
                  {!b ? (
                    <span className="text-ink-muted">Non calculé</span>
                  ) : b.statut === 'valide' ? (
                    <Badge ton="succes">
                      <Lock className="mr-1 size-3" /> Validé
                    </Badge>
                  ) : (
                    <Badge ton="alerte">Brouillard</Badge>
                  )}
                </td>
                {(['brut', 'cot_sal', 'imposable', 'irpp', 'net', 'cot_pat'] as const).map((k) => (
                  <td key={k} className={`px-3 py-2 text-right ${k === 'net' ? 'font-semibold' : ''}`}>
                    {b ? <Montant valeur={b[k]} /> : ''}
                  </td>
                ))}
              </tr>
            ))}
            {!liste.isPending && lignes.length === 0 && (
              <tr>
                <td colSpan={8} className="px-3 py-10 text-center text-ink-muted">
                  Aucun salarié présent en {MOIS[mois - 1]?.toLowerCase()} {annee}.
                </td>
              </tr>
            )}
          </tbody>
          {lignes.some((l) => l.bulletin) && (
            <tfoot>
              <tr className="border-t-2 border-ink/40 bg-surface-muted font-semibold">
                <td className="px-3 py-2" colSpan={2}>
                  Total du mois
                </td>
                {(['brut', 'cot_sal', 'imposable', 'irpp', 'net', 'cot_pat'] as const).map((k) => (
                  <td key={k} className="px-3 py-2 text-right">
                    <Montant valeur={total(k)} />
                  </td>
                ))}
              </tr>
            </tfoot>
          )}
        </table>
      </Card>

      {ouvert && <DialogueBulletin id={ouvert} elementsDisponibles={liste.data?.elements ?? []} peutEcrire={ecrireDossier} onFermer={() => setOuvert(null)} onChange={rafraichir} />}
      <Confirm
        ouvert={confirmer}
        titre="Valider les bulletins"
        message={`Valider ${brouillards.length} bulletin(s) de ${MOIS[mois - 1]?.toLowerCase()} ${annee} ? Un bulletin validé ne peut plus être recalculé ; il alimente les cumuls annuels (IRPP ajusté).`}
        libelleAction="Valider"
        enCours={valider.isPending}
        onConfirmer={() => valider.mutate()}
        onFermer={() => setConfirmer(false)}
      />
    </div>
  )
}

function DialogueBulletin({ id, elementsDisponibles, peutEcrire, onFermer, onChange }: { id: number; elementsDisponibles: Element[]; peutEcrire: boolean; onFermer: () => void; onChange: () => void }) {
  const qc = useQueryClient()
  const detail = useQuery({ queryKey: ['paie', 'bulletin', id], queryFn: async () => (await http.get<{ data: Detail }>(`/paie/bulletins/${id}`)).data.data })
  const [supprimer, setSupprimer] = useState(false)
  const b = detail.data

  const supprimerM = useMutation({
    mutationFn: () => http.delete(`/paie/bulletins/${id}`),
    onSuccess: () => {
      toast.success('Bulletin supprimé.')
      onChange()
      onFermer()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  return (
    <Dialog open onOpenChange={(v) => !v && onFermer()}>
      <DialogContent
        taille="xl"
        titre={b ? `Bulletin ${MOIS[b.mois - 1]} ${b.annee} — ${String(b.salarie.nom)} ${String(b.salarie.prenom)}` : 'Bulletin'}
        pied={
          b && (
            <>
              {peutEcrire && b.statut === 'brouillard' && (
                <Button variant="outline" onClick={() => setSupprimer(true)}>
                  <Trash2 /> Supprimer
                </Button>
              )}
              <Button variant="outline" className="ml-auto" onClick={() => void telechargerEtat(`/paie/bulletins/${id}/pdf`, {}, 'pdf')}>
                <FileDown /> Fiche de paie PDF
              </Button>
              <Button onClick={onFermer}>Fermer</Button>
            </>
          )
        }
      >
        {!b ? (
          <Loader2 className="mx-auto my-8 animate-spin text-ink-muted" />
        ) : (
          <div className="grid gap-4 lg:grid-cols-[1fr_260px]">
            <div className="space-y-3">
              <table className="w-full text-sm">
                <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
                  <tr>
                    <th className="px-2 py-1.5">Rubrique</th>
                    <th className="px-2 py-1.5 text-right">Nombre</th>
                    <th className="px-2 py-1.5 text-right">Base</th>
                    <th className="px-2 py-1.5 text-right">Taux %</th>
                    <th className="px-2 py-1.5 text-right">Gains</th>
                    <th className="px-2 py-1.5 text-right">Retenues</th>
                  </tr>
                </thead>
                <tbody>
                  {b.lignes
                    .filter((l) => l.sens !== 'patronal')
                    .map((l) => (
                      <tr key={l.id} className={l.sens === 'info' ? 'border-t border-line bg-surface-muted/60 font-medium' : 'border-t border-line'}>
                        <td className="px-2 py-1">
                          <span className="font-mono text-xs text-ink-muted">{l.code}</span> {l.libelle}
                        </td>
                        <td className="px-2 py-1 text-right tabular">{nombre(l.nombre)}</td>
                        <td className="px-2 py-1 text-right">{l.base && <Montant valeur={l.base} />}</td>
                        <td className="px-2 py-1 text-right tabular">{nombre(l.taux)}</td>
                        <td className="px-2 py-1 text-right">{(l.sens === 'gain' || l.sens === 'info') && <Montant valeur={l.montant} />}</td>
                        <td className="px-2 py-1 text-right">{l.sens === 'retenue' && <Montant valeur={l.montant} />}</td>
                      </tr>
                    ))}
                </tbody>
              </table>
              <div className="grid grid-cols-2 gap-2 rounded-lg bg-surface-muted p-3 text-sm sm:grid-cols-4">
                <Total libelle="Brut" valeur={b.brut} />
                <Total libelle="Imposable" valeur={b.imposable} />
                <Total libelle="Charges patronales" valeur={b.cot_pat} />
                <Total libelle="Net à payer" valeur={b.net} fort />
              </div>
            </div>
            <ElementsVariables
              key={JSON.stringify(b.elements)}
              bulletin={b}
              disponibles={elementsDisponibles}
              modifiable={peutEcrire && b.statut === 'brouillard'}
              onRecalcule={async () => {
                await qc.invalidateQueries({ queryKey: ['paie', 'bulletin', id] })
                onChange()
              }}
            />
          </div>
        )}
        <Confirm ouvert={supprimer} titre="Supprimer le bulletin" message="Supprimer ce bulletin au brouillard ?" libelleAction="Supprimer" enCours={supprimerM.isPending} onConfirmer={() => supprimerM.mutate()} onFermer={() => setSupprimer(false)} />
      </DialogContent>
    </Dialog>
  )
}

function ElementsVariables({ bulletin, disponibles, modifiable, onRecalcule }: { bulletin: Detail; disponibles: Element[]; modifiable: boolean; onRecalcule: () => Promise<void> }) {
  const [valeurs, setValeurs] = useState<Record<string, string>>(() => ({ ...bulletin.elements }))
  const recalculer = useMutation({
    mutationFn: () => http.put(`/paie/bulletins/${bulletin.id}/elements`, { elements: Object.fromEntries(Object.entries(valeurs).filter(([, v]) => v.trim() !== '')) }),
    onSuccess: async () => {
      toast.success('Bulletin recalculé.')
      await onRecalcule()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  return (
    <div className="space-y-2 rounded-lg border border-line p-3">
      <p className="text-sm font-medium">Éléments variables du mois</p>
      {disponibles.map((e) => (
        <div key={e.code} className="space-y-0.5">
          <Label htmlFor={`el-${e.code}`} className="text-xs">
            {e.libelle}
          </Label>
          <Input
            id={`el-${e.code}`}
            inputMode="decimal"
            value={valeurs[e.code] ?? ''}
            placeholder={e.defaut}
            disabled={!modifiable}
            onChange={(ev) => setValeurs((v) => ({ ...v, [e.code]: ev.target.value.replace(',', '.') }))}
            className="h-8 tabular"
          />
        </div>
      ))}
      {modifiable && (
        <Button size="sm" className="w-full" onClick={() => recalculer.mutate()} disabled={recalculer.isPending}>
          {recalculer.isPending ? <Loader2 className="animate-spin" /> : <Calculator />} Recalculer
        </Button>
      )}
    </div>
  )
}

function Total({ libelle, valeur, fort = false }: { libelle: string; valeur: string; fort?: boolean }) {
  return (
    <div>
      <p className="text-xs text-ink-muted">{libelle}</p>
      <p className={fort ? 'text-lg font-semibold' : 'font-medium'}>
        <Montant valeur={valeur} />
      </p>
    </div>
  )
}
