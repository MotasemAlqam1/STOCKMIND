import { useState } from 'react'
import { ArrowRight, Building2, CircleCheck, LayoutGrid, LockKeyhole, ShieldCheck } from 'lucide-react'
import { Link, Navigate, Outlet, useNavigate } from 'react-router'
import { useAuth, useLocale } from '../../context/contexts'
import { useAction } from '../../hooks/useAction'
import { registerCompany } from '../../services/authService'
import { ActionError, Brand, Button, InputField, LinkButton, Loading, PasswordField, Submit } from '../../components/ui'
import { PreferencesControls } from '../../components/PreferencesControls'
import { SessionDestination } from './CompanyAccess'
import { SessionState } from './SessionState'

export function PublicShell({ children, tenant = false }) {
  const { t } = useLocale()
  return <div className="auth-layout">
    <aside className="auth-aside">
      <Brand />
      <div className="auth-intro">
        <span className="auth-emblem"><LayoutGrid size={38} strokeWidth={1.5} /></span>
        <h2>{t(tenant ? 'Company administration' : 'Platform administration')}</h2>
        <p>{t(tenant ? 'Manage your company account and access.' : 'Manage companies, subscriptions, and access across STOCKMIND.')}</p>
      </div>
      <div className="auth-secure"><ShieldCheck size={18} />{t(tenant ? 'Secure account access' : 'Secure administrator access')}</div>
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
  const action = useAction()

  function submit(event) {
    event.preventDefault()
    const data = new FormData(event.currentTarget)
    void action.run(() => login({ email: data.get('email').trim(), password: data.get('password') }))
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

export function GuestRoute() {
  const auth = useAuth()
  if (['loading', 'error'].includes(auth.phase)) return <SessionState />
  if (auth.authenticated) return <SessionDestination />
  return <Outlet />
}

export function PlatformRoute() {
  const auth = useAuth()
  if (['loading', 'error'].includes(auth.phase)) return <SessionState />
  if (auth.phase === 'forbidden') return <Navigate to="/forbidden" replace />
  if (!auth.authenticated) return <Navigate to="/login" replace />
  return auth.isPlatform ? <Outlet /> : <Navigate to={auth.user.must_change_password ? '/change-password' : '/account-status'} replace />
}

export function Entry() {
  return <SessionDestination />
}

const companyReasons = {
  pending: 'Your company is awaiting approval.',
  rejected: 'Your company registration was rejected.',
  suspended: 'Your company is suspended.',
}
const subscriptionReasons = {
  none: 'Your company does not have a subscription.',
  pending: 'Your company subscription is pending.',
  expired: 'Your company subscription has expired.',
  cancelled: 'Your company subscription was cancelled.',
  scheduled: 'Your company subscription has a future start date.',
  invalid: 'Your company subscription requires review.',
  overlapping: 'Overlapping subscriptions require review.',
}

export function AccountStatusPage({ forbidden = false }) {
  const { t, date } = useLocale()
  const { user, phase, isPlatform, logout, companyStatus } = useAuth()
  const action = useAction()
  const navigate = useNavigate()
  if (phase === 'loading' || phase === 'error') return <SessionState />
  if (!forbidden && !user && phase !== 'forbidden') return <Navigate to="/login" replace />
  if (!forbidden && isPlatform) return <Navigate to="/platform/dashboard" replace />
  const denied = forbidden || !user
  const isCompany = !denied && user.role === 'company_admin'
  const status = isCompany ? companyStatus.data : null
  const forced = user?.must_change_password || status?.must_change_password
  const reason = denied ? 'This account cannot access the requested area.'
    : forced ? 'Change your temporary password to continue.'
    : status?.operations_allowed ? 'Company operations are available.'
    : status ? companyReasons[status.company_status] ?? subscriptionReasons[status.subscription_state] ?? 'Company operations are unavailable.'
    : isCompany ? null : 'Your employee workspace will be available in a later milestone.'

  return <PublicShell tenant={!denied}><div className="auth-form">
    <h1>{t(denied ? 'Access denied' : 'Company account status')}</h1>
    {reason && <p className="muted">{t(reason)}</p>}
    {user?.company && !denied && <div className="notice"><bdi>{user.company.name}</bdi> <strong>{t(status?.company_status ?? user.company.status)}</strong></div>}
    {isCompany && companyStatus.loading && <Loading compact />}
    {isCompany && <ActionError error={companyStatus.error} />}
    {status && <div className="stack">
      <p>{t('Subscription')} · <strong>{t(status.subscription_state === 'none' ? 'No subscription' : status.subscription_state)}</strong></p>
      {status.subscription && <small className="muted">{t('Starts at')} {date(status.subscription.starts_at)} · {t('Expires at')} {date(status.subscription.expires_at)}</small>}
    </div>}
    <div className="page-actions">
      {!!forced && !denied && <LinkButton to="/change-password">{t('Change password')}</LinkButton>}
      {status?.operations_allowed && !forced && <LinkButton to="/company/dashboard">{t('Dashboard')}</LinkButton>}
      {isCompany && !forced && !companyStatus.loading && <>
        <LinkButton variant="secondary" to="/company/subscription">{t('Subscription')}</LinkButton>
        <LinkButton variant="secondary" to="/company/payments">{t('Payments')}</LinkButton>
        <LinkButton variant="secondary" to="/company/notifications">{t('Notifications')}</LinkButton>
        <LinkButton variant="secondary" to="/company/profile">{t('Profile')}</LinkButton>
      </>}
      {isCompany && <Button variant="ghost" disabled={companyStatus.loading} onClick={companyStatus.refresh}>{t('Refresh status')}</Button>}
    </div>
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
