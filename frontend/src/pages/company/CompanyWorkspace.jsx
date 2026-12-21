import { lazy, Suspense } from 'react'
import { Route, Routes, useParams } from 'react-router'
import { Loading } from '../../components/ui'
import { NotificationInbox } from '../../components/NotificationInbox'
import { CompanyLayout } from '../../layouts/CompanyLayout'
import { notifications } from '../../services/company'
import { NotFoundPage } from '../auth/AuthPages'
import { CompanyAccessDenied, CompanyAreaRoute, CompanyOperationalRoute, CompanyPermissionRoute, SessionDestination } from '../auth/CompanyAccess'
import { useAuth } from '../../context/contexts'
import { canAccessWarehouse } from '../../context/workspaceAccess.mjs'
import { EmployeeDashboard, EmployeeWorkspaceAccess } from './EmployeeDashboard'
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
  const { access } = useAuth()
  if (warehouse && access.role !== 'company_admin' && !canAccessWarehouse(access, warehouse)) return <CompanyAccessDenied />
  return <Suspense fallback={<Loading />}><Page key={[warehouse, floor, part, supplier].join('/')} {...props} /></Suspense>
}

function EmployeeRoute() {
  const { id } = useParams()
  return <EmployeeDetails key={id} />
}

function CompanyDashboard() {
  const { access } = useAuth()
  return access.role === 'company_admin' ? <Suspense fallback={<Loading />}><Dashboard /></Suspense> : <EmployeeDashboard />
}

export default function CompanyWorkspace() {
  return <Routes>
    <Route element={<CompanyLayout />}>
      <Route index element={<SessionDestination />} />
      <Route element={<CompanyOperationalRoute />}>
        <Route path="dashboard" element={<CompanyAreaRoute area="dashboard"><CompanyDashboard /></CompanyAreaRoute>} />
        <Route path="access" element={<CompanyAreaRoute area="access"><EmployeeWorkspaceAccess /></CompanyAreaRoute>} />
        <Route element={<CompanyAreaRoute area="employees" />}>
          <Route path="employees" element={<EmployeeList />} />
          <Route path="employees/new" element={<CompanyPermissionRoute permissions={['company.employees.manage']} administrator><EmployeeForm /></CompanyPermissionRoute>} />
          <Route path="employees/:id" element={<EmployeeRoute />} />
        </Route>
        <Route element={<CompanyAreaRoute area="warehouses" />}>
          <Route path="warehouses" element={<OperationsRoute page={WarehouseList} />} />
          <Route path="warehouses/new" element={<CompanyPermissionRoute permissions={['company.warehouses.manage']} administrator><OperationsRoute page={WarehouseForm} /></CompanyPermissionRoute>} />
          <Route path="warehouses/:warehouse" element={<OperationsRoute page={WarehouseDetails} />} />
          <Route path="warehouses/:warehouse/edit" element={<CompanyPermissionRoute permissions={['company.warehouses.manage']}><OperationsRoute page={WarehouseForm} /></CompanyPermissionRoute>} />
          <Route path="warehouses/:warehouse/floors/:floor" element={<OperationsRoute page={FloorDetails} />} />
        </Route>
        <Route path="categories" element={<CompanyAreaRoute area="categories"><OperationsRoute page={CategoryPage} /></CompanyAreaRoute>} />
        <Route element={<CompanyAreaRoute area="parts" />}>
          <Route path="parts" element={<OperationsRoute page={PartList} />} />
          <Route path="parts/new" element={<CompanyPermissionRoute permissions={['company.parts.manage']} administrator><OperationsRoute page={PartForm} /></CompanyPermissionRoute>} />
          <Route path="parts/:part" element={<OperationsRoute page={PartDetails} />} />
          <Route path="parts/:part/edit" element={<CompanyPermissionRoute permissions={['company.parts.manage']} administrator><OperationsRoute page={PartForm} /></CompanyPermissionRoute>} />
          <Route path="parts/:part/suppliers" element={<CompanyPermissionRoute permissions={['company.suppliers.view']}><OperationsRoute page={PartDetails} showSuppliers /></CompanyPermissionRoute>} />
        </Route>
        <Route element={<CompanyAreaRoute area="suppliers" />}>
          <Route path="suppliers" element={<OperationsRoute page={SupplierList} />} />
          <Route path="suppliers/new" element={<CompanyPermissionRoute permissions={['company.suppliers.manage']}><OperationsRoute page={SupplierForm} /></CompanyPermissionRoute>} />
          <Route path="suppliers/:supplier" element={<OperationsRoute page={SupplierDetails} />} />
          <Route path="suppliers/:supplier/edit" element={<CompanyPermissionRoute permissions={['company.suppliers.manage']}><OperationsRoute page={SupplierForm} /></CompanyPermissionRoute>} />
        </Route>
        <Route path="settings" element={<CompanyAreaRoute area="settings"><CompanySettings /></CompanyAreaRoute>} />
        <Route path="inventory/*" element={<CompanyAreaRoute area="inventory"><Suspense fallback={<Loading />}><InventoryWorkspace /></Suspense></CompanyAreaRoute>} />
        <Route path="intelligence" element={<CompanyAreaRoute area="intelligence"><Suspense fallback={<Loading />}><IntelligenceWorkspace /></Suspense></CompanyAreaRoute>} />
        <Route path="ai/:conversation?" element={<CompanyAreaRoute area="ai"><Suspense fallback={<Loading />}><AssistantWorkspace /></Suspense></CompanyAreaRoute>} />
        <Route path="purchase-orders/*" element={<CompanyAreaRoute area="purchase-orders"><Suspense fallback={<Loading />}><ProcurementWorkspace area="orders" /></Suspense></CompanyAreaRoute>} />
        <Route path="shipments/*" element={<CompanyAreaRoute area="shipments"><Suspense fallback={<Loading />}><ProcurementWorkspace area="shipments" /></Suspense></CompanyAreaRoute>} />
      </Route>
      <Route element={<CompanyAreaRoute area="subscription" />}>
        <Route path="subscription" element={<CurrentSubscription />} />
        <Route path="subscriptions" element={<SubscriptionHistory />} />
        <Route path="subscriptions/:id" element={<SubscriptionDetail />} />
      </Route>
      <Route element={<CompanyAreaRoute area="payments" />}>
        <Route path="payments" element={<CompanyPayments />} />
        <Route path="payments/:id" element={<CompanyPaymentDetail />} />
      </Route>
      <Route path="notifications" element={<CompanyAreaRoute area="notifications"><CompanyNotifications /></CompanyAreaRoute>} />
      <Route path="profile" element={<CompanyAreaRoute area="profile"><CompanyProfile /></CompanyAreaRoute>} />
      <Route path="*" element={<NotFoundPage />} />
    </Route>
  </Routes>
}

function CompanyNotifications() {
  const { access } = useAuth()
  return <NotificationInbox notifications={notifications} toolbarFilter="read" intelligenceAlerts={access.role === 'company_admin'}
    description="Review messages addressed to your company account."
    markAllDescription="This marks all notifications in your company account as read." />
}
