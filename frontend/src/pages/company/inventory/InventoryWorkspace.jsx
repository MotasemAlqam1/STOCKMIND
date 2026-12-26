import { partName } from '../../../utils/partPresentation.mjs'
import { shelfLabel } from '../../../utils/locationPresentation.mjs'
import { Link, Route, Routes, useLocation, useParams, useSearchParams } from 'react-router'
import { ListPage } from '../../../components/ListPage'
import { Card, Details, LinkButton, PageHeader, ResourceState } from '../../../components/ui'
import { recordFilter } from '../operations/recordFilter'
import { canOperate, canAccessWarehouse, canOpenStockForm } from '../../../context/workspaceAccess.mjs'
import { CompanyAccessDenied } from '../../auth/CompanyAccess'
import { useAuth, useLocale } from '../../../context/contexts'
import { useResource } from '../../../hooks/useResource'
import { balanceFilters, inventory } from '../../../services/inventory'
import { Identifier } from '../operations/OperationsUI'
import { base, movementTypes, operations, reasons } from './stockOptions'
import { StockForm } from './StockForm'
import { stockStorageKey } from './pendingStock'

function MovementAmount({ row }) {
  const { number, t } = useLocale()
  const transfer = row.movement_type === 'transfer'
  const out = ['issue', 'adjustment_out'].includes(row.movement_type)
  return <bdi dir="ltr" className={'movement-amount ' + (transfer ? 'neutral' : out ? 'deduct' : 'receive')}
    title={transfer ? t('Total stock stays the same.') : undefined}>
    {transfer ? '⇄' : out ? '−' : '+'} {number(row.quantity)}
  </bdi>
}

const scope = ['warehouse_id', 'shelf_id', 'part_id'].map(recordFilter)
const filters = [...scope, { key: 'include_zero', label: 'Zero balances', options: [{ value: '1', label: 'Include zero balances' }] }]
const historyFilters = [...scope, { key: 'movement_type', label: 'Movement type', options: Object.entries(movementTypes).map(([value, label]) => ({ value, label })) },
  { key: 'since', label: 'From (UTC)', type: 'datetime-local' },
  { key: 'until', label: 'Before (UTC)', type: 'datetime-local' }]

function ShelfLabel({ shelf }) {
  const { number } = useLocale()
  return shelf ? <bdi>{shelfLabel(shelf, number)}</bdi> : '—'
}

function PartLabel({ part }) {
  const { language } = useLocale()
  return <span className="cell-stack"><bdi>{partName(part, language)}</bdi><span className="inventory-part-id"><Identifier value={part.sku} /></span></span>
}

function InventorySummary() {
  const { number } = useLocale()
  const [params] = useSearchParams()
  const query = new URLSearchParams([...params].filter(([name, value]) => balanceFilters.includes(name) && value))
  const resource = useResource(inventory.summary, query.toString())
  return <Card title="Stock summary" className="inventory-summary">
    <ResourceState resource={resource} compact>{summary => <Details items={[
      ['Units on hand', number(BigInt(summary.units_on_hand))], ['Balance rows', number(BigInt(summary.balance_count))],
      ['Positive balances', number(BigInt(summary.positive_balance_count))], ['Distinct parts', number(BigInt(summary.distinct_part_count))],
    ]} />}</ResourceState>
  </Card>
}

function useScopedFilters(filters) {
  const { access } = useAuth()
  return filters.filter(({ key }) => {
    if (key === 'warehouse_id' || key === 'shelf_id') return canOperate(access, 'company.warehouses.view')
    return key !== 'part_id' || canOperate(access, 'company.parts.view')
  })
}

function Balances() {
  const { access } = useAuth()
  const scopedFilters = useScopedFilters(filters)
  const { t, number } = useLocale()
  return <ListPage title="Inventory" toolbarFilter="warehouse_id" loader={inventory.list} filters={scopedFilters} feedback={<InventorySummary />}
    defaultSort="id" defaultDirection="asc" sorts={[[ 'id', 'ID'], ['quantity', 'Quantity'], ['updated_at', 'Updated at']]}
    actions={<><LinkButton to={base + '/movements'} variant="secondary">{t('Movement history')}</LinkButton>
      {Object.entries(operations).filter(([key]) => canOpenStockForm(access, key)).map(([key, label]) => <LinkButton key={key} to={base + '/stock/' + key}
        variant={key === 'receipt' ? 'primary' : 'secondary'}>{t(label)}</LinkButton>)}</>}
    columns={[
      { label: 'Part', wide: true, render: row => <Link to={base + '/' + row.id} className="inline-link"><PartLabel part={row.part} /></Link> },
      { label: 'Shelf', wide: true, render: row => <ShelfLabel shelf={row.shelf} /> },
      { label: 'Units on hand', align: 'end', render: row => number(row.quantity) },
    ]} />
}

function BalanceDetails() {
  const { id } = useParams()
  const { t, number, date } = useLocale()
  const resource = useResource(inventory.get, id)
  return <div className="stack page-stack">
    <PageHeader title="Balance details" back={base} />
    <ResourceState resource={resource}>{row => <Card title="Stock balance">
      <Details items={[
        ['Part', <PartLabel part={row.part} />], ['Shelf', <ShelfLabel shelf={row.shelf} />],
        ['Units on hand', number(row.quantity)], ['Updated at', date(row.updated_at, true)],
      ]} />
      <div className="company-card-body"><LinkButton variant="secondary" to={base + '/movements?part_id=' + row.part_id + '&shelf_id=' + row.shelf_id}>{t('Movement history')}</LinkButton></div>
    </Card>}</ResourceState>
  </div>
}

function History() {
  const scopedFilters = useScopedFilters(historyFilters)
  const { t, date } = useLocale()
  return <ListPage className="movement-list" title="Movement history" toolbarFilter="movement_type" dateMode="timestamp" emptyTitle="No stock movements yet" loader={inventory.movements} filters={scopedFilters}
    defaultSort="occurred_at" sorts={[[ 'occurred_at', 'Occurred at'], ['id', 'ID']]}
    actions={<LinkButton variant="secondary" to={base}>{t('Inventory')}</LinkButton>}
    columns={[
      { label: 'Movement type', render: row => <Link className="inline-link" to={base + '/movements/' + row.id}>{t(movementTypes[row.movement_type])} <Identifier value={'#' + row.id} /></Link> },
      { label: 'Part', wide: true, render: row => <PartLabel part={row.part} /> },
      { label: 'Source shelf', wide: true, render: row => <ShelfLabel shelf={row.from_shelf} /> },
      { label: 'Destination shelf', wide: true, render: row => <ShelfLabel shelf={row.to_shelf} /> },
      { label: 'Quantity', align: 'end', render: row => <MovementAmount row={row} /> },
      { label: 'Actor ID', render: row => <Identifier value={'#' + row.performed_by} /> },
      { label: 'Occurred at', render: row => date(row.occurred_at, true) },
    ]} />
}

function MovementDetails() {
  const { movement } = useParams()
  const { state } = useLocation()
  const { t, number, date } = useLocale()
  const resource = useResource(inventory.movement, movement)
  return <div className="stack page-stack">
    <PageHeader title="Movement details" back={base + '/movements'}
      actions={<LinkButton to={base} variant="secondary">{t('Inventory')}</LinkButton>} />
    {state?.saved && <p role="status" className="notice notice-success">{t(state.replay ? 'Confirmed the original stock movement.' : 'Stock movement recorded.')}</p>}
    <ResourceState resource={resource}>{row => <Card title={movementTypes[row.movement_type]}>
      <Details items={[
        ['Movement ID', <Identifier value={row.id} />], ['Part', <PartLabel part={row.part} />],
        ['Source shelf', <ShelfLabel shelf={row.from_shelf} />], ['Destination shelf', <ShelfLabel shelf={row.to_shelf} />],
        ['Source before', number(row.source_quantity_before)], ['Source after', number(row.source_quantity_after)],
        ['Destination before', number(row.destination_quantity_before)], ['Destination after', number(row.destination_quantity_after)],
        ['Quantity', number(row.quantity)], ['Issue reason', row.issue_reason && t(reasons[row.issue_reason])],
        ['Notes', row.notes], ['Actor ID', <Identifier value={row.performed_by} />], ['Occurred at', date(row.occurred_at, true)],
      ]} />
    </Card>}</ResourceState>
  </div>
}

function OperationRoute() {
  const { operation } = useParams()
  const { user, access } = useAuth()
  const storageKey = stockStorageKey(user, operation)
  return canOpenStockForm(access, operation)
    ? <StockForm key={storageKey ?? operation} operation={operation} storageKey={storageKey} />
    : <CompanyAccessDenied />
}

export default function InventoryWorkspace() {
  const { access } = useAuth()
  const [params] = useSearchParams()
  const warehouse = params.get('warehouse_id')
  if (warehouse && access.warehouses && access.role !== 'company_admin' && !canAccessWarehouse(access, warehouse)) return <CompanyAccessDenied />
  return <Routes>
    <Route index element={<Balances />} />
    <Route path=":id" element={<BalanceDetails />} />
    <Route path="stock/:operation" element={<OperationRoute />} />
    <Route path="movements" element={<History />} />
    <Route path="movements/:movement" element={<MovementDetails />} />
  </Routes>
}
