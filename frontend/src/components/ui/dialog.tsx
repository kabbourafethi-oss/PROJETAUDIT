import * as DialogPrimitive from '@radix-ui/react-dialog'
import { X } from 'lucide-react'
import type { ComponentProps, ReactNode } from 'react'
import { cn } from '@/lib/utils'

export const Dialog = DialogPrimitive.Root
export const DialogClose = DialogPrimitive.Close

type DialogContentProps = ComponentProps<typeof DialogPrimitive.Content> & {
  titre: string
  description?: string
  pied?: ReactNode
  taille?: 'md' | 'lg' | 'xl'
}

/** Fenêtre modale (shadcn/ui) avec titre, corps défilant et pied d'actions. */
export function DialogContent({ titre, description, pied, taille = 'md', className, children, ...props }: DialogContentProps) {
  return (
    <DialogPrimitive.Portal>
      <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-black/40" />
      <DialogPrimitive.Content
        className={cn(
          'fixed left-1/2 top-1/2 z-50 flex max-h-[90vh] w-[calc(100%-2rem)] -translate-x-1/2 -translate-y-1/2 flex-col rounded-2xl border border-line bg-surface text-ink shadow-2xl outline-none',
          { md: 'max-w-lg', lg: 'max-w-2xl', xl: 'max-w-4xl' }[taille],
          className,
        )}
        {...(description ? {} : { 'aria-describedby': undefined })}
        {...props}
      >
        <div className="flex items-start justify-between gap-4 border-b border-line px-6 py-4">
          <div>
            <DialogPrimitive.Title className="text-base font-semibold">{titre}</DialogPrimitive.Title>
            {description && <DialogPrimitive.Description className="mt-1 text-sm text-ink-muted">{description}</DialogPrimitive.Description>}
          </div>
          <DialogPrimitive.Close className="rounded-lg p-1 text-ink-muted hover:bg-surface-muted" aria-label="Fermer">
            <X className="size-5" />
          </DialogPrimitive.Close>
        </div>
        <div className="flex-1 overflow-y-auto px-6 py-5">{children}</div>
        {pied && <div className="flex justify-end gap-2 border-t border-line px-6 py-4">{pied}</div>}
      </DialogPrimitive.Content>
    </DialogPrimitive.Portal>
  )
}
