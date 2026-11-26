import { useMutation } from '@tanstack/react-query'
import { Loader2, Wand2 } from 'lucide-react'
import { useState } from 'react'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Label } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { http, messageErreur } from '@/lib/http'
import type { TiersRef } from '../api'
import { useModelesEcriture, type LignesGenerees } from './modeles'

/** Génère les lignes d'une pièce à partir d'un modèle et d'un TTC (HT, TVA, timbre, RS calculés par l'API). */
export function DialogueModele({ date, libelle, tiers, onFermer, onGenere }: {
  date: string
  libelle: string
  tiers: TiersRef[]
  onFermer: () => void
  onGenere: (r: LignesGenerees) => void
}) {
  const modeles = useModelesEcriture()
  const [modeleId, setModeleId] = useState('')
  const [ttc, setTtc] = useState('')
  const [tiersId, setTiersId] = useState('')
  const [erreur, setErreur] = useState<string | null>(null)

  const modele = modeles.data?.find((m) => String(m.id) === modeleId)
  const compteCollectif = modele?.lignes.find((l) => l.compte?.collectif)
  const tiersPossibles = compteCollectif ? tiers.filter((t) => t.compte_id === compteCollectif.compte_id) : []

  const generer = useMutation({
    mutationFn: async () =>
      (await http.post<{ data: LignesGenerees }>(`/modeles-ecriture/${modeleId}/generer`, {
        ttc: ttc.replace(/\s/g, '').replace(',', '.'),
        date,
        tiers_id: tiersId ? Number(tiersId) : null,
        libelle: libelle || null,
      })).data.data,
    onSuccess: (r) => {
      onGenere(r)
      onFermer()
    },
    onError: (e) => setErreur(messageErreur(e)),
  })

  return (
    <Dialog open onOpenChange={(o) => !o && onFermer()}>
      <DialogContent
        titre="Appliquer un modèle d'écriture"
        description="Les lignes HT, TVA, timbre et retenue sont calculées à partir du TTC avec les taux en vigueur à la date de la pièce."
        pied={
          <>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button onClick={() => generer.mutate()} disabled={!modeleId || !ttc || generer.isPending}>
              {generer.isPending ? <Loader2 className="animate-spin" /> : <Wand2 />}
              Générer les lignes
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <div className="space-y-1.5">
            <Label htmlFor="modele">Modèle</Label>
            <Select id="modele" value={modeleId} onChange={(e) => setModeleId(e.target.value)}>
              <option value="">{modeles.isPending ? 'Chargement…' : 'Choisir un modèle'}</option>
              {modeles.data?.map((m) => (
                <option key={m.id} value={m.id}>
                  {m.code} — {m.libelle}
                </option>
              ))}
            </Select>
          </div>
          <div className="grid gap-4 sm:grid-cols-2">
            <div className="space-y-1.5">
              <Label htmlFor="ttc">Montant TTC (ou total de la pièce)</Label>
              <Input id="ttc" inputMode="decimal" className="text-right tabular" value={ttc} onChange={(e) => setTtc(e.target.value)} autoFocus />
            </div>
            {tiersPossibles.length > 0 && (
              <div className="space-y-1.5">
                <Label htmlFor="tiers-modele">Tiers</Label>
                <Select id="tiers-modele" value={tiersId} onChange={(e) => setTiersId(e.target.value)}>
                  <option value="">—</option>
                  {tiersPossibles.map((t) => (
                    <option key={t.id} value={t.id}>
                      {t.code} — {t.nom}
                    </option>
                  ))}
                </Select>
              </div>
            )}
          </div>
          {erreur && <p className="rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger">{erreur}</p>}
        </div>
      </DialogContent>
    </Dialog>
  )
}
