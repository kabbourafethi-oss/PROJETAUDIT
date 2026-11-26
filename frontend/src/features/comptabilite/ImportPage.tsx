import { useMutation, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, CheckCircle2, FileUp, Loader2, Play, RotateCcw, ScanSearch } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Label } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { http, messageErreur } from '@/lib/http'
import { normaliser } from '@/components/layout/menu'
import { fr } from './api'

type Rapport = { entetes?: string[]; erreurs?: { ligne: number; message: string }[]; nb_pieces?: number; apercu?: Record<string, string>[] }
type Import = { id: number; fichier_nom: string; statut: string; nb_lignes: number; nb_erreurs: number; nb_ecritures: number; rapport: Rapport | null; entetes?: string[]; exemple?: string[][]; champs?: string[] }

const CHAMPS: Record<string, { libelle: string; obligatoire?: boolean; synonymes: string[] }> = {
  journal: { libelle: 'Journal', obligatoire: true, synonymes: ['journal', 'jnl', 'code journal'] },
  date: { libelle: 'Date', obligatoire: true, synonymes: ['date', 'date piece', 'date ecriture'] },
  piece: { libelle: 'N° de pièce / référence', synonymes: ['piece', 'n piece', 'numero', 'reference', 'ref'] },
  compte: { libelle: 'Compte', obligatoire: true, synonymes: ['compte', 'n compte', 'numero compte', 'account'] },
  tiers: { libelle: 'Tiers (code)', synonymes: ['tiers', 'code tiers', 'auxiliaire'] },
  tresorerie: { libelle: 'Trésorerie (code opération)', synonymes: ['tresorerie', 'operation', 'flux', 'type operation'] },
  libelle: { libelle: 'Libellé', synonymes: ['libelle', 'intitule', 'designation'] },
  debit: { libelle: 'Débit', synonymes: ['debit', 'montant debit'] },
  credit: { libelle: 'Crédit', synonymes: ['credit', 'montant credit'] },
}

const CLE_MAPPING = 'comptapro.import.mapping'

/** Mapping proposé : mapping mémorisé si les colonnes existent, sinon correspondance par nom. */
function proposerMapping(entetes: string[]): Record<string, string> {
  let memorise: Record<string, string> = {}
  try {
    memorise = JSON.parse(localStorage.getItem(CLE_MAPPING) ?? '{}') as Record<string, string>
  } catch {
    /* stockage indisponible */
  }
  const mapping: Record<string, string> = {}
  for (const [champ, def] of Object.entries(CHAMPS)) {
    if (memorise[champ] && entetes.includes(memorise[champ]!)) mapping[champ] = memorise[champ]!
    else mapping[champ] = entetes.find((e) => def.synonymes.includes(normaliser(e).replace(/[°.]/g, '').trim())) ?? ''
  }
  return mapping
}

/**
 * Import d'écritures : 1) fichier, 2) correspondance des colonnes, 3) analyse (erreurs ligne par ligne),
 * 4) confirmation → écritures créées au brouillard.
 */
export function ImportPage() {
  const qc = useQueryClient()
  const [fichier, setFichier] = useState<File | null>(null)
  const [imp, setImp] = useState<Import | null>(null)
  const [mapping, setMapping] = useState<Record<string, string>>({})

  const televerser = useMutation({
    mutationFn: async (f: File) => {
      const data = new FormData()
      data.append('fichier', f)
      return (await http.post<{ data: Import }>('/imports/ecritures', data)).data.data
    },
    onSuccess: (i) => {
      setImp(i)
      setMapping(proposerMapping(i.entetes ?? []))
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const analyser = useMutation({
    mutationFn: async () => (await http.post<{ data: Import }>(`/imports/${imp!.id}/analyser`, { mapping })).data.data,
    onSuccess: (i) => {
      setImp((x) => ({ ...x!, ...i }))
      try {
        localStorage.setItem(CLE_MAPPING, JSON.stringify(mapping))
      } catch {
        /* préférence non mémorisée */
      }
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  const confirmer = useMutation({
    mutationFn: async () => {
      await http.post(`/imports/${imp!.id}/confirmer`)
      // Suivi de l'exécution (le job peut tourner en file d'attente)
      for (let essai = 0; essai < 60; essai++) {
        const i = (await http.get<{ data: Import }>(`/imports/${imp!.id}`)).data.data
        if (!['en_file', 'en_cours'].includes(i.statut)) return i
        await new Promise((r) => setTimeout(r, 1000))
      }
      throw new Error("L'import est toujours en cours : consultez la liste des pièces plus tard.")
    },
    onSuccess: async (i) => {
      setImp((x) => ({ ...x!, ...i }))
      await qc.invalidateQueries({ queryKey: ['ressource', '/ecritures'] })
      if (i.statut === 'termine') toast.success(`${i.nb_ecritures} écriture(s) importée(s) au brouillard.`)
      else toast.warning(`Import terminé avec ${i.nb_erreurs} erreur(s).`)
    },
    onError: (e) => toast.error(e instanceof Error && !('response' in e) ? e.message : messageErreur(e)),
  })

  const recommencer = () => {
    setImp(null)
    setFichier(null)
    setMapping({})
  }

  const erreurs = imp?.rapport?.erreurs ?? []
  const termine = imp && ['termine', 'termine_avec_erreurs'].includes(imp.statut)

  return (
    <div className="mx-auto max-w-6xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Import des écritures</h1>
          <p className="text-sm text-ink-muted">Fichier Excel (.xlsx) ou CSV (séparateur « ; » ou « , »). Les écritures sont créées au brouillard.</p>
        </div>
        {imp && (
          <Button variant="outline" className="ml-auto" onClick={recommencer}>
            <RotateCcw /> Nouvel import
          </Button>
        )}
      </div>

      {/* Étape 1 : fichier */}
      {!imp && (
        <Card className="p-6">
          <label
            className="flex cursor-pointer flex-col items-center justify-center gap-3 rounded-xl border-2 border-dashed border-line p-10 text-center hover:border-accent/60"
            onDragOver={(e) => e.preventDefault()}
            onDrop={(e) => {
              e.preventDefault()
              const f = e.dataTransfer.files[0]
              if (f) setFichier(f)
            }}
          >
            <FileUp className="size-10 text-accent" />
            <span className="text-sm">{fichier ? <strong>{fichier.name}</strong> : 'Glissez un fichier ici ou cliquez pour choisir'}</span>
            <span className="text-xs text-ink-muted">Colonnes attendues : journal, date, n° de pièce, compte, tiers, trésorerie, libellé, débit, crédit</span>
            <input type="file" accept=".csv,.txt,.xlsx" className="sr-only" onChange={(e) => setFichier(e.target.files?.[0] ?? null)} />
          </label>
          <div className="mt-4 flex justify-end">
            <Button disabled={!fichier || televerser.isPending} onClick={() => fichier && televerser.mutate(fichier)}>
              {televerser.isPending ? <Loader2 className="animate-spin" /> : <FileUp />}
              Lire le fichier
            </Button>
          </div>
        </Card>
      )}

      {/* Étape 2 : correspondance des colonnes */}
      {imp && !termine && (
        <Card className="space-y-4 p-6">
          <div>
            <h2 className="font-semibold">Correspondance des colonnes</h2>
            <p className="text-sm text-ink-muted">
              {imp.fichier_nom} — associez chaque champ à une colonne du fichier. La correspondance est mémorisée pour le prochain import.
            </p>
          </div>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            {Object.entries(CHAMPS).map(([champ, def]) => (
              <div key={champ} className="space-y-1">
                <Label htmlFor={`map-${champ}`}>
                  {def.libelle}
                  {def.obligatoire && <span className="text-danger"> *</span>}
                </Label>
                <Select id={`map-${champ}`} value={mapping[champ] ?? ''} onChange={(e) => setMapping((m) => ({ ...m, [champ]: e.target.value }))}>
                  <option value="">— ignorer —</option>
                  {(imp.entetes ?? imp.rapport?.entetes ?? []).map((e) => (
                    <option key={e} value={e}>
                      {e}
                    </option>
                  ))}
                </Select>
              </div>
            ))}
          </div>
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={() => analyser.mutate()} disabled={analyser.isPending}>
              {analyser.isPending ? <Loader2 className="animate-spin" /> : <ScanSearch />}
              Analyser
            </Button>
            <Button onClick={() => confirmer.mutate()} disabled={imp.statut !== 'pret' || confirmer.isPending}>
              {confirmer.isPending ? <Loader2 className="animate-spin" /> : <Play />}
              Importer {imp.statut === 'pret' && imp.rapport?.nb_pieces ? `${imp.rapport.nb_pieces} pièce(s)` : ''}
            </Button>
          </div>
        </Card>
      )}

      {/* Étape 3 : résultat de l'analyse / de l'import */}
      {imp && ['pret', 'erreurs', 'termine', 'termine_avec_erreurs'].includes(imp.statut) && (
        <Card className="space-y-4 p-6">
          <div className="flex flex-wrap items-center gap-4 text-sm">
            {erreurs.length === 0 ? (
              <span className="flex items-center gap-2 font-medium text-emerald-600 dark:text-emerald-400">
                <CheckCircle2 className="size-5" /> {termine ? `${imp.nb_ecritures} écriture(s) créée(s) au brouillard.` : 'Aucune erreur : le fichier peut être importé.'}
              </span>
            ) : (
              <span className="flex items-center gap-2 font-medium text-danger">
                <AlertTriangle className="size-5" /> {erreurs.length} erreur(s) {termine ? "pendant l'import" : 'à corriger dans le fichier'}
              </span>
            )}
            <span className="text-ink-muted">
              {imp.nb_lignes} ligne(s) lue(s){imp.rapport?.nb_pieces !== undefined && ` · ${imp.rapport.nb_pieces} pièce(s)`}
            </span>
          </div>

          {erreurs.length > 0 && (
            <ul className="max-h-64 space-y-1 overflow-y-auto rounded-lg border border-danger/30 bg-danger/5 p-3 text-sm">
              {erreurs.map((e, i) => (
                <li key={i}>
                  <span className="font-mono text-danger">Ligne {e.ligne}</span> — {e.message}
                </li>
              ))}
            </ul>
          )}

          {!termine && imp.rapport?.apercu && imp.rapport.apercu.length > 0 && (
            <div className="overflow-x-auto">
              <p className="mb-2 text-sm font-medium">Aperçu</p>
              <table className="w-full text-sm">
                <thead className="bg-surface-muted text-left text-xs uppercase text-ink-muted">
                  <tr>
                    {['Ligne', 'Jnl', 'Date', 'Pièce', 'Compte', 'Tiers', 'Trésorerie', 'Libellé', 'Débit', 'Crédit'].map((t) => (
                      <th key={t} className={`px-3 py-1.5 ${['Débit', 'Crédit'].includes(t) ? 'text-right' : ''}`}>
                        {t}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {imp.rapport.apercu.map((l) => (
                    <tr key={l.ligne} className="border-t border-line">
                      <td className="px-3 py-1 text-ink-muted">{l.ligne}</td>
                      <td className="px-3 py-1 font-mono">{l.journal}</td>
                      <td className="px-3 py-1 tabular">{fr(l.date)}</td>
                      <td className="px-3 py-1">{l.piece}</td>
                      <td className="px-3 py-1 font-mono">{l.compte}</td>
                      <td className="px-3 py-1">{l.tiers}</td>
                      <td className="px-3 py-1 font-mono text-xs">{l.tresorerie}</td>
                      <td className="max-w-64 truncate px-3 py-1">{l.libelle}</td>
                      <td className="px-3 py-1 text-right">
                        <Montant valeur={l.debit} masquerZero />
                      </td>
                      <td className="px-3 py-1 text-right">
                        <Montant valeur={l.credit} masquerZero />
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Card>
      )}
    </div>
  )
}
