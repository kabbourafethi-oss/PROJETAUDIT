import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, CheckCircle2, ChevronDown, ChevronRight, FileDown, FileSpreadsheet, ListTodo, Loader2, PlayCircle, XCircle } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router-dom'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Badge } from '@/components/ui/select'
import { telechargerEtat } from '@/lib/export'
import { http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'
import { useContextStore } from '@/stores/contextStore'

type Detail = { libelle: string; valeur?: string; montant?: string; lien?: string }
type Resultat = { code: string; libelle: string; categorie: string; statut: 'ok' | 'alerte' | 'erreur'; message: string; details: Detail[]; lien: string | null }
type Execution = { id: number; date: string; auteur: string | null; nb_erreurs: number; nb_alertes: number; resultats?: Resultat[] }
type Reponse = { controles: { code: string; libelle: string; categorie: string }[]; derniere: Execution | null; historique: Execution[] }

const ICONES = {
  ok: <CheckCircle2 className="size-5 text-emerald-600 dark:text-emerald-400" />,
  alerte: <AlertTriangle className="size-5 text-amber-600 dark:text-amber-400" />,
  erreur: <XCircle className="size-5 text-danger" />,
}

/** Contrôle → Contrôle général : contrôles de cohérence de l'exercice, avec détail et lien de correction. */
export function ControleGeneralPage() {
  const entreprise = useContextStore((s) => s.entreprise)!
  const exercice = useContextStore((s) => s.exercice)
  const qc = useQueryClient()
  const cle = ['controle', entreprise.id, exercice?.id]
  const requete = useQuery({ queryKey: cle, queryFn: async () => (await http.get<{ data: Reponse }>('/controle')).data.data })
  const lancer = useMutation({
    mutationFn: async () => (await http.post<{ data: Reponse }>('/controle')).data.data,
    onSuccess: (r) => {
      qc.setQueryData(cle, r)
      const d = r.derniere!
      toast[d.nb_erreurs ? 'error' : d.nb_alertes ? 'warning' : 'success'](
        d.nb_erreurs || d.nb_alertes ? `${d.nb_erreurs} erreur(s), ${d.nb_alertes} alerte(s).` : 'Aucune anomalie détectée.',
      )
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const creerTaches = useMutation({
    mutationFn: async () => (await http.post<{ data: { creees: number; existantes: number } }>('/taches/depuis-controle', { entreprise_id: entreprise.id, exercice_id: exercice?.id })).data.data,
    onSuccess: async (r) => {
      toast.success(`${r.creees} tâche(s) créée(s)${r.existantes ? `, ${r.existantes} déjà ouverte(s)` : ''}.`)
      await qc.invalidateQueries({ queryKey: ['taches'] })
    },
    onError: (e) => toast.error(messageErreur(e)),
  })
  const derniere = requete.data?.derniere
  const categories = derniere?.resultats ? [...new Set(derniere.resultats.map((r) => r.categorie))] : []

  return (
    <div className="mx-auto max-w-5xl space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h1 className="text-2xl font-semibold">Contrôle général</h1>
          <p className="text-sm text-ink-muted">
            {entreprise.raison_sociale} — exercice {exercice?.code}. Cohérence de la comptabilité, de la trésorerie, des tiers, des déclarations, de la paie, des immobilisations et des documents.
          </p>
        </div>
        <div className="ml-auto flex gap-2">
          {derniere && (
            <>
              {derniere.nb_erreurs + derniere.nb_alertes > 0 && (
                <Button variant="outline" onClick={() => creerTaches.mutate()} disabled={creerTaches.isPending} title="Une tâche par anomalie, assignée au responsable du dossier">
                  <ListTodo /> Créer les tâches
                </Button>
              )}
              <Button variant="outline" onClick={() => telechargerEtat('/controle/export', {}, 'xlsx')}>
                <FileSpreadsheet /> Excel
              </Button>
              <Button variant="outline" onClick={() => telechargerEtat('/controle/export', {}, 'pdf')}>
                <FileDown /> PDF
              </Button>
            </>
          )}
          <Button onClick={() => lancer.mutate()} disabled={lancer.isPending}>
            {lancer.isPending ? <Loader2 className="animate-spin" /> : <PlayCircle />} Lancer le contrôle
          </Button>
        </div>
      </div>

      {requete.isLoading ? (
        <Loader2 className="mx-auto my-10 animate-spin text-ink-muted" />
      ) : !derniere ? (
        <Card className="p-8 text-center text-sm text-ink-muted">
          Aucun contrôle lancé sur cet exercice. {requete.data?.controles.length} contrôles seront exécutés.
        </Card>
      ) : (
        <>
          <div className="grid gap-3 sm:grid-cols-3">
            <Resume titre="Erreurs" valeur={derniere.nb_erreurs} ton="text-danger" />
            <Resume titre="Alertes" valeur={derniere.nb_alertes} ton="text-amber-600 dark:text-amber-400" />
            <Resume titre="Conformes" valeur={(derniere.resultats?.length ?? 0) - derniere.nb_erreurs - derniere.nb_alertes} ton="text-emerald-600 dark:text-emerald-400" />
          </div>
          <p className="text-xs text-ink-muted">
            Contrôle du {new Date(derniere.date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' })}
            {derniere.auteur && ` par ${derniere.auteur}`}.
          </p>
          {categories.map((c) => (
            <Card key={c} className="overflow-hidden">
              <h2 className="border-b border-line bg-surface-muted px-4 py-2 text-sm font-semibold">{c}</h2>
              <ul className="divide-y divide-line">
                {derniere.resultats!.filter((r) => r.categorie === c).map((r) => (
                  <LigneControle key={r.code} resultat={r} />
                ))}
              </ul>
            </Card>
          ))}
          {(requete.data?.historique.length ?? 0) > 1 && (
            <Card className="p-4 text-sm">
              <h2 className="mb-2 font-semibold">Historique</h2>
              <ul className="space-y-1 text-ink-muted">
                {requete.data!.historique.map((h) => (
                  <li key={h.id}>
                    {new Date(h.date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' })} — {h.auteur ?? '—'} : {h.nb_erreurs} erreur(s), {h.nb_alertes} alerte(s)
                  </li>
                ))}
              </ul>
            </Card>
          )}
        </>
      )}
    </div>
  )
}

function Resume({ titre, valeur, ton }: { titre: string; valeur: number; ton: string }) {
  return (
    <Card className="p-4">
      <p className="text-xs text-ink-muted">{titre}</p>
      <p className={cn('text-3xl font-semibold', ton)}>{valeur}</p>
    </Card>
  )
}

function LigneControle({ resultat: r }: { resultat: Resultat }) {
  const [ouvert, setOuvert] = useState(r.statut === 'erreur')
  const avecDetails = r.details.length > 0

  return (
    <li className="px-4 py-2.5">
      <div className="flex items-start gap-3">
        {ICONES[r.statut]}
        <button type="button" disabled={!avecDetails} onClick={() => setOuvert((o) => !o)} className="min-w-0 flex-1 text-left" aria-expanded={ouvert}>
          <span className="flex items-center gap-1 text-sm font-medium">
            {avecDetails && (ouvert ? <ChevronDown className="size-4" /> : <ChevronRight className="size-4" />)}
            {r.libelle}
          </span>
          <span className="block text-xs text-ink-muted">{r.message}</span>
        </button>
        {r.statut !== 'ok' && r.lien && (
          <Link to={r.lien} className="shrink-0 text-xs text-accent hover:underline">
            Corriger
          </Link>
        )}
        <Badge ton={r.statut === 'ok' ? 'succes' : r.statut === 'alerte' ? 'alerte' : 'neutre'} className={cn(r.statut === 'erreur' && 'bg-danger/10 text-danger')}>
          {r.statut === 'ok' ? 'Conforme' : r.statut === 'alerte' ? 'Alerte' : 'Erreur'}
        </Badge>
      </div>
      {ouvert && avecDetails && (
        <ul className="ml-8 mt-2 space-y-1 rounded-lg bg-surface-muted p-2 text-xs">
          {r.details.map((d, i) => (
            <li key={i} className="flex flex-wrap gap-x-3">
              {d.lien ? (
                <Link to={d.lien} className="text-accent hover:underline">
                  {d.libelle}
                </Link>
              ) : (
                <span>{d.libelle}</span>
              )}
              {d.valeur && <span className="text-ink-muted">{d.valeur}</span>}
              {d.montant && <span className="ml-auto font-medium tabular">{d.montant}</span>}
            </li>
          ))}
        </ul>
      )}
    </li>
  )
}
