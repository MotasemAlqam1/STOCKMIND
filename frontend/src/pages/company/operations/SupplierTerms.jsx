import { partName } from '../../../utils/partPresentation.mjs'
import { useCallback } from 'react'
import { Link } from 'react-router'
import { Badge } from '../../../components/ui'
import { useLocale } from '../../../context/contexts'
import { parts, supplierParts } from '../../../services/catalog'
import { purchasingFields } from './fields'
import { MetadataRecords } from './MetadataRecords'
import { Identifier, OperationsList, RecordLink } from './OperationsUI'
import { statusColumn } from './listOptions'

const termsSorts = [['id', 'ID'], ['unit_cost', 'Unit cost'], ['lead_time_days', 'Lead time (days)'],
  ['minimum_order_quantity', 'Minimum order quantity'], ['created_at', 'Created at'], ['is_active', 'Status']]
const associateFields = [{ name: 'part_id', label: 'Part', required: true, type: 'picker' }, ...purchasingFields]
const partPicker = { loader: parts.list, get: parts.get }

function Cost({ row }) {
  return <bdi dir="ltr" className="operation-identifier">{row.unit_cost} {row.currency}</bdi>
}

function Eligibility({ row }) {
  const { t } = useLocale()
  return <span>{t(row.is_procurement_eligible ? 'Eligible' : 'Ineligible')}</span>
}

function termsColumns(number) {
  return [
    { label: 'Unit cost', render: row => <Cost row={row} /> },
    { label: 'Lead time (days)', render: row => number(row.lead_time_days) },
    { label: 'Minimum order quantity', render: row => number(row.minimum_order_quantity) },
    statusColumn, { label: 'Procurement eligibility', render: row => <Eligibility row={row} /> },
  ]
}

export function SupplierPartManagement({ supplier, readOnly }) {
  const { t, number, language } = useLocale()
  const list = useCallback((query, signal) => supplierParts.list(supplier.id, query, signal), [supplier.id])
  const get = useCallback((partId, signal) => supplierParts.get(supplier.id, partId, signal), [supplier.id])
  return <MetadataRecords config={{
    title: 'Supplier parts', add: 'Associate part', detail: 'Supplier-part details', edit: 'Edit purchasing terms',
    createLabel: 'Save relationship', fields: purchasingFields, createFields: associateFields,
    reason: 'Deactivation keeps the relationship and previous purchasing terms in history.',
    list, get, readOnly, create: payload => supplierParts.create(supplier.id, payload), duplicate: true,
    update: (partId, payload) => supplierParts.update(supplier.id, partId, payload),
    activate: partId => supplierParts.activate(supplier.id, partId), deactivate: partId => supplierParts.deactivate(supplier.id, partId),
    blockCreate: !supplier.is_active, parentBlocked: row => !supplier.is_active || row.part?.is_active === false,
    notice: !readOnly && !supplier.is_active && 'Activate the supplier before adding or activating relationships.',
    recordNotice: row => !readOnly && (!supplier.is_active || row.part?.is_active === false) ? 'Activate the supplier and part before activating this relationship.' : '',
    pickers: { part_id: partPicker }, sorts: termsSorts,
    subject: row => partName(row.part, language) ?? `#${row.part_id}`,
    columns: open => [
      { label: 'Part', render: row => <button type="button" className="inline-link operation-inline" onClick={() => open(row.part_id)}>
        <bdi>{partName(row.part, language) ?? `#${row.part_id}`}</bdi></button> },
      { label: 'SKU', render: row => <Identifier value={row.part?.sku} /> }, ...termsColumns(number),
    ],
    items: row => [
      ['Supplier', <bdi>{supplier.name}</bdi>], ['Supplier status', <Badge value={supplier.is_active ? 'active' : 'inactive'} />],
      ['Part', row.part ? <Link to={`/company/parts/${row.part_id}`} className="inline-link"><bdi>{partName(row.part, language)}</bdi></Link> : <Identifier value={row.part_id} />],
      ['SKU', <Identifier value={row.part?.sku} />], ['Unit cost', <Cost row={row} />],
      ['Lead time (days)', number(row.lead_time_days)], ['Minimum order quantity', number(row.minimum_order_quantity)],
      ['Procurement eligibility', t(row.is_procurement_eligible ? 'Eligible' : 'Ineligible')],
    ],
  }} />
}

export function PartSupplierLookup({ part }) {
  const { t, number } = useLocale()
  const list = useCallback((query, signal) => parts.suppliers(part.id, query, signal), [part.id])
  return <OperationsList embedded title="Part suppliers" loader={list} sorts={termsSorts}
    actions={<Link to={`/company/parts/${part.id}`} className="inline-link">{t('Hide suppliers')}</Link>}
    columns={[
      { label: 'Supplier', render: row => row.supplier
        ? <RecordLink to={`/company/suppliers/${row.supplier_id}`} record={row.supplier} /> : <Identifier value={row.supplier_id} /> },
      { label: 'Code', render: row => <Identifier value={row.supplier?.code} /> }, ...termsColumns(number),
    ]} />
}
