import { CrudPage, type CrudConfig } from '@/components/crud/CrudPage'
import type { Ligne } from '@/lib/crud'
import { conventions, grillesSalaires } from './configs'

type C = CrudConfig<Ligne & Record<string, unknown>>

/** Configuration → Convention collective : conventions du cabinet et grilles de salaires minimaux. */
export function ConventionsPage() {
  return (
    <div className="space-y-8">
      <CrudPage config={conventions as C} />
      <CrudPage config={grillesSalaires as C} />
    </div>
  )
}
