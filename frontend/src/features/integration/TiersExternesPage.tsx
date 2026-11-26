import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Loader2, UserPlus } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Badge, Select } from '@/components/ui/select'
import { useTiers } from '@/features/comptabilite/api'
import { useDroits } from '@/lib/droits'
import { http, messageErreur } from '@/lib/http'
import { useContextStore } from '@/stores/contextStore'

type TiersExterne = {
  id: number
  identifiant: string
  type: 'client' | 'fournisseur'
  raison_sociale: string | null
  nom: string | null
  prenom: string | null
  matricule_fiscal: string | null
  supprime: boolean
  tiers: { id: number; code: string; nom: string; compte: string | null } | null
}

/**
 * Génération écriture → Gestion des tiers : tiers de la source externe et leur tiers comptable
 * (rapproché automatiquement par le matricule fiscal, choisi à la main ou créé).
 */
export function TiersExternesPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const { ecrireDossier } = useDroits()
  const qc = useQueryClient()
  const tiersComptables = useTiers()
  const [recherche, setRecherche] = useState('')
  const [supprimes, setSupprimes] = useState(false)
  const cle = ['integration', 'tiers', entreprise.id, recherche, supprimes]
  const liste = useQuery({
    queryKey: cle,
    queryFn: async () => (await http.get<{ data: TiersExterne[] }>('/integration/tiers', { params: { search: recherche || undefined, supprimes: supprimes ? 1 : undefined } })).data.data,
  })
  const rafraichir = () => qc.invalidateQueries({ queryKey: ['integration', 'tiers'] })
  const rattacher = useMutation({
    mutationFn: ({ id, tiersId }: { id: number; tiersId: number | null }) => http.put(`/integration/tiers/${id}`, { tiers_id: tiersId }),
    onSuccess: rafraichir,
    onError: (e) => toast.error(messageErreur(e)),
  })
  const creer = useMutation({
    mutationFn: (id: number) => http.post(`/integration/tiers/${id}/creer`),
    onSuccess: async () => {
      toast.success('Tiers créé dans le dossier.')
      await rafraichir()
      await qc.invalidateQueries({ queryKey: ['ressource', '/tiers'] })
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  return (
    <div className="mx-auto max-w-6xl space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <div className="mr-auto">
          <h1 className="text-2xl font-semibold">Gestion des tiers externes</h1>
          <p className="text-sm text-ink-muted">Clients et fournisseurs de la source externe, et leur tiers comptable dans {entreprise.raison_sociale}.</p>
        </div>
        <label className="flex items-center gap-2 text-sm">
          <input type="checkbox" checked={supprimes} onChange={(e) => setSupprimes(e.target.checked)} /> Afficher les tiers supprimés
        </label>
        <Input placeholder="Rechercher un tiers…" value={recherche} onChange={(e) => setRecherche(e.target.value)} className="w-64" />
      </div>

      <Card className="overflow-x-auto">
        {liste.isLoading ? (
          <Loader2 className="mx-auto my-10 animate-spin text-ink-muted" />
        ) : (
          <table className="w-full text-sm">
            <thead className="bg-surface-muted text-left text-xs uppercase tracking-wide text-ink-muted">
              <tr>
                <th className="px-3 py-2">Raison sociale</th>
                <th className="px-3 py-2">Nom</th>
                <th className="px-3 py-2">Prénom</th>
                <th className="px-3 py-2">Type</th>
                <th className="px-3 py-2">Identifiant</th>
                <th className="px-3 py-2">Tiers comptable</th>
                <th className="w-28 px-3 py-2" />
              </tr>
            </thead>
            <tbody>
              {(liste.data ?? []).map((t) => (
                <tr key={t.id} className="border-t border-line">
                  <td className="px-3 py-1.5">
                    {t.raison_sociale ?? '—'}
                    {t.supprime && <Badge className="ml-2">Supprimé</Badge>}
                  </td>
                  <td className="px-3 py-1.5">{t.nom ?? ''}</td>
                  <td className="px-3 py-1.5">{t.prenom ?? ''}</td>
                  <td className="px-3 py-1.5">{t.type === 'client' ? 'Client' : 'Fournisseur'}</td>
                  <td className="px-3 py-1.5 font-mono text-xs">
                    {t.identifiant}
                    {t.matricule_fiscal && <span className="block text-ink-muted">MF {t.matricule_fiscal}</span>}
                  </td>
                  <td className="px-3 py-1.5">
                    <Select
                      aria-label={`Tiers comptable de ${t.identifiant}`}
                      value={t.tiers?.id ?? ''}
                      disabled={!ecrireDossier}
                      onChange={(e) => rattacher.mutate({ id: t.id, tiersId: e.target.value ? Number(e.target.value) : null })}
                      className="h-8 min-w-56"
                    >
                      <option value="">— Non rapproché —</option>
                      {(tiersComptables.data ?? [])
                        .filter((x) => x.type === t.type)
                        .map((x) => (
                          <option key={x.id} value={x.id}>
                            {x.code} — {x.nom}
                          </option>
                        ))}
                    </Select>
                  </td>
                  <td className="px-3 py-1.5 text-right">
                    {ecrireDossier && !t.tiers && (
                      <Button size="sm" variant="subtle" onClick={() => creer.mutate(t.id)} disabled={creer.isPending}>
                        <UserPlus /> Créer
                      </Button>
                    )}
                  </td>
                </tr>
              ))}
              {liste.data?.length === 0 && (
                <tr>
                  <td colSpan={7} className="px-3 py-10 text-center text-ink-muted">
                    Aucun tiers externe : ils sont créés à la réception des pièces.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        )}
      </Card>
    </div>
  )
}
