import { Navigate, Outlet } from 'react-router'
import { useAuth } from '../../context/contexts'
import { SessionState } from './SessionState'

export function SessionDestination() {
  const auth = useAuth()
  if (['loading', 'error'].includes(auth.phase)) return <SessionState />
  if (auth.phase === 'forbidden') return <Navigate to="/forbidden" replace />
  if (!auth.user) return <Navigate to="/login" replace />
  if (auth.isPlatform) return <Navigate to="/platform/dashboard" replace />
  if (auth.user.must_change_password || auth.companyStatus.data?.must_change_password) return <Navigate to="/change-password" replace />
  if (auth.user.role === 'company_admin') {
    if (auth.companyStatus.loading) return <SessionState loading />
    return <Navigate to={auth.companyStatus.data?.operations_allowed ? '/company/dashboard' : '/account-status'} replace />
  }
  return <Navigate to="/account-status" replace />
}

export function CompanyRoute() {
  const auth = useAuth()
  if (['loading', 'error'].includes(auth.phase)) return <SessionState />
  if (auth.phase === 'forbidden') return <Navigate to="/forbidden" replace />
  if (!auth.user) return <Navigate to="/login" replace />
  if (auth.isPlatform) return <Navigate to="/platform/dashboard" replace />
  if (auth.user.must_change_password || auth.companyStatus.data?.must_change_password) return <Navigate to="/change-password" replace />
  if (auth.user.role !== 'company_admin') return <Navigate to="/account-status" replace />
  return <Outlet />
}

export function CompanyOperationalRoute() {
  const { companyStatus } = useAuth()
  if (companyStatus.loading) return <SessionState loading />
  if (!companyStatus.data?.operations_allowed) return <Navigate to="/account-status" replace />
  return <Outlet />
}
