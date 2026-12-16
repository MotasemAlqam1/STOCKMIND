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
const InventoryWorkspace = lazy(() => import('./inventory/InventoryWorkspace'))
const IntelligenceWorkspace = lazy(() => import('./intelligence/IntelligenceWorkspace'))
const AssistantWorkspace = lazy(() => import('./assistant/AssistantWorkspace'))
const ProcurementWorkspace = lazy(() => import('./procurement/ProcurementWorkspace'))
const CategoryPage = lazy(() => import('./operations/CategoryPage'))
const warehousePages = () => import('./operations/WarehousePages')
const partPages = () => import('./operations/PartPages')
const supplierPages = () => import('./operations/SupplierPages')
const WarehouseList = lazy(() => warehousePages().then(module => ({ default: module.WarehouseList })))
const WarehouseForm = lazy(() => warehousePages().then(module => ({ default: module.WarehouseForm })))
const WarehouseDetails = lazy(() => warehousePages().then(module => ({ default: module.WarehouseDetails })))
const FloorDetails = lazy(() => warehousePages().then(module => ({ default: module.FloorDetails })))
const PartList = lazy(() => partPages().then(module => ({ default: module.PartList })))
const PartForm = lazy(() => partPages().then(module => ({ default: module.PartForm })))
const PartDetails = lazy(() => partPages().then(module => ({ default: module.PartDetails })))
const SupplierList = lazy(() => supplierPages().then(module => ({ default: module.SupplierList })))
const SupplierForm = lazy(() => supplierPages().then(module => ({ default: module.SupplierForm })))
const SupplierDetails = lazy(() => supplierPages().then(module => ({ default: module.SupplierDetails })))

function OperationsRoute({ page: Page, ...props }) {
  const { warehouse, floor, part, supplier } = useParams()
  return <Suspense fallback={<Loading />}><Page key={[warehouse, floor, part, supplier].join('/')} {...props} /></Suspense>
}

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
        <Route path="warehouses" element={<OperationsRoute page={WarehouseList} />} />
        <Route path="warehouses/new" element={<OperationsRoute page={WarehouseForm} />} />
        <Route path="warehouses/:warehouse" element={<OperationsRoute page={WarehouseDetails} />} />
        <Route path="warehouses/:warehouse/edit" element={<OperationsRoute page={WarehouseForm} />} />
        <Route path="warehouses/:warehouse/floors/:floor" element={<OperationsRoute page={FloorDetails} />} />
        <Route path="categories" element={<OperationsRoute page={CategoryPage} />} />
        <Route path="parts" element={<OperationsRoute page={PartList} />} />
        <Route path="parts/new" element={<OperationsRoute page={PartForm} />} />
        <Route path="parts/:part" element={<OperationsRoute page={PartDetails} />} />
        <Route path="parts/:part/edit" element={<OperationsRoute page={PartForm} />} />
        <Route path="parts/:part/suppliers" element={<OperationsRoute page={PartDetails} showSuppliers />} />
        <Route path="suppliers" element={<OperationsRoute page={SupplierList} />} />
        <Route path="suppliers/new" element={<OperationsRoute page={SupplierForm} />} />
        <Route path="suppliers/:supplier" element={<OperationsRoute page={SupplierDetails} />} />
        <Route path="suppliers/:supplier/edit" element={<OperationsRoute page={SupplierForm} />} />
        <Route path="settings" element={<CompanySettings />} />
        <Route path="inventory/*" element={<Suspense fallback={<Loading />}><InventoryWorkspace /></Suspense>} />
        <Route path="intelligence" element={<Suspense fallback={<Loading />}><IntelligenceWorkspace /></Suspense>} />
        <Route path="ai/:conversation?" element={<Suspense fallback={<Loading />}><AssistantWorkspace /></Suspense>} />
        <Route path="purchase-orders/*" element={<Suspense fallback={<Loading />}><ProcurementWorkspace area="orders" /></Suspense>} />
        <Route path="shipments/*" element={<Suspense fallback={<Loading />}><ProcurementWorkspace area="shipments" /></Suspense>} />
      </Route>
      <Route path="subscription" element={<CurrentSubscription />} />
      <Route path="subscriptions" element={<SubscriptionHistory />} />
      <Route path="subscriptions/:id" element={<SubscriptionDetail />} />
      <Route path="payments" element={<CompanyPayments />} />
      <Route path="payments/:id" element={<CompanyPaymentDetail />} />
      <Route path="notifications" element={<NotificationInbox notifications={notifications} toolbarFilter="read" intelligenceAlerts
        description="Review messages addressed to your company account."
        markAllDescription="This marks all notifications in your company account as read." />} />
      <Route path="profile" element={<CompanyProfile />} />
      <Route path="*" element={<NotFoundPage />} />
    </Route>
  </Routes>
}
