import { Navigate, Outlet } from 'react-router'
import { useAuth, useLocale } from '../../context/contexts'
import { Card, Empty, LinkButton, PageHeader } from '../../components/ui'
import { canOperate, canVisitCompanyArea, companyDestination, hasPermissions, tenantRoles } from '../../context/workspaceAccess.mjs'
import { SessionState } from './SessionState'

export function SessionDestination() {
  const auth = useAuth()
  if (['loading', 'error'].includes(auth.phase)) return <SessionState />
  if (auth.phase === 'forbidden') return <Navigate to="/forbidden" replace />
  if (!auth.user) return <Navigate to="/login" replace />
  if (auth.isPlatform) return <Navigate to="/platform/dashboard" replace />
  if (auth.user.must_change_password || auth.companyStatus.data?.must_change_password) return <Navigate to="/change-password" replace />
  if (!auth.access || !tenantRoles.includes(auth.access.role)) return <Navigate to="/forbidden" replace />
  return <Navigate to={companyDestination(auth.access)} replace />
}

export function CompanyRoute() {
  const auth = useAuth()
  if (['loading', 'error'].includes(auth.phase)) return <SessionState />
  if (auth.phase === 'forbidden') return <Navigate to="/forbidden" replace />
  if (!auth.user) return <Navigate to="/login" replace />
  if (auth.isPlatform) return <Navigate to="/platform/dashboard" replace />
  if (auth.user.must_change_password || auth.companyStatus.data?.must_change_password) return <Navigate to="/change-password" replace />
  if (!auth.access || !tenantRoles.includes(auth.access.role)) return <Navigate to="/forbidden" replace />
  if (auth.access.role !== 'company_admin' && !auth.access.operations_allowed) return <Navigate to="/account-status" replace />
  return <Outlet />
}

export function CompanyOperationalRoute() {
  const { access } = useAuth()
  if (!access?.operations_allowed) return <Navigate to="/account-status" replace />
  return <Outlet />
}

export function CompanyAccessDenied() {
  const { access } = useAuth()
  const { t } = useLocale()
  return <div className="stack page-stack">
    <PageHeader title="Access denied" />
    <Card><Empty title="This account cannot access the requested area."
      action={<LinkButton to={companyDestination(access)}>{t('Go to workspace')}</LinkButton>} /></Card>
  </div>
}

export function CompanyAreaRoute({ area, children }) {
  const { access } = useAuth()
  if (canVisitCompanyArea(access, area)) return children ?? <Outlet />
  if (area === 'dashboard' && access?.operations_allowed) return <Navigate to={companyDestination(access)} replace />
  return <CompanyAccessDenied />
}

export function CompanyPermissionRoute({ permissions, operational = true, administrator = false, children }) {
  const { access } = useAuth()
  const allowed = access?.must_change_password === false && (!administrator || access.role === 'company_admin')
    && (operational ? canOperate(access, ...permissions) : hasPermissions(access, ...permissions))
  return allowed ? children ?? <Outlet /> : <CompanyAccessDenied />
}
