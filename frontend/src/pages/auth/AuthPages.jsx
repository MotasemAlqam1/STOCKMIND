import { useState } from 'react'
import { ArrowRight, Building2, CircleCheck, LayoutGrid, LockKeyhole, ShieldCheck } from 'lucide-react'
import { Link, Navigate, Outlet, useNavigate } from 'react-router'
import { useAuth, useLocale } from '../../context/contexts'
import { useAction } from '../../hooks/useAction'
import { registerCompany } from '../../services/authService'
import { ActionError, Brand, Button, Card, InputField, LinkButton, Loading, PasswordField, Submit } from '../../components/ui'
import { PreferencesControls } from '../../components/PreferencesControls'

function PublicShell({ children }) {
  const { t } = useLocale()
  return <div className="auth-layout">
    <aside className="auth-aside">
      <Brand />
      <div className="auth-intro">
        <span className="auth-emblem"><LayoutGrid size={38} strokeWidth={1.5} /></span>
        <h2>{t('Platform administration')}</h2>
        <p>{t('Manage companies, subscriptions, and access across STOCKMIND.')}</p>
      </div>
      <div className="auth-secure"><ShieldCheck size={18} />{t('Secure administrator access')}</div>
    </aside>
    <main className="auth-main">
      <div className="auth-header"><div className="auth-mobile-brand"><Brand /></div><PreferencesControls /></div>
      <div className="auth-content">{children}</div>
    </main>
  </div>
}

export function LoginPage() {
  const { t } = useLocale()
  const { login } = useAuth()
  const navigate = useNavigate()
  const action = useAction()

  function submit(event) {
    event.preventDefault()
    const data = new FormData(event.currentTarget)
    void action.run(() => login({ email: data.get('email').trim(), password: data.get('password') }),
      account => navigate(account.role === 'super_admin' ? '/platform/dashboard' : '/account-status', { replace: true }))
  }

  return <PublicShell><div className="auth-form">
    <span className="auth-icon"><LockKeyhole size={23} /></span>
    <h1>{t('Sign in to STOCKMIND')}</h1>
    <p className="muted">{t('Use your account credentials to continue.')}</p>
    <form className="stack" onSubmit={submit}>
      <InputField label="Email address" name="email" type="email" dir="ltr" autoComplete="username" required maxLength={255} error={action.error?.fields.email} />
      <PasswordField name="password" autoComplete="current-password" required maxLength={72} error={action.error?.fields.password} />
      <ActionError error={action.error} />
      <Submit action={action}>Sign in</Submit>
    </form>
    <p className="auth-footer">{t('Need a company account?')} <Link to="/register-company">{t('Register a company')}</Link></p>
  </div></PublicShell>
}

export function RegistrationPage() {
  const { t } = useLocale()
  const action = useAction()
  const [submitted, setSubmitted] = useState(false)

  function submit(event) {
    event.preventDefault()
    const data = new FormData(event.currentTarget)
    const value = key => String(data.get(key) ?? '').trim()
    const nullable = key => value(key) || null
    const payload = {
      company: { name: value('company.name'), email: value('company.email'), phone: value('company.phone'), address: nullable('company.address') },
      admin: { name: value('admin.name'), email: value('admin.email'), phone: nullable('admin.phone'), password: data.get('admin.password'),
        password_confirmation: data.get('admin.password_confirmation') },
    }
    void action.run(() => registerCompany(payload), () => setSubmitted(true))
  }

  return <PublicShell><div className="auth-form registration">
    <span className="auth-icon">{submitted ? <CircleCheck size={23} /> : <Building2 size={23} />}</span>
    {submitted
      ? <><h1>{t('Registration submitted')}</h1><p className="muted">{t('Your company is awaiting approval. You can sign in to check its status.')}</p>
        <LinkButton to="/login">{t('Go to sign in')}<ArrowRight size={16} className="directional" /></LinkButton></>
      : <><h1>{t('Register a company')}</h1><p className="muted">{t('Submit your company and administrator details for approval.')}</p>
        <form className="stack" onSubmit={submit}>
          <fieldset><legend>{t('Company details')}</legend><div className="form-grid">
            <InputField label="Company name" name="company.name" required maxLength={255} error={action.error?.fields['company.name']} />
            <InputField label="Company email" name="company.email" type="email" required dir="ltr" maxLength={255} error={action.error?.fields['company.email']} />
            <InputField label="Company phone" name="company.phone" type="tel" required dir="ltr" maxLength={255} error={action.error?.fields['company.phone']} />
            <InputField label="Address" name="company.address" maxLength={255} error={action.error?.fields['company.address']} />
          </div></fieldset>
          <fieldset><legend>{t('Administrator details')}</legend><div className="form-grid">
            <InputField label="Full name" name="admin.name" required maxLength={255} error={action.error?.fields['admin.name']} />
            <InputField label="Email address" name="admin.email" type="email" required dir="ltr" maxLength={255} error={action.error?.fields['admin.email']} />
            <InputField label="Phone" name="admin.phone" type="tel" dir="ltr" maxLength={255} error={action.error?.fields['admin.phone']} />
            <PasswordField name="admin.password" autoComplete="new-password" minLength={12} maxLength={72} required error={action.error?.fields['admin.password']} />
            <PasswordField label="Confirm password" name="admin.password_confirmation" autoComplete="new-password" minLength={12} maxLength={72} required error={action.error?.fields['admin.password_confirmation']} />
          </div></fieldset>
          <ActionError error={action.error} /><Submit action={action}>Submit registration</Submit>
        </form>
        <p className="auth-footer"><Link to="/login">{t('Back to sign in')}</Link></p>
      </>}
  </div></PublicShell>
}

function SessionState() {
  const { phase, error, retry } = useAuth()
  const { t } = useLocale()
  if (phase === 'loading') return <div className="screen-center"><Loading compact /></div>
  return <div className="screen-center"><Card title="Could not check your session">
    <ActionError error={{ message: error?.response ? 'The server could not complete the request.' : 'The server could not be reached.' }} />
    <Button onClick={retry}>{t('Retry')}</Button>
  </Card></div>
}

export function GuestRoute() {
  const auth = useAuth()
  if (['loading', 'error'].includes(auth.phase)) return <SessionState />
  if (auth.authenticated) return <Navigate to={auth.isPlatform ? '/platform/dashboard' : '/account-status'} replace />
  return <Outlet />
}

export function PlatformRoute() {
  const auth = useAuth()
  if (['loading', 'error'].includes(auth.phase)) return <SessionState />
  if (auth.phase === 'forbidden') return <Navigate to="/forbidden" replace />
  if (!auth.authenticated) return <Navigate to="/login" replace />
  return auth.isPlatform ? <Outlet /> : <Navigate to="/account-status" replace />
}

export function Entry() {
  const auth = useAuth()
  if (['loading', 'error'].includes(auth.phase)) return <SessionState />
  return <Navigate to={auth.isPlatform ? '/platform/dashboard' : auth.authenticated ? '/account-status' : '/login'} replace />
}

export function AccountStatusPage({ forbidden = false }) {
  const { t } = useLocale()
  const { user, phase, isPlatform, logout } = useAuth()
  const action = useAction()
  const navigate = useNavigate()
  if (phase === 'loading' || phase === 'error') return <SessionState />
  if (!forbidden && !user && phase !== 'forbidden') return <Navigate to="/login" replace />
  if (!forbidden && isPlatform) return <Navigate to="/platform/dashboard" replace />
  const title = forbidden || !user ? 'Access denied' : 'Company account status'
  return <PublicShell><div className="auth-form">
    <h1>{t(title)}</h1>
    <p className="muted">{t(user ? 'Platform administration requires a Super Admin account.' : 'This account cannot access the requested area.')}</p>
    {user?.company && <div className="notice">{user.company.name} <strong>{t(user.company.status)}</strong></div>}
    <ActionError error={action.error} />
    {(user || phase === 'forbidden')
      ? <Button busy={action.busy} onClick={() => void action.run(logout, () => navigate('/login', { replace: true }))}>{t('Sign out')}</Button>
      : <LinkButton to="/login">{t('Back to sign in')}</LinkButton>}
  </div></PublicShell>
}

export function NotFoundPage() {
  const { t } = useLocale()
  return <PublicShell><div className="auth-form"><h1>{t('Page not found')}</h1>
    <p className="muted">{t('The requested page does not exist.')}</p>
    <LinkButton to="/">{t('Go to home')}</LinkButton></div></PublicShell>
}
