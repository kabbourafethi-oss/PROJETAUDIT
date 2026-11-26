import { useMutation, useQuery } from '@tanstack/react-query'
import { ArrowLeft, ArrowRight, Building2, CheckCheck, Loader2 } from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Montant } from '@/components/money/Montant'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { useDroits } from '@/lib/droits'
import { estErreurApi, http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'

type Ref = { id: number; code: string; libelle: string }
const ETAPES = ['Identité', 'Capital et frais', 'Premier exercice', 'Récapitulatif']

/** Valeurs de départ du formulaire (date du jour, exercice de l'année civile). */
function formulaireInitial(aujourdhui: Date) {
  const annee = aujourdhui.getFullYear()
  return {
    code: '',
    raison_sociale: '',
    nom_commercial: '',
    forme_juridique_id: '',
    activite_id: '',
    matricule_fiscal: '',
    rne: '',
    adresse: '',
    ville: '',
    regime_fiscal: 'reel',
    assujetti_tva: true,
    date_creation: aujourdhui.toISOString().slice(0, 10),
    capital: '',
    capital_libere: '',
    frais_constitution: '',
    compte_frais: '622',
    exercice_code: String(annee),
    exercice_debut: `${annee}-01-01`,
    exercice_fin: `${annee}-12-31`,
  }
}

/**
 * Constitution entreprise : assistant de création d'un dossier. Il crée l'entreprise (avec les modèles
 * du cabinet), son premier exercice, et l'écriture de constitution au brouillard :
 * banque (capital libéré) + associés (capital non libéré) / capital social ; frais de constitution.
 */
export function ConstitutionPage() {
  const { gererCabinet } = useDroits()
  const navigate = useNavigate()
  const choisir = useContextStore((s) => s.choisirEntreprise)
  const [etape, setEtape] = useState(0)
  const [erreurs, setErreurs] = useState<Record<string, string>>({})
  const [f, setF] = useState(() => formulaireInitial(new Date()))
  const champ = (k: keyof typeof f) => ({
    value: String(f[k]),
    'aria-invalid': !!erreurs[k],
    onChange: (e: { target: { value: string } }) => setF({ ...f, [k]: e.target.value }),
  })
  const formes = useQuery({ queryKey: ['formes-juridiques', 'liste'], queryFn: async () => (await http.get<{ data: Ref[] }>('/formes-juridiques', { params: { per_page: 200 } })).data.data })
  const activites = useQuery({ queryKey: ['activites', 'liste'], queryFn: async () => (await http.get<{ data: Ref[] }>('/activites', { params: { per_page: 500 } })).data.data })

  const creer = useMutation({
    mutationFn: async () =>
      (
        await http.post<{ data: { id: number; code: string; raison_sociale: string; couleur: string | null } }>('/constitution', {
          code: f.code,
          raison_sociale: f.raison_sociale,
          nom_commercial: f.nom_commercial || null,
          forme_juridique_id: f.forme_juridique_id ? Number(f.forme_juridique_id) : null,
          activite_id: f.activite_id ? Number(f.activite_id) : null,
          matricule_fiscal: f.matricule_fiscal || null,
          rne: f.rne || null,
          adresse: f.adresse || null,
          ville: f.ville || null,
          regime_fiscal: f.regime_fiscal,
          assujetti_tva: f.assujetti_tva,
          date_creation: f.date_creation,
          capital: f.capital,
          capital_libere: f.capital_libere || '0',
          frais_constitution: f.frais_constitution || null,
          compte_frais: f.compte_frais || null,
          exercice: { code: f.exercice_code, date_debut: f.exercice_debut, date_fin: f.exercice_fin },
        })
      ).data.data,
    onSuccess: (e) => {
      toast.success(`Dossier ${e.code} créé avec son écriture de constitution (au brouillard).`)
      choisir({ id: e.id, code: e.code, raison_sociale: e.raison_sociale, couleur: e.couleur })
      navigate('/comptabilite/saisie')
    },
    onError: (e) => {
      const brutes = estErreurApi(e) ? e.response?.data?.errors : undefined
      if (brutes) {
        const plates = Object.fromEntries(Object.entries(brutes).map(([k, v]) => [k.replace('exercice.', 'exercice_').replace('date_debut', 'debut').replace('date_fin', 'fin'), v[0]!]))
        setErreurs(plates)
        const premiere = Object.keys(plates)[0] ?? ''
        setEtape(premiere.startsWith('exercice') ? 2 : ['capital', 'capital_libere', 'frais_constitution', 'compte_frais', 'date_creation'].includes(premiere) ? 1 : 0)
      }
      toast.error(messageErreur(e))
    },
  })

  if (!gererCabinet) {
    return <Card className="mx-auto max-w-xl p-8 text-center text-sm text-ink-muted">La constitution d’un dossier est réservée aux administrateurs et experts-comptables du cabinet.</Card>
  }

  const capital = Number(f.capital || 0)
  const libere = Number(f.capital_libere || 0)
  const etapeValide = [f.code.trim() !== '' && f.raison_sociale.trim() !== '', capital > 0 && libere >= 0 && libere <= capital && f.date_creation !== '', !!(f.exercice_code && f.exercice_debut && f.exercice_fin), true][etape]

  return (
    <div className="mx-auto max-w-3xl space-y-4">
      <div>
        <h1 className="flex items-center gap-2 text-2xl font-semibold">
          <Building2 className="size-6 text-accent" /> Constitution d’entreprise
        </h1>
        <p className="text-sm text-ink-muted">Créez le dossier d’une nouvelle société : identité, capital, premier exercice. L’écriture de constitution est passée automatiquement.</p>
      </div>

      <ol className="flex flex-wrap gap-2 text-sm">
        {ETAPES.map((e, i) => (
          <li key={e} className={cn('flex items-center gap-2 rounded-full border px-3 py-1', i === etape ? 'border-accent bg-accent-soft text-accent' : i < etape ? 'border-line text-ink' : 'border-line text-ink-muted')}>
            <span className="font-semibold">{i + 1}</span> {e}
          </li>
        ))}
      </ol>

      <Card className="space-y-4 p-5">
        {etape === 0 && (
          <div className="grid gap-3 sm:grid-cols-2">
            <Champ libelle="Code dossier *" erreur={erreurs.code}>
              <Input {...champ('code')} onChange={(e) => setF({ ...f, code: e.target.value.toUpperCase() })} />
            </Champ>
            <Champ libelle="Raison sociale *" erreur={erreurs.raison_sociale}>
              <Input {...champ('raison_sociale')} />
            </Champ>
            <Champ libelle="Nom commercial">
              <Input {...champ('nom_commercial')} />
            </Champ>
            <Champ libelle="Forme juridique">
              <Select {...champ('forme_juridique_id')}>
                <option value="">—</option>
                {(formes.data ?? []).map((x) => (
                  <option key={x.id} value={x.id}>
                    {x.libelle}
                  </option>
                ))}
              </Select>
            </Champ>
            <Champ libelle="Activité">
              <Select {...champ('activite_id')}>
                <option value="">—</option>
                {(activites.data ?? []).map((x) => (
                  <option key={x.id} value={x.id}>
                    {x.libelle}
                  </option>
                ))}
              </Select>
            </Champ>
            <Champ libelle="Matricule fiscal" erreur={erreurs.matricule_fiscal}>
              <Input placeholder="1234567/A/M/000" {...champ('matricule_fiscal')} />
            </Champ>
            <Champ libelle="RNE">
              <Input {...champ('rne')} />
            </Champ>
            <Champ libelle="Régime fiscal">
              <Select {...champ('regime_fiscal')}>
                <option value="reel">Réel</option>
                <option value="forfaitaire">Forfaitaire</option>
              </Select>
            </Champ>
            <Champ libelle="Adresse">
              <Input {...champ('adresse')} />
            </Champ>
            <Champ libelle="Ville">
              <Input {...champ('ville')} />
            </Champ>
            <label className="flex items-center gap-2 text-sm">
              <input type="checkbox" checked={f.assujetti_tva} onChange={(e) => setF({ ...f, assujetti_tva: e.target.checked })} /> Assujettie à la TVA
            </label>
          </div>
        )}

        {etape === 1 && (
          <div className="grid gap-3 sm:grid-cols-2">
            <Champ libelle="Date de création *" erreur={erreurs.date_creation}>
              <Input type="date" {...champ('date_creation')} />
            </Champ>
            <div />
            <Champ libelle="Capital social souscrit (DT) *" erreur={erreurs.capital}>
              <Input inputMode="decimal" {...champ('capital')} />
            </Champ>
            <Champ libelle="Capital libéré à la constitution (DT) *" erreur={erreurs.capital_libere} aide="Versé en banque ; le reste est dû par les associés (455).">
              <Input inputMode="decimal" {...champ('capital_libere')} />
            </Champ>
            <Champ libelle="Frais de constitution (DT)" erreur={erreurs.frais_constitution} aide="Payés par la banque.">
              <Input inputMode="decimal" {...champ('frais_constitution')} />
            </Champ>
            <Champ libelle="Compte des frais" erreur={erreurs.compte_frais}>
              <Input {...champ('compte_frais')} />
            </Champ>
          </div>
        )}

        {etape === 2 && (
          <div className="grid gap-3 sm:grid-cols-3">
            <Champ libelle="Code de l’exercice *" erreur={erreurs.exercice_code}>
              <Input {...champ('exercice_code')} />
            </Champ>
            <Champ libelle="Début *" erreur={erreurs.exercice_debut}>
              <Input type="date" {...champ('exercice_debut')} />
            </Champ>
            <Champ libelle="Fin *" erreur={erreurs.exercice_fin}>
              <Input type="date" {...champ('exercice_fin')} />
            </Champ>
            <p className="text-xs text-ink-muted sm:col-span-3">Le plan comptable, les journaux et les paramétrages du cabinet sont appliqués au nouveau dossier.</p>
          </div>
        )}

        {etape === 3 && (
          <div className="space-y-3 text-sm">
            <p>
              <strong>{f.raison_sociale}</strong> ({f.code}) — exercice {f.exercice_code} du {f.exercice_debut.split('-').reverse().join('/')} au {f.exercice_fin.split('-').reverse().join('/')}.
            </p>
            <p className="font-medium">Écriture de constitution (journal OD, {f.date_creation.split('-').reverse().join('/')}) :</p>
            <table className="w-full rounded-lg border border-line">
              <thead className="bg-surface-muted text-left text-xs uppercase text-ink-muted">
                <tr>
                  <th className="px-2 py-1">Compte</th>
                  <th className="px-2 py-1 text-right">Débit</th>
                  <th className="px-2 py-1 text-right">Crédit</th>
                </tr>
              </thead>
              <tbody>
                <LigneRecap compte="101 Capital social" credit={capital} />
                {libere > 0 && <LigneRecap compte="532 Banque — capital libéré" debit={libere} />}
                {capital > libere && <LigneRecap compte="455 Associés — capital non libéré" debit={capital - libere} />}
                {Number(f.frais_constitution || 0) > 0 && (
                  <>
                    <LigneRecap compte={`${f.compte_frais || '622'} Frais de constitution`} debit={Number(f.frais_constitution)} />
                    <LigneRecap compte="532 Banque — paiement des frais" credit={Number(f.frais_constitution)} />
                  </>
                )}
              </tbody>
            </table>
          </div>
        )}

        <div className="flex justify-between border-t border-line pt-4">
          <Button variant="outline" onClick={() => setEtape((e) => e - 1)} disabled={etape === 0}>
            <ArrowLeft /> Précédent
          </Button>
          {etape < 3 ? (
            <Button onClick={() => setEtape((e) => e + 1)} disabled={!etapeValide}>
              Suivant <ArrowRight />
            </Button>
          ) : (
            <Button onClick={() => creer.mutate()} disabled={creer.isPending}>
              {creer.isPending ? <Loader2 className="animate-spin" /> : <CheckCheck />} Créer le dossier
            </Button>
          )}
        </div>
      </Card>
    </div>
  )
}

function Champ({ libelle, erreur, aide, children }: { libelle: string; erreur?: string; aide?: string; children: React.ReactNode }) {
  return (
    <div className="space-y-1">
      <Label>{libelle}</Label>
      {children}
      {erreur ? <p className="text-xs text-danger">{erreur}</p> : aide && <p className="text-xs text-ink-muted">{aide}</p>}
    </div>
  )
}

function LigneRecap({ compte, debit, credit }: { compte: string; debit?: number; credit?: number }) {
  return (
    <tr className="border-t border-line">
      <td className="px-2 py-1">{compte}</td>
      <td className="px-2 py-1 text-right">{debit ? <Montant valeur={debit.toFixed(3)} /> : ''}</td>
      <td className="px-2 py-1 text-right">{credit ? <Montant valeur={credit.toFixed(3)} /> : ''}</td>
    </tr>
  )
}
