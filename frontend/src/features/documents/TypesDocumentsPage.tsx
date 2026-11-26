import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { FolderCog, Plus, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { CrudPage } from '@/components/crud/CrudPage'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { useDroits } from '@/lib/droits'
import { http, messageErreur } from '@/lib/http'
import { cn } from '@/lib/utils'
import type { Classeur, TypeDocument } from './api'
import { typesDocuments } from './configs'

/** Types de documents + configuration du classeur (familles et types rattachés), comme dans Kompta. */
export function TypesDocumentsPage() {
  const { gererCabinet } = useDroits()
  const [classeur, setClasseur] = useState(false)

  return (
    <div className="space-y-3">
      {gererCabinet && (
        <div className="mx-auto flex max-w-6xl justify-end">
          <Button variant="outline" onClick={() => setClasseur(true)}>
            <FolderCog /> Configuration classeur
          </Button>
        </div>
      )}
      <CrudPage config={typesDocuments} />
      {classeur && <DialogueClasseur onFermer={() => setClasseur(false)} />}
    </div>
  )
}

type FamilleEdition = { id?: number; code: string; libelle: string; journal_code: string; types: number[] }

function DialogueClasseur({ onFermer }: { onFermer: () => void }) {
  const qc = useQueryClient()
  const requete = useQuery({ queryKey: ['classeur'], queryFn: async () => (await http.get<{ data: Classeur }>('/classeur')).data.data })
  const [familles, setFamilles] = useState<FamilleEdition[] | null>(null)

  const data = requete.data
  const tousTypes: TypeDocument[] = data ? [...data.familles.flatMap((f) => f.types), ...data.sans_famille].sort((a, b) => a.libelle.localeCompare(b.libelle)) : []
  const edition: FamilleEdition[] =
    familles ?? (data?.familles.map((f) => ({ id: f.id, code: f.code, libelle: f.libelle, journal_code: f.journal_code ?? '', types: f.types.map((t) => t.id) })) ?? [])

  const modifier = (i: number, patch: Partial<FamilleEdition>) => setFamilles(edition.map((f, j) => (j === i ? { ...f, ...patch } : f)))
  const basculer = (i: number, typeId: number) => {
    // Un type n'appartient qu'à une famille : le cocher ailleurs le retire de son ancienne famille
    setFamilles(
      edition.map((f, j) =>
        j === i ? { ...f, types: f.types.includes(typeId) ? f.types.filter((t) => t !== typeId) : [...f.types, typeId] } : { ...f, types: f.types.filter((t) => t !== typeId) },
      ),
    )
  }

  const enregistrer = useMutation({
    mutationFn: () => http.put('/classeur', { familles: edition.map((f) => ({ ...f, journal_code: f.journal_code || null })) }),
    onSuccess: async () => {
      toast.success('Classeur enregistré.')
      await qc.invalidateQueries()
      onFermer()
    },
    onError: (e) => toast.error(messageErreur(e)),
  })

  return (
    <Dialog open onOpenChange={(v) => !v && onFermer()}>
      <DialogContent
        titre="Familles de documents"
        description="Gérez les familles du classeur et les types de documents associés. Le journal de la famille est proposé au traitement des documents."
        taille="xl"
        pied={
          <>
            <Button variant="outline" onClick={() => setFamilles([...edition, { code: '', libelle: '', journal_code: '', types: [] }])} className="mr-auto">
              <Plus /> Nouvelle famille
            </Button>
            <Button variant="outline" onClick={onFermer}>
              Annuler
            </Button>
            <Button onClick={() => enregistrer.mutate()} disabled={enregistrer.isPending || !data}>
              Enregistrer
            </Button>
          </>
        }
      >
        <div className="grid gap-3 md:grid-cols-2">
          {edition.map((f, i) => (
            <div key={f.id ?? `n${i}`} className="space-y-2 rounded-xl border border-line p-3">
              <div className="flex gap-2">
                <Input aria-label="Libellé de la famille" placeholder="Libellé" value={f.libelle} onChange={(e) => modifier(i, { libelle: e.target.value })} />
                <Input
                  aria-label="Code de la famille"
                  placeholder="CODE"
                  value={f.code}
                  onChange={(e) => modifier(i, { code: e.target.value.toUpperCase() })}
                  className="w-28 font-mono"
                />
                <Input aria-label="Journal" placeholder="Journal" value={f.journal_code} onChange={(e) => modifier(i, { journal_code: e.target.value.toUpperCase() })} className="w-24" />
                <button title="Supprimer la famille" onClick={() => setFamilles(edition.filter((_, j) => j !== i))} className="rounded p-2 text-ink-muted hover:text-danger">
                  <Trash2 className="size-4" />
                </button>
              </div>
              <div className="flex flex-wrap gap-1">
                {tousTypes.map((t) => (
                  <button
                    key={t.id}
                    onClick={() => basculer(i, t.id)}
                    className={cn('rounded-full border px-2 py-0.5 text-xs', f.types.includes(t.id) ? 'border-accent bg-accent-soft text-accent' : 'border-line text-ink-muted')}
                  >
                    {t.libelle}
                  </button>
                ))}
              </div>
            </div>
          ))}
        </div>
      </DialogContent>
    </Dialog>
  )
}
