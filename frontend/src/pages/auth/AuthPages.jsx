import { useState } from 'react'
import { ArrowRight, Bell, Boxes, Building2, CircleCheck, ClipboardList, CreditCard, LockKeyhole, LogOut, Receipt, RefreshCw, UserRound, Warehouse } from 'lucide-react'
import { Link, Navigate, Outlet, useNavigate } from 'react-router'
import { useAuth, useLocale } from '../../context/contexts'
import { useAction } from '../../hooks/useAction'
import { registerCompany } from '../../services/authService'
import { ActionError, Badge, Brand, Button, Card, InputField, LinkButton, Loading, PasswordField, Submit } from '../../components/ui'
import { PreferencesControls } from '../../components/PreferencesControls'
import { SessionDestination } from './CompanyAccess'
import { canVisitCompanyArea, companyDestination } from '../../context/workspaceAccess.mjs'
import { SessionState } from './SessionState'
import './auth.css'

export function PublicShell({ children, tenant = false, accountStatus = false }) {
  const { t, language } = useLocale()
  const { user } = useAuth()
  const employee = user && !['company_admin', 'super_admin'].includes(user.role)
  const productTitle = language === 'ar' ? 'مساحة عمل لمخزون قطع السيارات' : 'A workspace for auto parts inventory'
  const productDetails = language === 'ar'
    ? 'أدر المستودعات وحركات المخزون والمشتريات في مساحة عمل واحدة.'
    : 'Manage warehouses, stock movements and purchasing in one workspace.'
  return <div className={accountStatus ? 'auth-layout account-status-layout' : 'auth-layout'}>
    <aside className="auth-aside">
      <Link className="auth-home" to="/"><Brand /></Link>
      <div className="auth-intro">
        <h2>{tenant ? t(employee ? 'Company workspace' : 'Company administration') : productTitle}</h2>
        <p>{tenant ? t('Manage your company account and access.') : productDetails}</p>
        {!tenant && <ul className="auth-capabilities">
          {[[Warehouse, 'Warehouses'], [Boxes, 'Inventory'], [ClipboardList, 'Purchase orders']].map(([Icon, label]) =>
            <li key={label}><Icon size={16} aria-hidden="true" />{t(label)}</li>)}
        </ul>}
      </div>
    </aside>
    <main className="auth-main">
      <div className="auth-header"><Link className="auth-mobile-brand" to="/"><Brand /></Link><PreferencesControls /></div>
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
    <span className="auth-icon" aria-hidden="true"><LockKeyhole size={23} /></span>
    <h1>{t('Sign in to STOCKMIND')}</h1>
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
    <span className="auth-icon" aria-hidden="true">{submitted ? <CircleCheck size={23} /> : <Building2 size={23} />}</span>
    {submitted
      ? <><h1>{t('Registration submitted')}</h1><p className="muted">{t('Your company is awaiting approval. You can sign in to check its status.')}</p>
        <LinkButton to="/login">{t('Go to sign in')}<ArrowRight size={16} className="directional" /></LinkButton></>
      : <><h1>{t('Register a company')}</h1><p className="muted">{t('Submit your company and administrator details for approval.')}</p>
        <form className="stack" onSubmit={submit}>
          <fieldset><legend>{t('Company details')}</legend><div className="form-grid">
            <InputField label="Company name" name="company.name" autoComplete="section-company organization" required maxLength={255} error={action.error?.fields['company.name']} />
            <InputField label="Company email" name="company.email" autoComplete="section-company email" type="email" required dir="ltr" maxLength={255} error={action.error?.fields['company.email']} />
            <InputField label="Company phone" name="company.phone" autoComplete="section-company tel" type="tel" required dir="ltr" maxLength={255} error={action.error?.fields['company.phone']} />
            <InputField label="Address" name="company.address" maxLength={255} error={action.error?.fields['company.address']} />
          </div></fieldset>
          <fieldset><legend>{t('Administrator details')}</legend><div className="form-grid">
            <InputField label="Full name" name="admin.name" autoComplete="section-admin name" required maxLength={255} error={action.error?.fields['admin.name']} />
            <InputField label="Email address" name="admin.email" autoComplete="section-admin email" type="email" required dir="ltr" maxLength={255} error={action.error?.fields['admin.email']} />
            <InputField label="Phone" name="admin.phone" autoComplete="section-admin tel" type="tel" dir="ltr" maxLength={255} error={action.error?.fields['admin.phone']} />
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
  const { user, phase, isPlatform, logout, companyStatus, access } = useAuth()
  const action = useAction()
  const navigate = useNavigate()
  if (phase === 'loading' || phase === 'error') return <SessionState />
  if (!forbidden && !user && phase !== 'forbidden') return <Navigate to="/login" replace />
  if (!forbidden && isPlatform) return <Navigate to="/platform/dashboard" replace />
  const denied = forbidden || !user
  const isTenant = !denied && !isPlatform
  const isCompany = isTenant && access?.role === 'company_admin'
  const status = isTenant ? access : null
  const forced = user?.must_change_password || status?.must_change_password
  const showPasswordChange = forced && !denied
  const showWorkspace = status?.operations_allowed === true && !forced
  const showAccountLinks = isCompany && !forced && !companyStatus.loading
  const destination = companyDestination(status)
  const reason = denied ? 'This account cannot access the requested area.'
    : forced ? 'Change your temporary password to continue.'
    : status?.operations_allowed ? 'Company operations are available.'
    : status ? companyReasons[status.company_status] ?? subscriptionReasons[status.subscription_state] ?? 'Company operations are unavailable.'
    : 'Company operations are unavailable.'

  return <PublicShell tenant={!denied} accountStatus><div className="auth-form account-status-panel">
    <header className="account-status-heading">
      <h1>{t(denied ? 'Access denied' : 'Company account status')}</h1>
      {reason && <p>{t(reason)}</p>}
    </header>
    {user?.company && !denied && <dl className="card account-status-summary">
      <div><dt>{t('Company name')}</dt><dd><bdi>{user.company.name}</bdi></dd></div>
      <div><dt>{t('Company status')}</dt><dd><Badge value={status?.company_status ?? user.company.status} /></dd></div>
    </dl>}
    {isTenant && companyStatus.loading && <Loading compact />}
    {isTenant && <ActionError error={companyStatus.error} />}
    {status && <Card title="Subscription" className="account-status-subscription"
      actions={<Badge value={status.subscription_state === 'none' ? 'No subscription' : status.subscription_state} />}>
      {status.subscription && <dl className="account-status-dates">
        {[
          ['Starts at', status.subscription.starts_at],
          ['Expires at', status.subscription.expires_at],
        ].map(([label, value]) => <div key={label}>
          <dt>{t(label)}</dt>
          <dd>{value ? <time dateTime={value}>{date(value)}</time> : date(value)}</dd>
        </div>)}
      </dl>}
    </Card>}
    {(showPasswordChange || showWorkspace || showAccountLinks) && <nav className="account-status-navigation" aria-label={t('Company navigation')}>
      {showPasswordChange && <LinkButton to="/change-password"><LockKeyhole size={16} aria-hidden="true" />{t('Change password')}</LinkButton>}
      {showWorkspace && <LinkButton to={destination}>{t(destination === '/company/dashboard' ? 'Go to Dashboard' : 'Go to workspace')}<ArrowRight size={16} className="directional" aria-hidden="true" /></LinkButton>}
      {showAccountLinks && <div className="account-status-links">
        {canVisitCompanyArea(access, 'subscription') && <LinkButton variant="secondary" to="/company/subscription"><CreditCard size={16} aria-hidden="true" />{t('Subscription')}</LinkButton>}
        {canVisitCompanyArea(access, 'payments') && <LinkButton variant="secondary" to="/company/payments"><Receipt size={16} aria-hidden="true" />{t('Payments')}</LinkButton>}
        {canVisitCompanyArea(access, 'notifications') && <LinkButton variant="secondary" to="/company/notifications"><Bell size={16} aria-hidden="true" />{t('Notifications')}</LinkButton>}
        {canVisitCompanyArea(access, 'profile') && <LinkButton variant="secondary" to="/company/profile"><UserRound size={16} aria-hidden="true" />{t('Profile')}</LinkButton>}
      </div>}
    </nav>}
    <div className="account-status-utilities">
      {isTenant && <Button variant="ghost" disabled={companyStatus.loading} onClick={companyStatus.refresh}>
        <RefreshCw size={16} aria-hidden="true" />{t('Refresh status')}
      </Button>}
      {(user || phase === 'forbidden')
        ? <Button variant="secondary" busy={action.busy} onClick={() => void action.run(logout, () => navigate('/login', { replace: true }))}>
          {!action.busy && <LogOut size={16} className="directional" aria-hidden="true" />}{t('Sign out')}
        </Button>
        : <LinkButton to="/login">{t('Back to sign in')}</LinkButton>}
    </div>
    <ActionError error={action.error} />
  </div></PublicShell>
}

export function NotFoundPage() {
  const { t } = useLocale()
  return <PublicShell><div className="auth-form"><h1>{t('Page not found')}</h1>
    <p className="muted">{t('The requested page does not exist.')}</p>
    <LinkButton to="/">{t('Go to home')}</LinkButton></div></PublicShell>
}
