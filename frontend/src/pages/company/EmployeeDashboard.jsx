import { Bell, Boxes, Package, Warehouse } from 'lucide-react'
import { Navigate } from 'react-router'
import { Card, DataTable, Empty, LinkButton, MetricCard, PageHeader, ResourceState } from '../../components/ui'
import { useAuth, useLocale } from '../../context/contexts'
import { canOpenStockForm, canOperate, canVisitCompanyArea, companyDestination } from '../../context/workspaceAccess.mjs'
import { useResource } from '../../hooks/useResource'
import { inventory } from '../../services/inventory'

function WarehouseScope({ warehouses }) {
  if (warehouses === null) return null
  return <Card title="Assigned warehouses">
    {warehouses.length ? <DataTable rows={warehouses} columns={[
      { label: 'Name', render: row => <bdi>{row.name}</bdi> },
      { label: 'Code', render: row => <bdi dir="ltr">{row.code}</bdi> },
    ]} /> : <Empty title="No assigned warehouses" detail="Your company administrator can assign a warehouse to your account." />}
  </Card>
}

export function EmployeeDashboard() {
  const { access } = useAuth()
  const { t } = useLocale()
  const summary = useResource(inventory.summary, '', canOperate(access, 'company.inventory.view') && access.warehouses?.length !== 0)
  const shortcuts = access.role === 'purchasing_officer'
    ? ['purchase-orders', 'suppliers'] : ['shipments', 'inventory']
  const actions = [
    ...(access.role === 'warehouse_employee' ? [
      ['inventory/stock/receipt', 'Stock receipt', canOpenStockForm(access, 'receipt')],
      ['inventory/stock/issue', 'Stock issue', canOpenStockForm(access, 'issue')],
    ] : []),
    ...shortcuts.map(area => [area, {
      'purchase-orders': 'Purchase orders', suppliers: 'Suppliers', shipments: 'Shipments', inventory: 'Inventory',
    }[area], canVisitCompanyArea(access, area)]),
  ].filter(([, , allowed]) => allowed).slice(0, 2)
  return <div className="stack page-stack company-dashboard">
    <PageHeader title="Dashboard" description="Review your assigned warehouses and available stock."
      actions={<>
        {actions.map(([area, label], index) => <LinkButton key={area} to={'/company/' + area}
          variant={index ? 'secondary' : 'primary'}>{t(label)}</LinkButton>)}
        {canVisitCompanyArea(access, 'notifications') && <LinkButton to="/company/notifications" variant="secondary"><Bell size={16} />{t('Notifications')}</LinkButton>}
      </>} />
    <div className="stat-grid employee-metrics">
      {access.warehouses !== null && <MetricCard label="Assigned warehouses" value={access.warehouses.length} icon={Warehouse} tone="violet" />}
      <ResourceState resource={summary}>{data => <>
        <MetricCard label="Units on hand" value={BigInt(data.units_on_hand)} icon={Boxes} tone="green" />
        <MetricCard label="Distinct parts" value={BigInt(data.distinct_part_count)} icon={Package} tone="blue" />
      </>}</ResourceState>
    </div>
    <WarehouseScope warehouses={access.warehouses} />
    {access.warehouses === null && !canOperate(access, 'company.inventory.view') && <Card><Empty title="No operational data available"
      detail="Contact your company administrator about your workspace access." /></Card>}
  </div>
}

export function EmployeeWorkspaceAccess() {
  const { access } = useAuth()
  const { t } = useLocale()
  const destination = companyDestination(access)
  if (destination !== '/company/access') return <Navigate to={destination} replace />
  return <div className="stack page-stack">
    <PageHeader title="Company workspace" />
    <Card><Empty title="No operational pages available" detail="Contact your company administrator about your workspace access."
      action={<LinkButton to="/account-status">{t('Account status')}</LinkButton>}
      /></Card>
  </div>
}
