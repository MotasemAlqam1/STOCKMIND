import { Activity, Bell, Boxes, Building2, ClipboardList, CreditCard, LayoutDashboard, MessageSquare, Package, PackageCheck, ScrollText, Settings, Shapes, ShieldCheck, Truck, Users, Warehouse } from 'lucide-react'
import { useAuth } from '../context/contexts'
import { notifications } from '../services/company'
import { WorkspaceLayout } from './WorkspaceLayout'

const operational = [
  ['dashboard', 'Dashboard', LayoutDashboard, 'Overview'],
  ['inventory', 'Inventory', Boxes, 'Stock management'],
  ['warehouses', 'Warehouses', Warehouse, 'Stock management'],
  ['parts', 'Auto parts', Package, 'Stock management'],
  ['categories', 'Categories', Shapes, 'Stock management'],
  ['purchase-orders', 'Purchase orders', ClipboardList, 'Procurement'],
  ['shipments', 'Shipments', PackageCheck, 'Procurement'],
  ['suppliers', 'Suppliers', Truck, 'Procurement'],
  ['intelligence', 'Inventory Intelligence', Activity, 'Insights'],
  ['ai', 'AI assistant', MessageSquare, 'Insights'],
  ['employees', 'Employees', Users, 'Management'],
  ['settings', 'Company settings', Building2, 'Management'],
]
const account = [
  ['subscription', 'Subscription', ScrollText, 'Account'],
  ['payments', 'Payments', CreditCard, 'Account'],
  ['notifications', 'Notifications', Bell, 'Account'],
  ['profile', 'Profile', Settings, 'Account'],
  ['/account-status', 'Account status', ShieldCheck, 'Account'],
]

export function CompanyLayout() {
  const { user, companyStatus } = useAuth()
  const allowed = companyStatus.data?.operations_allowed
  return <WorkspaceLayout key={user.id} base="/company" label="Company administration" navLabel="Company navigation"
    home={allowed ? '/company/dashboard' : '/account-status'}
    notifications={notifications} sections={allowed ? [...operational, ...account] : account} />
}
