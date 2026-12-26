import { Timeline } from './Timeline'
import { documentNumber, orderPreview } from '../../../utils/workflow.mjs'
import { recordFilter } from '../operations/recordFilter'
import { partName } from '../../../utils/partPresentation.mjs'
import { useCallback, useState } from 'react'
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router'
import { ListPage } from '../../../components/ListPage'
import { CompanyAccessDenied } from '../../auth/CompanyAccess'
import { Badge, Button, Card, DataTable, Details, Feedback, InputField, LinkButton, PageHeader, ResourceState, Submit, TextareaField } from '../../../components/ui'
import { canAccessWarehouse, canOpenPurchaseOrderForm, canOperate, canReceiveShipment, canUsePurchaseRecommendation, canVisitCompanyArea, purchaseOrderTransitions } from '../../../context/workspaceAccess.mjs'
import { useAuth, useLocale } from '../../../context/contexts'
import { useAction } from '../../../hooks/useAction'
import { useResource } from '../../../hooks/useResource'
import { suppliers, supplierParts } from '../../../services/catalog'
import { intelligenceId } from '../../../services/intelligence'
import { purchaseOrders } from '../../../services/procurement'
import { warehouses } from '../../../services/warehouses'
import { RecordPicker } from '../operations/RecordPicker'
import { Money, MutationDialog, Reference, ReviewError } from './ProcurementUI'
import { maxQuantity, numberFormat, orderBase, orderStates, queryId, shipmentBase, validQuantity } from './options'

const transitions = {
  submit: ['Submit for approval', 'Submit the current order for approval?'],
  approve: ['Approve order', 'Approve the reviewed items and historical prices?'],
  reject: ['Reject order', 'Reject this purchase order?', 'rejection_reason', 'Rejection reason'],
  'mark-ordered': ['Mark ordered', 'Release this order for shipment receiving?'],
  cancel: ['Cancel order', 'Cancel the outstanding order quantities?', 'cancellation_reason', 'Cancellation reason'],
}

export function OrderList() {
  const { access } = useAuth()
  const canCreate = canOpenPurchaseOrderForm(access)
  const { t, date } = useLocale()
  const [params] = useSearchParams()
  const warehouse = params.get('warehouse_id')
  if (warehouse && access.role !== 'company_admin' && access.warehouses && !canAccessWarehouse(access, warehouse)) return <CompanyAccessDenied />
  return <ListPage toolbarFilter="status" className="procurement-table" title="Purchase orders" emptyTitle="No purchase orders yet" loader={purchaseOrders.list} defaultSort="id" searchMinimum={2}
    actions={canCreate && <LinkButton to={orderBase + '/new'}>{t('New purchase order')}</LinkButton>}
    filters={[{ key: 'search' }, { key: 'status', label: 'Status', options: orderStates },
      ...(access.role === 'company_admin' ? [recordFilter('warehouse_id')]
        : access.warehouses ? [{ key: 'warehouse_id', label: 'Warehouse', options: access.warehouses.map(row => ({ value: row.id, label: row.name })) }] : []),
      ...(canOperate(access, 'company.suppliers.view') ? [recordFilter('supplier_id')] : []),
      { key: 'order_number', label: 'Order number', type: 'text', maxLength: 64 }]}
    sorts={[[ 'id', 'ID' ], ['status', 'Status'], ['created_at', 'Created'], ['expected_delivery_date', 'Expected delivery']]}
    columns={[
      { label: 'Order number', wide: true, render: row => <Link to={orderBase + '/' + row.id}><Reference>{row.order_number}</Reference></Link> },
      { label: 'Supplier', wide: true, render: row => <Reference>{row.supplier?.name ?? row.supplier_id}</Reference> },
      { label: 'Warehouse', wide: true, render: row => <Reference>{row.warehouse?.name ?? row.warehouse_id}</Reference> },
      { label: 'Status', render: row => <Badge value={row.status} /> },
      { label: 'Order total', align: 'end', render: row => <Money value={row.total} currency={row.currency} /> },
      { label: 'Expected delivery', render: row => date(row.expected_delivery_date) },
    ]} />
}

export function OrderDetail({ id }) {
  const resource = useResource(purchaseOrders.get, id)
  const location = useLocation()
  const [feedback, setFeedback] = useState('')
  return <div className="stack page-stack">
    <PageHeader title={resource.data ? <Reference>{resource.data.order_number}</Reference> : 'Purchase order details'} back={orderBase} />
    <Feedback message={feedback || location.state?.feedback} />
    <ResourceState resource={resource}>{order => <OrderSummary order={order} refresh={resource.refresh} feedback={setFeedback} />}</ResourceState>
  </div>
}

function OrderSummary({ order, refresh, feedback }) {
  const { access, user } = useAuth()
  const mayEdit = canOpenPurchaseOrderForm(access, true)
  const { t, number, date, language } = useLocale()
  const [step, setStep] = useState('')
  const path = orderBase + '/' + order.id
  const [title, text, reasonKey, reasonLabel] = transitions[step] ?? []
  function reload() { setStep(''); refresh() }
  return <>
    <Timeline order={order} />
    <div className="page-actions">
      {mayEdit && order.status === 'draft' && <LinkButton to={path + '/edit'} variant="secondary">{t('Edit order')}</LinkButton>}
      {purchaseOrderTransitions(access, order, user.id).map(key => <Button key={key} variant={key === 'cancel' || key === 'reject' ? 'secondary' : 'primary'}
        onClick={() => setStep(key)}>{t(transitions[key][0])}</Button>)}
      {canVisitCompanyArea(access, 'shipments') && <LinkButton variant="secondary" to={shipmentBase + '?' + queryId('purchase_order_id', order.id)}>{t('View shipments')}</LinkButton>}
      {canReceiveShipment(access) && ['ordered', 'partially_received'].includes(order.status) && <LinkButton variant="secondary"
        to={shipmentBase + '/new?' + queryId('purchase_order_id', order.id)}>{t('Record arrival')}</LinkButton>}
    </div>
    <Card title="Purchase order details"><Details items={[
      ['Status', <Badge value={order.status} />], ['Supplier', <Reference>{order.supplier?.name}</Reference>],
      ['Warehouse', <Reference>{order.warehouse?.name}</Reference>], ['Order total', <Money value={order.total} currency={order.currency} />],
      ['Expected delivery', date(order.expected_delivery_date)], ['Approved at', date(order.approved_at, true)], ['Ordered at', date(order.ordered_at, true)],
      ['Notes', order.notes], ...(order.rejection_reason ? [['Rejection reason', order.rejection_reason]] : []),
      ...(order.cancellation_reason ? [['Cancellation reason', order.cancellation_reason]] : []),
    ]} /></Card>
    <Card title="Order items" className="procurement-table"><DataTable rows={order.items} columns={[
      { label: 'Part', wide: true, render: item => canVisitCompanyArea(access, 'inventory') && item.part ? <Link to={'/company/inventory?' + queryId('part_id', item.part_id)}><Reference>{partName(item.part, language) ?? item.part_id}</Reference></Link> : <Reference>{partName(item.part, language) ?? item.part_id}</Reference> },
      { label: 'Unit cost', align: 'end', render: item => <Money value={item.unit_cost} currency={order.currency} /> },
      { label: 'Line total', align: 'end', render: item => <Money value={item.line_total} currency={order.currency} /> },
      ...[['Ordered quantity', 'ordered_quantity'], ['Gross received', 'gross_received_quantity'], ['Accepted quantity', 'accepted_quantity'],
        ['Rejected quantity', 'rejected_quantity'], ['Outstanding quantity', 'outstanding_quantity'], ['Unfulfilled quantity', 'unfulfilled_quantity'],
        ['Draft reservations', 'reserved_quantity'], ['Available to receive', 'available_to_receive_quantity']]
        .filter(([, key]) => order.items.some(item => item[key] !== undefined))
        .map(([label, key]) => ({ label, render: item => number(item[key]) })),
    ]} /></Card>
    {step && <MutationDialog title={title} text={text} field={reasonKey && { label: reasonLabel, name: reasonKey }} required={Boolean(reasonKey)}
      execute={reason => purchaseOrders.transition(order.id, step, { revision: order.revision, ...(reasonKey && { [reasonKey]: reason }) })}
      finish={() => { feedback('Purchase order updated.'); reload() }} reload={reload} close={() => setStep('')} />}
  </>
}

export function OrderEditor({ id }) {
  const { t } = useLocale()
  const { user, access } = useAuth()
  const location = useLocation()
  const resource = useResource(purchaseOrders.get, id, Boolean(id))
  const proposal = location.state?.intelligence
  if (!id) return proposal && canUsePurchaseRecommendation(access, proposal.warehouse)
    && proposal.user === String(user.id) && [proposal.warehouse, proposal.part, proposal.supplier].every(intelligenceId)
    && validQuantity(proposal.quantity) ? <IntelligenceOrder key={location.key} proposal={proposal} /> : <OrderForm />
  return <ResourceState resource={resource}>{order => order.status === 'draft'
    ? <OrderForm key={order.revision} order={order} reload={resource.refresh} />
    : <div className="stack page-stack"><PageHeader title="Edit purchase order" back={orderBase + '/' + id} />
      <p>{t('Only draft orders can be edited.')}</p></div>}</ResourceState>
}

async function checkIntelligenceOrder(proposal, signal) {
  const [warehouse, supplier, term] = await Promise.all([
    warehouses.get(proposal.warehouse, signal), suppliers.get(proposal.supplier, signal),
    supplierParts.get(proposal.supplier, proposal.part, signal),
  ])
  const usable = warehouse.is_active && supplier.is_active && term.is_procurement_eligible && term.part
    && term.unit_cost === proposal.cost && term.currency === proposal.currency && term.lead_time_days === proposal.lead
    && String(term.minimum_order_quantity) === proposal.minimum && validQuantity(proposal.quantity, term.minimum_order_quantity)
  return { prefill: usable ? { warehouse, supplier, term, proposal } : null }
}

function IntelligenceOrder({ proposal }) {
  const { t } = useLocale()
  const [blank, setBlank] = useState(false)
  const resource = useResource(checkIntelligenceOrder, proposal, !blank)
  if (blank || [403, 404].includes(resource.error?.status)) {
    return <OrderForm notice="The recommendation could not be applied. Select current terms below." />
  }
  return <>
    <ResourceState resource={resource}>{({ prefill }) => <OrderForm prefill={prefill}
      notice={prefill ? 'Review the suggested quantity and submit manually.' : 'The recommendation could not be applied. Select current terms below.'} />}</ResourceState>
    {resource.error && <Button variant="secondary" onClick={() => setBlank(true)}>{t('Continue with a blank order')}</Button>}
  </>
}

function newLine() {
  return { key: crypto.randomUUID(), part: '', quantity: '', reference: null, cost: null, minimum: null }
}

function OrderForm({ order, reload, prefill, notice }) {
  const { access } = useAuth()
  const { t } = useLocale()
  const navigate = useNavigate()
  const action = useAction()
  const [fields, setFields] = useState(() => ({
    number: order?.order_number ?? documentNumber('PO'), warehouse: order?.warehouse_id ?? prefill?.proposal.warehouse ?? '',
    supplier: order?.supplier_id ?? prefill?.proposal.supplier ?? '',
    warehouseRecord: order?.warehouse ?? prefill?.warehouse, supplierRecord: order?.supplier ?? prefill?.supplier,
    delivery: order?.expected_delivery_date ?? '', notes: order?.notes ?? '',
  }))
  const [lines, setLines] = useState(() => order ? order.items.map(item => ({
    key: item.id, part: item.part_id, quantity: String(item.ordered_quantity), reference: item.part, cost: item.unit_cost, minimum: null,
  })) : prefill ? [{ ...newLine(), part: prefill.proposal.part, quantity: prefill.proposal.quantity,
    reference: prefill.term.part, cost: prefill.term.unit_cost, currency: prefill.term.currency,
    minimum: prefill.term.minimum_order_quantity }] : [newLine()])
  const [errors, setErrors] = useState({})
  const loadTerms = useCallback((query, signal) => supplierParts.list(fields.supplier, query, signal).then(page => ({
    ...page, data: page.data.filter(row => row.is_procurement_eligible).map(row => ({
      id: row.part_id, name: row.part.name, name_ar: row.part.name_ar, sku: row.part.sku, cost: row.unit_cost, currency: row.currency, minimum: row.minimum_order_quantity,
    })),
  })), [fields.supplier])
  const change = (field, value) => setFields(current => ({ ...current, [field]: value }))
  const preview = orderPreview(lines, order?.currency)
  const lineChange = (index, update) => setLines(current => current.map((line, at) => at === index ? { ...line, ...update } : line))
  const error = key => errors[key] ?? action.error?.fields[key]

  function submit(event) {
    event.preventDefault()
    const problems = {}
    if (!order && !numberFormat.test(fields.number.trim())) problems.order_number = ['Enter a valid document number.']
    if (!fields.warehouse || (access.role !== 'company_admin' && !canAccessWarehouse(access, fields.warehouse))) problems.warehouse_id = ['Choose a valid record.']
    if (!fields.supplier) problems.supplier_id = ['Choose a valid record.']
    const seen = new Set()
    lines.forEach((line, index) => {
      if (!line.part || seen.has(line.part)) problems['items.' + index + '.part_id'] = ['Choose a different eligible part.']
      seen.add(line.part)
      if (!validQuantity(line.quantity, line.minimum ?? 1)) problems['items.' + index + '.ordered_quantity'] = ['Enter a whole quantity within the allowed range.']
    })
    setErrors(problems)
    if (Object.keys(problems).length) return
    const body = {
      supplier_id: fields.supplier, warehouse_id: fields.warehouse, expected_delivery_date: fields.delivery || null, notes: fields.notes.trim() || null,
      items: lines.map(line => ({ part_id: line.part, ordered_quantity: Number(line.quantity) })),
    }
    void action.run(() => order
      ? purchaseOrders.update(order.id, { ...body, revision: order.revision })
      : purchaseOrders.create({ ...body, order_number: fields.number.trim() }),
    saved => navigate(orderBase + '/' + saved.id, { replace: true, state: { feedback: 'Purchase order saved.' } }))
  }
  return <div className="stack page-stack">
    <PageHeader title={order ? 'Edit purchase order' : 'New purchase order'} back={order ? orderBase + '/' + order.id : orderBase} />
    {notice && <p className="notice" role="status">{t(notice)}</p>}
    <form className="stack operation-form" onSubmit={submit} noValidate>
      <fieldset className="stack procurement-fieldset" disabled={action.busy}>
        <Card title="Purchase order details"><div className="form-grid procurement-fields">
          <InputField label="Order number" name="order_number" dir="ltr" maxLength={64} required readOnly={Boolean(order)}
            value={fields.number} onChange={e => change('number', e.target.value)} error={error('order_number')} />
          <InputField label="Expected delivery" name="expected_delivery_date" type="date" dir="ltr" value={fields.delivery}
            onChange={e => change('delivery', e.target.value)} error={error('expected_delivery_date')} />
          <RecordPicker label="Warehouse" loader={warehouses.list} value={fields.warehouse} current={fields.warehouseRecord}
            error={error('warehouse_id')} onChange={(id, row) => setFields(previous => ({ ...previous, warehouse: id, warehouseRecord: row }))} />
          <RecordPicker label="Supplier" loader={suppliers.list} value={fields.supplier} current={fields.supplierRecord}
            error={error('supplier_id')} onChange={(id, row) => {
              if (id !== fields.supplier) setLines([newLine()])
              setFields(previous => ({ ...previous, supplier: id, supplierRecord: row }))
            }} />
          <div className="operation-field-wide"><TextareaField label="Notes" name="notes" rows={3} maxLength={2000}
            value={fields.notes} onChange={e => change('notes', e.target.value)} error={error('notes')} /></div>
        </div></Card>
        <Card title="Order items" actions={fields.supplier && <Button variant="secondary" disabled={lines.length >= 100}
          onClick={() => setLines(current => [...current, newLine()])}>{t('Add item')}</Button>}>
          {!fields.supplier && <div className="procurement-fields muted">{t('Choose a supplier to see eligible parts.')}</div>}
          {fields.supplier && lines.map((line, index) => <div key={line.key} className="form-grid procurement-fields procurement-location-row">
            <RecordPicker label="Eligible part" loader={loadTerms} value={line.part} current={line.reference}
              error={error('items.' + index + '.part_id')} onChange={(id, term) => {
                const historical = fields.supplier === order?.supplier_id ? order.items.find(item => item.part_id === id) : null
                lineChange(index, { part: id, reference: term, cost: historical?.unit_cost ?? term.cost,
                  currency: historical ? order.currency : term.currency, minimum: term.minimum })
              }} />
            <InputField label="Ordered quantity" name={'quantity-' + index} type="number" dir="ltr" min={line.minimum ?? 1}
              max={maxQuantity} step={1} value={line.quantity} required onChange={e => lineChange(index, { quantity: e.target.value })}
              error={error('items.' + index + '.ordered_quantity')} />
            {line.cost && <div><span className="muted">{t('Unit cost')} </span><Money value={line.cost} currency={line.currency ?? order?.currency} /></div>}
            <div aria-live="polite"><span className="muted">{t('Line total')} </span>
              {preview.amounts[index] ? <Money value={preview.amounts[index]} currency={preview.currency} /> : '—'}
            </div>
            {lines.length > 1 && <div><Button variant="ghost" onClick={() => setLines(current => current.filter((_, at) => at !== index))}>{t('Remove item')}</Button></div>}
          </div>)}
          {error('items') && <p role="alert" className="field-error procurement-section-note">{t('Review the order items.')}</p>}
        </Card>
      </fieldset>
      <output className="order-preview">{t('Order total')} · {preview.total
        ? <Money value={preview.total} currency={preview.currency} /> : t('Check quantities and supplier terms.')}</output>
      {order && <p className="muted">{t('Current saved total')} <Money value={order.total} currency={order.currency} /></p>}
      <ReviewError error={action.error} reload={reload} />
      {Object.keys(errors).length > 0 && <p role="alert" className="field-error">{t('Check the highlighted fields.')}</p>}
      <div className="page-actions"><Submit action={action}>{order ? 'Save order' : 'Create order'}</Submit></div>
    </form>
  </div>
}
