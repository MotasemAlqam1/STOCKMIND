import { partName } from '../../../utils/partPresentation.mjs'
import { floorLabel } from '../../../utils/locationPresentation.mjs'
import { useCallback, useState } from 'react'
import { useNavigate } from 'react-router'
import { Button, Card, Details, InputField, PageHeader, ResourceState, Submit, TextareaField } from '../../../components/ui'
import { useLocale } from '../../../context/contexts'
import { useAction } from '../../../hooks/useAction'
import { useResource } from '../../../hooks/useResource'
import { incomingShipments, purchaseOrders } from '../../../services/procurement'
import { floors, shelves, warehouses } from '../../../services/warehouses'
import { RecordPicker } from '../operations/RecordPicker'
import { ReviewError } from './ProcurementUI'
import { maxQuantity, shipmentBase, validQuantity } from './options'

const titleFor = step => step === 'inspection' ? 'Inspect shipment' : 'Allocate stock'

export function Worksheet({ id, step }) {
  const { t } = useLocale()
  const shipment = useResource(incomingShipments.get, id)
  const orderId = shipment.data?.purchase_order_id
  const order = useResource(purchaseOrders.get, orderId, Boolean(orderId && shipment.data.status === 'draft'))
  function reload() { shipment.refresh(); order.refresh() }
  return <div className="stack page-stack">
    <PageHeader title={titleFor(step)} back={shipmentBase + '/' + id} />
    <ResourceState resource={shipment}>{draft => draft.status !== 'draft'
      ? <p>{t('Only draft shipments can be edited.')}</p>
      : <ResourceState resource={order}>{purchase => step === 'inspection'
        ? <Inspection key={draft.revision} shipment={draft} order={purchase} reload={reload} />
        : <Allocation key={draft.revision} shipment={draft} order={purchase} reload={reload} />}</ResourceState>
    }</ResourceState>
  </div>
}

function useWorksheetAction(shipment, send, message) {
  const navigate = useNavigate()
  const action = useAction()
  const save = fields => void action.run(() => send(shipment.id, { ...fields, revision: shipment.revision }),
    saved => navigate(shipmentBase + '/' + saved.id, { state: { feedback: message } }))
  return { action, save }
}

function Inspection({ shipment, order, reload }) {
  const { t, number, language } = useLocale()
  const { action, save } = useWorksheetAction(shipment, incomingShipments.inspect, 'Inspection saved.')
  const [lines, setLines] = useState(() => Object.fromEntries(shipment.items.map(item => [item.purchase_order_item_id, {
    gross: String(item.received_quantity), rejected: String(item.rejected_quantity), reason: item.rejection_reason ?? '',
  }])))
  const [invalid, setInvalid] = useState(false)
  const previous = new Map(shipment.items.map(item => [item.purchase_order_item_id, item]))
  const [issues, setIssues] = useState({})
  const blank = { gross: '', rejected: '0', reason: '' }
  const active = order.items.filter(line => lines[line.id]?.gross !== undefined && lines[line.id].gross !== '')
  function update(id, field, value) {
    setLines(current => ({ ...current, [id]: { ...blank, ...current[id], [field]: value } }))
  }
  function available(line) {
    const own = previous.get(line.id)?.received_quantity ?? 0
    return Math.min(line.outstanding_quantity, (line.available_to_receive_quantity ?? line.outstanding_quantity) + own)
  }
  function submit(event) {
    event.preventDefault()
    const problems = {}
    const items = []
    for (const line of order.items) {
      const values = lines[line.id] ?? blank
      const allocated = previous.get(line.id)?.allocated_quantity ?? 0
      if (!values.gross) {
        if (allocated) problems[line.id] = 'Reduce allocations before removing or reducing this item.'
        continue
      }
      if (!validQuantity(values.gross) || Number(values.gross) > available(line)
        || !validQuantity(values.rejected, 0) || Number(values.rejected) > Number(values.gross)) {
        problems[line.id] = 'Review received and rejected quantities.'
      } else if (Number(values.gross) - Number(values.rejected) < allocated) {
        problems[line.id] = 'Reduce allocations before removing or reducing this item.'
      } else if (Number(values.rejected) > 0 && !values.reason.trim()) {
        problems[line.id] = 'Enter a reason for rejected units.'
      }
      items.push({ purchase_order_item_id: line.id, received_quantity: Number(values.gross),
        rejected_quantity: Number(values.rejected), rejection_reason: values.reason.trim() || null })
    }
    setIssues(problems)
    setInvalid(items.length === 0)
    if (items.length && !Object.keys(problems).length) save({ items })
  }
  return <form className="stack operation-form" onSubmit={submit} noValidate>
    <p className="muted">{t('Enter gross and rejected units for each arriving item. Leave gross blank for items outside this shipment.')}</p>
    <fieldset className="stack procurement-fieldset" disabled={action.busy}>
      {order.items.map((line, index) => {
        const values = lines[line.id] ?? blank
        const sentIndex = active.findIndex(item => item.id === line.id)
        const errors = action.error?.fields
        const allocated = previous.get(line.id)?.allocated_quantity ?? 0
        const accepted = validQuantity(values.gross) && validQuantity(values.rejected, 0)
          ? Math.max(0, Number(values.gross) - Number(values.rejected)) : 0
        return <Card key={line.id} title={partName(line.part, language) ?? '#' + line.part_id}>
          <Details items={[
            ['Outstanding quantity', number(line.outstanding_quantity)], ['Available for this shipment', number(available(line))],
            ['Accepted quantity', number(accepted)], ['Allocated quantity', number(allocated)],
          ]} />
          <div className="form-grid procurement-fields">
            <InputField label="Gross received" name={'gross-' + index} type="number" min={1} max={available(line)}
              step={1} dir="ltr" value={values.gross} onChange={e => update(line.id, 'gross', e.target.value)}
              error={errors?.['items.' + sentIndex + '.received_quantity']} />
            <InputField label="Rejected quantity" name={'rejected-' + index} type="number" min={0} max={values.gross || maxQuantity}
              step={1} dir="ltr" value={values.rejected} onChange={e => update(line.id, 'rejected', e.target.value)}
              error={errors?.['items.' + sentIndex + '.rejected_quantity']} />
            {Number(values.rejected) > 0 && <div className="operation-field-wide"><TextareaField label="Rejection reason" name={'reason-' + index}
              value={values.reason} rows={2} required maxLength={2000} onChange={e => update(line.id, 'reason', e.target.value)}
              error={errors?.['items.' + sentIndex + '.rejection_reason']} /></div>}
          </div>
          {issues[line.id] && <p className="field-error procurement-section-note" role="alert">{t(issues[line.id])}</p>}
        </Card>
      })}
    </fieldset>
    {invalid && <p role="alert" className="field-error">{t('Enter at least one inspected item.')}</p>}
    <ReviewError error={action.error} reload={reload} />
    <div className="page-actions"><Submit action={action}>Save inspection</Submit></div>
  </form>
}

const blankAllocation = () => ({ key: crypto.randomUUID(), warehouse: null, floor: null, shelf: null, quantity: '' })

function Allocation({ shipment, order, reload }) {
  const { t, number, language } = useLocale()
  const { action, save } = useWorksheetAction(shipment, incomingShipments.allocate, 'Allocations saved.')
  const [lines, setLines] = useState(() => Object.fromEntries(shipment.items.map(item => [item.id, item.allocations.map(row => ({
    key: row.id, warehouse: row.shelf.warehouse, floor: row.shelf.floor, shelf: row.shelf, quantity: String(row.quantity),
  }))])))
  const [issues, setIssues] = useState({})
  const parts = new Map(order.items.map(line => [line.id, partName(line.part, language) ?? '#' + line.part_id]))
  const count = Object.values(lines).reduce((sum, group) => sum + group.length, 0)
  const totals = new Map(shipment.items.map(item => [item.id, lines[item.id].reduce((sum, row) =>
    sum + (validQuantity(row.quantity) ? Number(row.quantity) : 0), 0)]))
  const positions = new Map(Object.values(lines).flat().map((row, index) => [row.key, index]))
  function update(id, key, value) {
    setLines(current => ({ ...current, [id]: current[id].map(row => row.key === key ? { ...row, ...value } : row) }))
  }
  function submit(event) {
    event.preventDefault()
    const problems = {}
    const allocations = []
    for (const item of shipment.items) {
      if (totals.get(item.id) > item.accepted_quantity) problems[item.id] = 'Allocations exceed the accepted quantity.'
      const seen = new Set()
      for (const row of lines[item.id]) {
        const shelf = row.shelf?.id ?? ''
        if (!shelf || seen.has(String(shelf)) || !validQuantity(row.quantity)) {
          problems[item.id] = 'Choose distinct shelves and enter valid quantities.'
        }
        seen.add(String(shelf))
        allocations.push({ shipment_item_id: item.id, shelf_id: String(shelf), quantity: Number(row.quantity) })
      }
    }
    setIssues(problems)
    if (!Object.keys(problems).length) save({ allocations })
  }
  return <form className="stack operation-form" onSubmit={submit} noValidate>
    <p className="muted">{t('Save partial allocations as a draft. Confirmation requires every accepted unit to be allocated.')}</p>
    <fieldset className="stack procurement-fieldset" disabled={action.busy}>
      {shipment.items.map(item => <Card key={item.id} title={parts.get(item.purchase_order_item_id) ?? '#' + item.part_id}
        actions={item.accepted_quantity > 0 && <Button variant="secondary" disabled={count >= 400 || lines[item.id].length >= 20}
          onClick={() => setLines(current => ({ ...current, [item.id]: [...current[item.id], blankAllocation()] }))}>{t('Add allocation')}</Button>}>
        <Details items={[
          ['Accepted quantity', number(item.accepted_quantity)], ['Allocated quantity', number(totals.get(item.id))],
          ['Remaining to allocate', number(item.accepted_quantity - totals.get(item.id))],
        ]} />
        {lines[item.id].map((row, index) => <Destination key={row.key} row={row} index={index} position={positions.get(row.key)}
          errors={action.error?.fields} update={value => update(item.id, row.key, value)}
          remove={() => setLines(current => ({ ...current, [item.id]: current[item.id].filter(entry => entry.key !== row.key) }))} />)}
        {issues[item.id] && <p className="field-error procurement-section-note" role="alert">{t(issues[item.id])}</p>}
      </Card>)}
    </fieldset>
    <ReviewError error={action.error} reload={reload} />
    <div className="page-actions"><Submit action={action} disabled={!shipment.items.length}>Save allocations</Submit></div>
  </form>
}

function Destination({ row, index, position, errors, update, remove }) {
  const { t, number } = useLocale()
  const warehouse = row.warehouse?.id
  const floor = row.floor?.id
  const loadFloors = useCallback((query, signal) => floors.list(warehouse, query, signal), [warehouse])
  const loadShelves = useCallback((query, signal) => shelves.list(warehouse, floor, query, signal), [warehouse, floor])
  return <div className="form-grid procurement-fields procurement-location-row">
    <RecordPicker label="Warehouse" loader={warehouses.list} value={warehouse ?? ''} current={row.warehouse}
      onChange={(_, value) => update({ warehouse: value, floor: null, shelf: null })} />
    {warehouse && <RecordPicker key={warehouse} label="Floor" loader={loadFloors} value={floor ?? ''} current={row.floor}
      getLabel={row => floorLabel(row, number)}
      onChange={(_, value) => update({ floor: value, shelf: null })} />}
    {floor && <RecordPicker key={warehouse + '/' + floor} label="Shelf" loader={loadShelves} value={row.shelf?.id ?? ''} current={row.shelf}
      error={errors?.['allocations.' + position + '.shelf_id']} onChange={(_, value) => update({ shelf: value })} />}
    <InputField label="Allocated quantity" name={'allocation-' + index} type="number" min={1} max={maxQuantity} step={1}
      dir="ltr" value={row.quantity} onChange={e => update({ quantity: e.target.value })}
      error={errors?.['allocations.' + position + '.quantity']} />
    <div><Button variant="ghost" onClick={remove}>{t('Remove allocation')}</Button></div>
  </div>
}
