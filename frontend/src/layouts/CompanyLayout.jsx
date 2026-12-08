import { Bell, Boxes, Building2, CreditCard, LayoutDashboard, Package, ScrollText, Settings, Shapes, ShieldCheck, Truck, Users, Warehouse } from 'lucide-react'
import { useAuth } from '../context/contexts'
import { notifications } from '../services/company'
import { WorkspaceLayout } from './WorkspaceLayout'

const operational = [
  ['dashboard', 'Dashboard', LayoutDashboard],
  ['employees', 'Employees', Users],
  ['warehouses', 'Warehouses', Warehouse],
  ['categories', 'Categories', Shapes],
  ['parts', 'Auto parts', Package],
  ['suppliers', 'Suppliers', Truck],
  ['inventory', 'Inventory', Boxes],
  ['settings', 'Company settings', Building2],
]
const account = [
  ['subscription', 'Subscription', ScrollText],
  ['payments', 'Payments', CreditCard],
  ['notifications', 'Notifications', Bell],
  ['profile', 'Profile', Settings],
  ['/account-status', 'Account status', ShieldCheck],
]

export function CompanyLayout() {
  const { user, companyStatus } = useAuth()
  const allowed = companyStatus.data?.operations_allowed
  return <WorkspaceLayout key={user.id} base="/company" label="Company administration" navLabel="Company navigation"
    companyName={user.company?.name} area="Company" home={allowed ? '/company/dashboard' : '/account-status'}
    notifications={notifications} sections={allowed ? [...operational, ...account] : account} />
}
