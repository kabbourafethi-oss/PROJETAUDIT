import { ChevronDown } from 'lucide-react'
import type { ComponentProps } from 'react'
import { cn } from '@/lib/utils'

/** Liste déroulante native stylée (accessible au clavier). */
export function Select({ className, children, ...props }: ComponentProps<'select'>) {
  return (
    <div className="relative">
      <select
        className={cn(
          'h-10 w-full appearance-none rounded-lg border border-line bg-surface pl-3 pr-9 text-sm text-ink',
          'focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/20 disabled:opacity-50 aria-[invalid=true]:border-danger',
          className,
        )}
        {...props}
      >
        {children}
      </select>
      <ChevronDown className="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-ink-muted" />
    </div>
  )
}

export function Badge({ className, ton = 'neutre', ...props }: ComponentProps<'span'> & { ton?: 'neutre' | 'succes' | 'alerte' | 'accent' }) {
  return (
    <span
      className={cn(
        'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium',
        {
          neutre: 'bg-surface-muted text-ink-muted',
          succes: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
          alerte: 'bg-amber-500/10 text-amber-700 dark:text-amber-400',
          accent: 'bg-accent-soft text-accent',
        }[ton],
        className,
      )}
      {...props}
    />
  )
}
