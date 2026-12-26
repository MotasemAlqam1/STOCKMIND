import { Activity, Bell, Boxes, Building2, ClipboardList, CreditCard, LayoutDashboard, MessageSquare, PackageCheck, ScrollText, Settings, Shapes, ShieldCheck, Truck, Users } from 'lucide-react'
import { Inbound, Outbound, Rack, Rotor } from '../components/PartsIcons'
import { useAuth } from '../context/contexts'
import { canOpenStockForm, canVisitCompanyArea, companyDestination } from '../context/workspaceAccess.mjs'
import { notifications } from '../services/company'
import { WorkspaceLayout } from './WorkspaceLayout'

const operational = [
  ['dashboard', 'Dashboard', LayoutDashboard, 'Overview'],
  ['inventory', 'Inventory', Boxes, 'Stock management'],
  ['inventory/stock/receipt', 'Stock receipt', Inbound, 'Stock management'],
  ['inventory/stock/issue', 'Stock issue', Outbound, 'Stock management'],
  ['warehouses', 'Warehouses', Rack, 'Stock management'],
  ['parts', 'Auto parts', Rotor, 'Stock management'],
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
  const { user, access } = useAuth()
  const administrator = access.role === 'company_admin'
  const sections = [...operational, ...account].filter(([area]) => {
    if (area.startsWith('inventory/stock/')) {
      return access.role === 'warehouse_employee' && canOpenStockForm(access, area.split('/').at(-1))
    }
    return area === '/account-status' || canVisitCompanyArea(access, area)
  })
  const scopeKey = JSON.stringify([user.id, access.company_id, access.role, access.operations_allowed, access.permissions, access.entitlements,
    access.warehouses?.map(warehouse => warehouse.id) ?? null])
  return <WorkspaceLayout key={scopeKey} base="/company" label={administrator ? 'Company administration' : 'Company workspace'} navLabel="Company navigation"
    home={companyDestination(access)} profilePath={administrator ? '/company/profile' : '/change-password'}
    profileLabel={administrator ? 'Profile' : 'Change password'}
    notifications={canVisitCompanyArea(access, 'notifications') ? notifications : null} sections={sections} />
}
