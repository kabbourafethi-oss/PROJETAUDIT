import { useMutation, useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, Loader2, ScanSearch, Upload } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { useDroits } from '@/lib/droits'
import { estErreurApi, http, messageErreur } from '@/lib/http'

type Rapport = { valides: number; importes: number; erreurs: { ligne: number; message: string }[] }

const COLONNES = 'Matricule, Nom, Prénom, CIN, Date d’embauche, Salaire de base (obligatoires : matricule, nom, prénom, date d’embauche, salaire) — facultatives : Date de naissance, Matricule CNSS, Fonction, Qualification, Département, Contrat, Chef de famille (oui/non), Enfants, RIB, Banque.'

/** Paie → Import des salariés (Excel ou CSV ; tout ou rien). */
export function ImportSalariesPage() {
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const [fichier, setFichier] = useState<File | null>(null)
  const [rapport, setRapport] = useState<Rapport | null>(null)

  const envoyer = useMutation({
    mutationFn: async (simuler: boolean) => {
      const donnees = new FormData()
      donnees.append('fichier', fichier!)
      donnees.append('simuler', simuler ? '1' : '0')
      return (await http.post<{ data: Rapport }>('/paie/salaries/import', donnees)).data.data
    },
    onSuccess: async (r, simuler) => {
      setRapport(r)
      if (!simuler) {
        toast.success(`${r.importes} salarié(s) importé(s).`)
        await qc.invalidateQueries({ queryKey: ['ressource', '/paie/salaries'] })
      }
    },
    onError: (e) => {
      const donnees = estErreurApi(e) ? (e.response?.data as { data?: Rapport } | undefined)?.data : undefined
      if (donnees) setRapport(donnees)
      else toast.error(messageErreur(e))
    },
  })

  return (
    <div className="mx-auto max-w-4xl space-y-4">
      <div>
        <h1 className="text-2xl font-semibold">Import des salariés</h1>
        <p className="text-sm text-ink-muted">Fichier Excel (.xlsx) ou CSV (séparateur « ; »), une ligne par salarié, en-têtes en première ligne. Si une ligne est invalide, rien n'est importé.</p>
      </div>
      <Card className="space-y-3 p-4">
        <p className="text-xs text-ink-muted">Colonnes reconnues : {COLONNES}</p>
        <div className="flex flex-wrap items-end gap-3">
          <div className="space-y-1">
            <Label htmlFor="i-fichier">Fichier</Label>
            <Input
              id="i-fichier"
              type="file"
              accept=".xlsx,.csv,.txt"
              onChange={(e) => {
                setFichier(e.target.files?.[0] ?? null)
                setRapport(null)
              }}
              className="w-80"
            />
          </div>
          {ecrireDossier && (
            <div className="ml-auto flex gap-2">
              <Button variant="outline" onClick={() => envoyer.mutate(true)} disabled={!fichier || envoyer.isPending}>
                <ScanSearch /> Contrôler
              </Button>
              <Button onClick={() => envoyer.mutate(false)} disabled={!fichier || envoyer.isPending || (rapport !== null && rapport.erreurs.length > 0)}>
                {envoyer.isPending ? <Loader2 className="animate-spin" /> : <Upload />} Importer
              </Button>
            </div>
          )}
        </div>
      </Card>
      {rapport && (
        <Card className="space-y-2 p-4 text-sm">
          {rapport.erreurs.length === 0 ? (
            <p className="flex items-center gap-2 text-emerald-700 dark:text-emerald-400">
              <CheckCircle2 className="size-4" />
              {rapport.importes ? `${rapport.importes} salarié(s) importé(s).` : `${rapport.valides} ligne(s) valide(s), prêtes à importer.`}
            </p>
          ) : (
            <>
              <p className="font-medium text-danger">{rapport.erreurs.length} erreur(s) — rien n'a été importé :</p>
              <ul className="max-h-72 space-y-0.5 overflow-y-auto">
                {rapport.erreurs.map((e, i) => (
                  <li key={i}>
                    <span className="font-mono text-xs text-ink-muted">ligne {e.ligne}</span> {e.message}
                  </li>
                ))}
              </ul>
            </>
          )}
        </Card>
      )}
    </div>
  )
}
