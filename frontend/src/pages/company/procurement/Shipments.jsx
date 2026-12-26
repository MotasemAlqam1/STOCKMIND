import { documentNumber } from '../../../utils/workflow.mjs'
import { partName } from '../../../utils/partPresentation.mjs'
import { Timeline } from './Timeline'
import { recordFilter } from '../operations/recordFilter'
import { useState } from 'react'
import { shelfLabel } from '../../../utils/locationPresentation.mjs'
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router'
import { ListPage } from '../../../components/ListPage'
import { Badge, Button, Card, DataTable, Details, Dialog, Feedback, InputField, LinkButton, PageHeader, ResourceState, Submit, TextareaField } from '../../../components/ui'
import { canAccessWarehouse, canOperate, canReceiveShipment, canVisitCompanyArea } from '../../../context/workspaceAccess.mjs'
import { useAuth, useLocale } from '../../../context/contexts'
import { useAction } from '../../../hooks/useAction'
import { useResource } from '../../../hooks/useResource'
import { incomingShipments } from '../../../services/procurement'
import { RecordPicker } from '../operations/RecordPicker'
import { MutationDialog, Reference, ReviewError } from './ProcurementUI'
import { numberFormat, orderBase, queryId, shipmentBase, shipmentStates } from './options'

const options = (query, signal) => incomingShipments.options(query, signal)
  .then(page => ({ ...page, data: page.data.map(row => ({ ...row, name: row.order_number })) }))

export function ShipmentList() {
  const { access } = useAuth()
  const { t, date } = useLocale()
  return <ListPage toolbarFilter="status" title="Shipments" emptyTitle="No shipments yet" className="procurement-table" loader={incomingShipments.list} defaultSort="id" searchMinimum={2}
    actions={canReceiveShipment(access) && <LinkButton to={shipmentBase + '/new'}>{t('Record arrival')}</LinkButton>}
    filters={[{ key: 'search' }, { key: 'status', label: 'Status', options: shipmentStates },
      ...(canVisitCompanyArea(access, 'purchase-orders') ? [recordFilter('purchase_order_id')] : []),
      { key: 'shipment_number', label: 'Shipment number', type: 'text', maxLength: 64 }]}
    sorts={[[ 'id', 'ID' ], ['status', 'Status'], ['arrived_at', 'Arrived at']]}
    columns={[
      { label: 'Shipment number', wide: true, render: row => <Link to={shipmentBase + '/' + row.id}><Reference>{row.shipment_number}</Reference></Link> },
      { label: 'Order number', wide: true, render: row => canVisitCompanyArea(access, 'purchase-orders') ? <Link to={orderBase + '/' + row.purchase_order_id}><Reference>{row.order_number}</Reference></Link> : <Reference>{row.order_number}</Reference> },
      { label: 'Warehouse', wide: true, render: row => <Reference>{row.warehouse.name}</Reference> },
      { label: 'Status', render: row => <Badge value={row.status} /> },
      { label: 'Arrived at', render: row => date(row.arrived_at, true) },
    ]} />
}

export function Arrival() {
  const { t } = useLocale()
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const pinned = params.get('purchase_order_id')
  const validPin = pinned && /^[1-9]\d{0,18}$/.test(pinned) && BigInt(pinned) <= 9223372036854775807n
  const pinnedResource = useResource(options, queryId('purchase_order_id', pinned), Boolean(validPin))
  const [chosen, setChosen] = useState(null)
  const [shipmentNumber, setNumber] = useState(() => documentNumber('SHP'))
  const [notes, setNotes] = useState('')
  const [issues, setIssues] = useState({})
  const action = useAction()
  const order = chosen ?? pinnedResource.data?.data[0]
  const error = key => issues[key] ?? action.error?.fields[key]
  function submit(event) {
    event.preventDefault()
    const errors = {
      ...(!numberFormat.test(shipmentNumber.trim()) && { shipment_number: ['Enter a valid document number.'] }),
      ...(!order && { purchase_order_id: ['Choose a valid record.'] }),
    }
    setIssues(errors)
    if (Object.keys(errors).length) return
    void action.run(() => incomingShipments.create({
      purchase_order_id: String(order.id), shipment_number: shipmentNumber.trim(), notes: notes.trim() || null,
    }), shipment => navigate(shipmentBase + '/' + shipment.id, { replace: true, state: { feedback: 'Shipment arrival recorded.' } }))
  }
  return <div className="stack page-stack">
    <PageHeader title="Record arrival" back={shipmentBase} />
    <form className="stack operation-form" onSubmit={submit} noValidate>
      <Card title="Shipment details"><fieldset className="form-grid procurement-fields procurement-fieldset" disabled={action.busy}>
        <RecordPicker label="Receivable order" loader={options} activeOnly={false} searchable={false} value={order?.id ?? ''}
          current={order} error={error('purchase_order_id')} onChange={(_, row) => setChosen(row)} />
        <InputField label="Shipment number" name="shipment_number" required maxLength={64} dir="ltr" value={shipmentNumber}
          onChange={e => setNumber(e.target.value)} error={error('shipment_number')} />
        <div className="operation-field-wide"><TextareaField label="Notes" name="notes" rows={3} maxLength={2000} value={notes}
          onChange={e => setNotes(e.target.value)} error={error('notes')} /></div>
        {pinned && !order && !pinnedResource.loading && <p className="muted">{t('Choose an order with available receiving capacity.')}</p>}
      </fieldset></Card>
      <ReviewError error={action.error} />
      {Object.keys(issues).length > 0 && <p role="alert" className="field-error">{t('Check the highlighted fields.')}</p>}
      <div className="page-actions"><Submit action={action}>Save arrival</Submit></div>
    </form>
  </div>
}

export function ShipmentDetail({ id }) {
  const resource = useResource(incomingShipments.get, id)
  const location = useLocation()
  const [feedback, setFeedback] = useState('')
  return <div className="stack page-stack">
    <PageHeader title={resource.data ? <Reference>{resource.data.shipment_number}</Reference> : 'Shipment details'} back={shipmentBase} />
    <Feedback message={feedback || location.state?.feedback} />
    <ResourceState resource={resource}>{shipment => <ShipmentSummary shipment={shipment} refresh={resource.refresh} feedback={setFeedback} />}</ResourceState>
  </div>
}

function ItemName({ item }) {
  const { language, t } = useLocale()
  return <bdi>{partName(item?.part, language) ?? t('Part')} {item?.part?.sku}</bdi>
}

function ShipmentSummary({ shipment, refresh, feedback }) {
  const { access } = useAuth()
  const canConfirm = canOperate(access, 'company.shipments.confirm')
  const receive = canOperate(access, 'company.shipments.receive')
  const { t, number, date } = useLocale()
  const [step, setStep] = useState('')
  const path = shipmentBase + '/' + shipment.id
  const draft = shipment.status === 'draft'
  const destinationsAllowed = access.role === 'company_admin' || access.warehouses === null
    || shipment.items.every(item => item.allocations.every(row => canAccessWarehouse(access, row.shelf?.warehouse?.id)))
  const ready = destinationsAllowed && shipment.items.length > 0 && shipment.items.every(item => item.accepted_quantity === item.allocated_quantity)
  function reload() { setStep(''); refresh() }
  return <>
    <Timeline shipment={shipment} />
    <div className="page-actions">
      {canVisitCompanyArea(access, 'purchase-orders') && <LinkButton variant="secondary" to={orderBase + '/' + shipment.purchase_order_id}>{t('View purchase order')}</LinkButton>}
      {draft && <>
        {canReceiveShipment(access, 'inspection') && <LinkButton variant="secondary" to={path + '/inspection'}>{t('Inspect shipment')}</LinkButton>}
        {canReceiveShipment(access, 'allocations') && !!shipment.items.length && <LinkButton variant="secondary" to={path + '/allocations'}>{t('Allocate stock')}</LinkButton>}
        {canConfirm && <Button disabled={!ready} onClick={() => setStep('confirm')}>{t('Review confirmation')}</Button>}
        {receive && <><Button variant="secondary" onClick={() => setStep('notes')}>{t('Edit arrival notes')}</Button>
        <Button variant="secondary" onClick={() => setStep('cancel')}>{t('Cancel shipment')}</Button></>}
      </>}
    </div>
    {draft && canConfirm && !ready && <p className="muted">{t('Save inspection and allocate every accepted unit before confirming.')}</p>}
    <Card title="Shipment details"><Details items={[
      ['Status', <Badge value={shipment.status} />], ['Order number', <Reference>{shipment.order_number}</Reference>],
      ['Warehouse', <Reference>{shipment.warehouse.name}</Reference>], ['Arrived at', date(shipment.arrived_at, true)],
      ['Notes', shipment.notes], ['Confirmed at', date(shipment.confirmed_at, true)],
    ]} /></Card>
    <Card title="Shipment items" className="procurement-table"><DataTable rows={shipment.items} columns={[
      { label: 'Part', render: item => canVisitCompanyArea(access, 'inventory') ? <Link to={'/company/inventory?' + queryId('part_id', item.part_id)}><ItemName item={item} /></Link> : <ItemName item={item} /> },
      ...[['Gross received', 'received_quantity'], ['Rejected quantity', 'rejected_quantity'], ['Accepted quantity', 'accepted_quantity'],
        ['Allocated quantity', 'allocated_quantity']].map(([label, key]) => ({ label, render: item => number(item[key]) })),
      { label: 'Rejection reason', wide: true, render: item => item.rejection_reason ?? '—' },
      { label: 'Destinations', wide: true, render: item => item.allocations.length ? <ul>{item.allocations.map(row => <li key={row.id}>
        <Reference>{shelfLabel(row.shelf, number)}</Reference> · {number(row.quantity)}
      </li>)}</ul> : '—' },
    ]} /></Card>
    {shipment.confirmation && <ConfirmationReceipt items={shipment.items} receipt={shipment.confirmation} />}
    {draft && canConfirm && ready && step === 'confirm' && <ConfirmationDialog shipment={shipment} close={() => setStep('')} reload={reload}
      success={result => { feedback(result.meta.replayed ? 'Original shipment confirmation recovered.' : 'Shipment confirmed.'); reload() }} />}
    {draft && receive && step === 'notes' && <MutationDialog title="Save arrival notes" field={{ label: 'Notes', name: 'notes' }} initial={shipment.notes ?? ''}
      execute={notes => incomingShipments.update(shipment.id, { revision: shipment.revision, notes: notes || null })}
      finish={() => { feedback('Arrival notes saved.'); reload() }} close={() => setStep('')} reload={reload} />}
    {draft && receive && step === 'cancel' && <MutationDialog title="Cancel shipment" text="Cancel this draft and release its reserved quantities?"
      execute={() => incomingShipments.cancel(shipment.id, { revision: shipment.revision })}
      finish={() => { feedback('Shipment cancelled.'); reload() }} close={() => setStep('')} reload={reload} />}
  </>
}

function ConfirmationReceipt({ receipt, items }) {
  const destinations = new Map(items.flatMap(item => item.allocations.map(row => [row.id, { item, shelf: row.shelf }])))
  const { access } = useAuth()
  const { number, t } = useLocale()
  return <Card title="Confirmation receipt" className="procurement-table">
    {receipt.movements.length ? <DataTable rows={receipt.movements} columns={[
      { label: 'Movement ID', render: row => canVisitCompanyArea(access, 'inventory') ? <Link to={'/company/inventory/movements/' + row.id}><Reference>#{row.id}</Reference></Link> : <Reference>#{row.id}</Reference> },
      { label: 'Part', render: row => <ItemName item={destinations.get(row.shipment_allocation_id)?.item} /> },
      { label: 'Shelf', render: row => <Reference>{shelfLabel(destinations.get(row.shipment_allocation_id)?.shelf, number)}</Reference> },
      { label: 'Quantity', align: 'end', render: row => number(row.quantity) },
      { label: 'Destination before', align: 'end', render: row => number(row.destination_quantity_before) },
      { label: 'Destination after', align: 'end', render: row => number(row.destination_quantity_after) },
    ]} /> : <p className="procurement-fields muted">{t('No stock was posted for this shipment.')}</p>}
  </Card>
}

function ConfirmationDialog({ shipment, close, reload, success }) {
  const { t, number } = useLocale()
  const [reviewed] = useState(() => ({ id: shipment.id, payload: Object.freeze({ revision: shipment.revision }) }))
  const [retry, setRetry] = useState(false)
  const action = useAction()
  const blocked = [401, 403, 404, 409, 422].includes(action.error?.status)
  const accepted = shipment.items.reduce((sum, item) => sum + item.accepted_quantity, 0)
  const howMany = shipment.items.reduce((sum, item) => sum + item.allocations.length, 0)
  return <Dialog title="Confirm shipment" busy={action.busy} onClose={retry ? reload : close}>
    <form className="dialog-body stack" onSubmit={event => {
      event.preventDefault()
      if (blocked) return
      void action.run(async () => {
        try {
          return await incomingShipments.confirm(reviewed.id, reviewed.payload)
        } catch (error) {
          setRetry(true)
          throw error
        }
      }, success)
    }}>
      <Details items={[
        ['Shipment number', <Reference>{shipment.shipment_number}</Reference>], ['Accepted quantity', number(accepted)],
        ['Allocations', number(howMany)],
      ]} />
      {howMany ? <ul>{shipment.items.flatMap(item => item.allocations.map(row => <li key={row.id}>
        <ItemName item={item} /> · <Reference> {shelfLabel(row.shelf, number)}</Reference> · {number(row.quantity)}
      </li>))}</ul> : null}
      <p className="muted">{t('Confirming posts the accepted units and locks the worksheet.')}</p>
      {retry && <p role="status" className="notice">{t('Retry uses the same reviewed revision. Check shipment status if the result is unclear.')}</p>}
      <ReviewError error={action.error} />
      <div className="dialog-actions">
        <Button variant="secondary" onClick={retry ? reload : close} disabled={action.busy}>{t(retry ? 'Check shipment status' : 'Close')}</Button>
        <Submit action={action} disabled={blocked}>{retry ? 'Retry confirmation' : 'Confirm shipment'}</Submit>
      </div>
    </form>
  </Dialog>
}
