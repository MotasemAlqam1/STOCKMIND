import { lazy, Suspense } from 'react'
import { Route, Routes, useParams } from 'react-router'
import { Loading } from '../../components/ui'
import { NotificationInbox } from '../../components/NotificationInbox'
import { CompanyLayout } from '../../layouts/CompanyLayout'
import { notifications } from '../../services/company'
import { NotFoundPage } from '../auth/AuthPages'
import { CompanyOperationalRoute, SessionDestination } from '../auth/CompanyAccess'
import { CompanyProfile, CompanySettings } from './AccountPages'
import { CompanyPaymentDetail, CompanyPayments, CurrentSubscription, SubscriptionDetail, SubscriptionHistory } from './Billing'
import { EmployeeDetails } from './EmployeeDetails'
import { EmployeeForm } from './EmployeeForm'
import { EmployeeList } from './EmployeeList'

const Dashboard = lazy(() => import('./Dashboard'))

function EmployeeRoute() {
  const { id } = useParams()
  return <EmployeeDetails key={id} />
}

export default function CompanyWorkspace() {
  return <Routes>
    <Route element={<CompanyLayout />}>
      <Route index element={<SessionDestination />} />
      <Route element={<CompanyOperationalRoute />}>
        <Route path="dashboard" element={<Suspense fallback={<Loading />}><Dashboard /></Suspense>} />
        <Route path="employees" element={<EmployeeList />} />
        <Route path="employees/new" element={<EmployeeForm />} />
        <Route path="employees/:id" element={<EmployeeRoute />} />
        <Route path="settings" element={<CompanySettings />} />
      </Route>
      <Route path="subscription" element={<CurrentSubscription />} />
      <Route path="subscriptions" element={<SubscriptionHistory />} />
      <Route path="subscriptions/:id" element={<SubscriptionDetail />} />
      <Route path="payments" element={<CompanyPayments />} />
      <Route path="payments/:id" element={<CompanyPaymentDetail />} />
      <Route path="notifications" element={<NotificationInbox notifications={notifications}
        description="Review messages addressed to your company account."
        markAllDescription="This marks all notifications in your company account as read." />} />
      <Route path="profile" element={<CompanyProfile />} />
      <Route path="*" element={<NotFoundPage />} />
    </Route>
  </Routes>
}
