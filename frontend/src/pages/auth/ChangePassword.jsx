import { Navigate, useNavigate } from 'react-router'
import { useAuth, useLocale } from '../../context/contexts'
import { useAction } from '../../hooks/useAction'
import { changeTenantPassword } from '../../services/authService'
import { ActionError, Button, LinkButton, PasswordField, Submit } from '../../components/ui'
import { PublicShell } from './AuthPages'
import { SessionState } from './SessionState'

export function ChangePasswordPage() {
  const auth = useAuth()
  const { t } = useLocale()
  const navigate = useNavigate()
  const action = useAction()
  const signOut = useAction()

  if (['loading', 'error'].includes(auth.phase)) return <SessionState />
  if (auth.phase === 'forbidden') return <Navigate to="/forbidden" replace />
  if (!auth.user) return <Navigate to="/login" replace />
  if (auth.isPlatform) return <Navigate to="/platform/profile" replace />

  const required = auth.user.must_change_password || auth.companyStatus.data?.must_change_password

  function submit(event) {
    event.preventDefault()
    const form = event.currentTarget
    const values = Object.fromEntries(new FormData(form))
    void action.run(async () => {
      try {
        await changeTenantPassword(values)
        const user = await auth.refreshUser()
        if (user?.must_change_password) throw { localMessage: 'The server could not confirm the password change.' }
        return user
      } finally {
        form.reset()
      }
    }, user => { if (user) navigate('/', { replace: true }) })
  }

  return <PublicShell tenant><div className="auth-form">
    <h1>{t(required ? 'Change your temporary password' : 'Change password')}</h1>
    <p className="muted">{t(required ? 'Choose a permanent password before continuing.' : 'Changing your password signs out other sessions.')}</p>
    <form className="stack" onSubmit={submit}>
      <PasswordField label="Current password" name="current_password" autoComplete="current-password" required maxLength={72} error={action.error?.fields.current_password} />
      <PasswordField label="New password" name="password" autoComplete="new-password" required minLength={12} maxLength={72}
        hint="Use at least 12 characters." error={action.error?.fields.password} />
      <PasswordField label="Confirm password" name="password_confirmation" autoComplete="new-password" required minLength={12}
        maxLength={72} error={action.error?.fields.password_confirmation} />
      <ActionError error={action.error} />
      <Submit action={action}>Change password</Submit>
    </form>
    <div className="page-actions password-actions">
      <LinkButton to={!required && auth.user.role === 'company_admin' ? '/company/profile' : '/account-status'} variant="secondary">
        {t(!required && auth.user.role === 'company_admin' ? 'Profile' : 'Account status')}
      </LinkButton>
      <Button variant="ghost" busy={signOut.busy} onClick={() => void signOut.run(auth.logout)}>{t('Sign out')}</Button>
    </div>
    <ActionError error={signOut.error} />
  </div></PublicShell>
}
