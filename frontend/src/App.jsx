import { lazy, Suspense } from 'react'
import { Navigate, Route, Routes, useParams } from 'react-router'
import { AuthProvider } from './context/AuthProvider'
import { Preferences } from './context/Preferences'
import { PlatformLayout } from './layouts/PlatformLayout'
import { AccountStatusPage, GuestRoute, LoginPage, NotFoundPage, PlatformRoute, RegistrationPage } from './pages/auth/AuthPages'
import { Loading } from './components/ui'
import { RouteLoadBoundary } from './components/RouteLoadBoundary'
import { CompanyRoute } from './pages/auth/CompanyAccess'
import { ChangePasswordPage } from './pages/auth/ChangePassword'

const PlansList = lazy(() => import('./pages/platform/Plans').then(module => ({ default: module.PlansList })))
const PlanEditor = lazy(() => import('./pages/platform/Plans').then(module => ({ default: module.PlanEditor })))
const NotificationsPage = lazy(() => import('./pages/platform/Notifications'))
const Dashboard = lazy(() => import('./pages/platform/Dashboard'))
const CompaniesList = lazy(() => import('./pages/platform/Directory').then(module => ({ default: module.CompaniesList })))
const CompanyDetails = lazy(() => import('./pages/platform/Directory').then(module => ({ default: module.CompanyDetails })))
const UsersList = lazy(() => import('./pages/platform/Directory').then(module => ({ default: module.UsersList })))
const UserDetails = lazy(() => import('./pages/platform/Directory').then(module => ({ default: module.UserDetails })))
const SubscriptionsList = lazy(() => import('./pages/platform/Subscriptions').then(module => ({ default: module.SubscriptionsList })))
const SubscriptionDetails = lazy(() => import('./pages/platform/Subscriptions').then(module => ({ default: module.SubscriptionDetails })))
const SubscriptionEditor = lazy(() => import('./pages/platform/Subscriptions').then(module => ({ default: module.SubscriptionEditor })))
const ProfilePage = lazy(() => import('./pages/platform/Profile'))
const PaymentsList = lazy(() => import('./pages/platform/Payments').then(module => ({ default: module.PaymentsList })))
const PaymentDetails = lazy(() => import('./pages/platform/Payments').then(module => ({ default: module.PaymentDetails })))
const CompanyWorkspace = lazy(() => import('./pages/company/CompanyWorkspace'))
const LandingPage = lazy(() => import('./pages/landing/LandingPage'))

function RecordPage({ page: Page }) {
  const { id } = useParams()
  return <Page key={id} />
}

export default function App() {
  return <Preferences><AuthProvider>
    <Routes>
      <Route path="/" element={<RouteLoadBoundary fullPage><LandingPage /></RouteLoadBoundary>} />
      <Route element={<GuestRoute />}>
        <Route path="/login" element={<LoginPage />} />
        <Route path="/register-company" element={<RegistrationPage />} />
      </Route>
      <Route path="/account-status" element={<AccountStatusPage />} />
      <Route path="/change-password" element={<ChangePasswordPage />} />
      <Route path="/forbidden" element={<AccountStatusPage forbidden />} />
      <Route element={<CompanyRoute />}>
        <Route path="/company/*" element={<RouteLoadBoundary fullPage><CompanyWorkspace /></RouteLoadBoundary>} />
      </Route>
      <Route element={<PlatformRoute />}>
        <Route path="/platform" element={<PlatformLayout />}>
          <Route index element={<Navigate to="dashboard" replace />} />
          <Route path="dashboard" element={<Suspense fallback={<Loading />}><Dashboard /></Suspense>} />
          <Route path="companies" element={<CompaniesList />} />
          <Route path="companies/:id" element={<RecordPage page={CompanyDetails} />} />
          <Route path="users" element={<UsersList />} />
          <Route path="users/:id" element={<RecordPage page={UserDetails} />} />
          <Route path="plans" element={<RouteLoadBoundary><PlansList /></RouteLoadBoundary>} />
          <Route path="plans/new" element={<RouteLoadBoundary><PlanEditor /></RouteLoadBoundary>} />
          <Route path="plans/:id/edit" element={<RouteLoadBoundary><RecordPage page={PlanEditor} /></RouteLoadBoundary>} />
          <Route path="subscriptions" element={<SubscriptionsList />} />
          <Route path="subscriptions/new" element={<SubscriptionEditor />} />
          <Route path="subscriptions/:id" element={<RecordPage page={SubscriptionDetails} />} />
          <Route path="subscriptions/:id/renew" element={<RecordPage page={SubscriptionEditor} />} />
          <Route path="payments" element={<Suspense fallback={<Loading />}><PaymentsList /></Suspense>} />
          <Route path="payments/:id" element={<Suspense fallback={<Loading />}><RecordPage page={PaymentDetails} /></Suspense>} />
          <Route path="notifications" element={<RouteLoadBoundary><NotificationsPage /></RouteLoadBoundary>} />
          <Route path="profile" element={<Suspense fallback={<Loading />}><ProfilePage /></Suspense>} />
        </Route>
      </Route>
      <Route path="*" element={<NotFoundPage />} />
    </Routes>
  </AuthProvider></Preferences>
}
