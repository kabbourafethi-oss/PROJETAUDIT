import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2, LogIn } from 'lucide-react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Navigate, useLocation, useNavigate } from 'react-router-dom'
import { z } from 'zod'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { messageErreur } from '@/lib/http'
import { useLogin, useMe } from './api'

const schema = z.object({
  email: z.string().min(1, "L'email est obligatoire.").email("L'email n'est pas valide."),
  password: z.string().min(1, 'Le mot de passe est obligatoire.'),
  remember: z.boolean(),
})
type Formulaire = z.infer<typeof schema>

export function LoginPage() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const location = useLocation()
  const { data: user } = useMe()
  const login = useLogin()

  const { register, handleSubmit, formState } = useForm<Formulaire>({
    resolver: zodResolver(schema),
    defaultValues: { email: '', password: '', remember: false },
  })

  const destination = (location.state as { from?: string } | null)?.from ?? '/'
  if (user) return <Navigate to={destination} replace />

  const onSubmit = handleSubmit((valeurs) =>
    login.mutate(valeurs, { onSuccess: () => navigate(destination, { replace: true }) }),
  )

  return (
    <main className="flex min-h-full items-center justify-center bg-page p-4">
      <Card className="w-full max-w-sm p-8">
        <div className="mb-6 text-center">
          <div className="mx-auto mb-3 flex size-12 items-center justify-center rounded-2xl bg-topbar text-lg font-bold text-white">
            CP
          </div>
          <h1 className="text-xl font-semibold">{t('app.nom')}</h1>
          <p className="mt-1 text-sm text-ink-muted">{t('auth.sousTitre')}</p>
        </div>

        <form onSubmit={onSubmit} className="space-y-4" noValidate>
          <div className="space-y-1.5">
            <Label htmlFor="email">{t('auth.email')}</Label>
            <Input id="email" type="email" autoComplete="username" autoFocus aria-invalid={!!formState.errors.email} {...register('email')} />
            {formState.errors.email && <p className="text-xs text-danger">{formState.errors.email.message}</p>}
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="password">{t('auth.motDePasse')}</Label>
            <Input id="password" type="password" autoComplete="current-password" aria-invalid={!!formState.errors.password} {...register('password')} />
            {formState.errors.password && <p className="text-xs text-danger">{formState.errors.password.message}</p>}
          </div>

          <label className="flex items-center gap-2 text-sm text-ink-muted">
            <input type="checkbox" className="size-4 accent-[var(--accent)]" {...register('remember')} />
            {t('auth.seSouvenir')}
          </label>

          {login.isError && (
            <p role="alert" className="rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger">
              {messageErreur(login.error)}
            </p>
          )}

          <Button type="submit" size="lg" className="w-full" disabled={login.isPending}>
            {login.isPending ? <Loader2 className="animate-spin" /> : <LogIn />}
            {t('auth.connexion')}
          </Button>
        </form>
      </Card>
    </main>
  )
}
