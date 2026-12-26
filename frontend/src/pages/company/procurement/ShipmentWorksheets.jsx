import { acceptedUnits } from '../../../utils/workflow.mjs'
import { partName } from '../../../utils/partPresentation.mjs'
import { floorLabel } from '../../../utils/locationPresentation.mjs'
import { useCallback, useState } from 'react'
import { useNavigate } from 'react-router'
import { Button, Card, Details, InputField, PageHeader, ResourceState, Submit, TextareaField } from '../../../components/ui'
import { canAccessWarehouse } from '../../../context/workspaceAccess.mjs'
import { useAuth, useLocale } from '../../../context/contexts'
import { useAction } from '../../../hooks/useAction'
import { useResource } from '../../../hooks/useResource'
import { incomingShipments } from '../../../services/procurement'
import { floors, shelves, warehouses } from '../../../services/warehouses'
import { RecordPicker } from '../operations/RecordPicker'
import { ReviewError } from './ProcurementUI'
import { maxQuantity, shipmentBase, validQuantity } from './options'

const titleFor = step => step === 'inspection' ? 'Inspect shipment' : 'Allocate stock'

export function Worksheet({ id, step }) {
  const shipment = useResource(incomingShipments.worksheet, id)
  return <div className="stack page-stack">
    <PageHeader title={titleFor(step)} back={shipmentBase + '/' + id} />
    <ResourceState resource={shipment}>{draft => step === 'inspection'
      ? <Inspection key={draft.revision} shipment={draft} reload={shipment.refresh} />
      : <Allocation key={draft.revision} shipment={draft} reload={shipment.refresh} />}
    </ResourceState>
  </div>
}

function useWorksheetAction(shipment, send, message) {
  const navigate = useNavigate()
  const action = useAction()
  const save = fields => void action.run(() => send(shipment.id, { ...fields, revision: shipment.revision }),
    saved => navigate(shipmentBase + '/' + saved.id, { state: { feedback: message } }))
  return { action, save }
}

function Inspection({ shipment, reload }) {
  const { t, number, language } = useLocale()
  const { action, save } = useWorksheetAction(shipment, incomingShipments.inspect, 'Inspection saved.')
  const [lines, setLines] = useState(() => Object.fromEntries(shipment.items.map(item => [item.purchase_order_item_id, {
    gross: String(item.received_quantity), rejected: String(item.rejected_quantity), reason: item.rejection_reason ?? '',
  }])))
  const [invalid, setInvalid] = useState(false)
  const previous = new Map(shipment.items.map(item => [item.purchase_order_item_id, item]))
  const [issues, setIssues] = useState({})
  const blank = { gross: '', rejected: '0', reason: '' }
  const active = shipment.lines.filter(line => lines[line.id]?.gross !== undefined && lines[line.id].gross !== '')
  function update(id, field, value) {
    setLines(current => ({ ...current, [id]: { ...blank, ...current[id], [field]: value } }))
  }
  function submit(event) {
    event.preventDefault()
    const problems = {}
    const items = []
    for (const line of shipment.lines) {
      const values = lines[line.id] ?? blank
      const allocated = previous.get(line.id)?.allocated_quantity ?? 0
      if (!values.gross) {
        if (allocated) problems[line.id] = 'Reduce allocations before removing or reducing this item.'
        continue
      }
      if (!validQuantity(values.gross) || Number(values.gross) > line.available_to_receive_quantity
        || !validQuantity(values.rejected, 0) || Number(values.rejected) > Number(values.gross)) {
        problems[line.id] = 'Review received and rejected quantities.'
      } else if (Number(values.gross) - Number(values.rejected) < allocated) {
        problems[line.id] = 'Reduce allocations before removing or reducing this item.'
      } else if (Number(values.rejected) > 0 && !values.reason.trim()) {
        problems[line.id] = 'Enter a reason for rejected units.'
      }
      items.push({ purchase_order_item_id: line.id, received_quantity: Number(values.gross),
        rejected_quantity: Number(values.rejected), rejection_reason: Number(values.rejected) > 0 ? values.reason.trim() : null })
    }
    setIssues(problems)
    setInvalid(items.length === 0)
    if (items.length && !Object.keys(problems).length) save({ items })
  }
  return <form className="stack operation-form entry-sheet" onSubmit={submit} noValidate>
    <p className="muted">{t('Enter gross and rejected units for each arriving item. Leave gross blank for items outside this shipment.')}</p>
    <fieldset className="stack procurement-fieldset" disabled={action.busy}>
      {shipment.lines.map((line, index) => {
        const values = lines[line.id] ?? blank
        const sentIndex = active.findIndex(item => item.id === line.id)
        const errors = action.error?.fields
        const allocated = previous.get(line.id)?.allocated_quantity ?? 0
        const accepted = acceptedUnits(values.gross, values.rejected, line.available_to_receive_quantity)
        return <Card key={line.id} title={partName(line.part, language) ?? '#' + line.part_id}>
          <Details items={[
            ['Outstanding quantity', number(line.outstanding_quantity)], ['Available for this shipment', number(line.available_to_receive_quantity)],
            ['Allocated quantity', number(allocated)],
          ]} />
          <div className="form-grid procurement-fields">
            <InputField label="Gross received" name={'gross-' + index} type="number" min={1} max={line.available_to_receive_quantity}
              step={1} dir="ltr" value={values.gross} onChange={e => update(line.id, 'gross', e.target.value)}
              error={errors?.['items.' + sentIndex + '.received_quantity']} />
            <InputField label="Rejected quantity" name={'rejected-' + index} type="number" min={0} max={values.gross || maxQuantity}
              step={1} dir="ltr" value={values.rejected} onChange={e => update(line.id, 'rejected', e.target.value)}
              error={errors?.['items.' + sentIndex + '.rejected_quantity']} />
            <output className="quantity-readout" aria-live="polite">
              {t('Accepted quantity')} <strong>{accepted == null ? '—' : number(accepted)}</strong>
              {accepted == null && (values.gross || Number(values.rejected) > 0) && <span className="field-error">{t('Review received and rejected quantities.')}</span>}
              {accepted != null && accepted < allocated && <span className="field-error">{t('Reduce allocations before removing or reducing this item.')}</span>}
            </output>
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

function Allocation({ shipment, reload }) {
  const { access } = useAuth()
  const { t, number, language } = useLocale()
  const { action, save } = useWorksheetAction(shipment, incomingShipments.allocate, 'Allocations saved.')
  const [lines, setLines] = useState(() => Object.fromEntries(shipment.items.map(item => [item.id, item.allocations.map(row => ({
    key: row.id, warehouse: row.shelf.warehouse, floor: row.shelf.floor, shelf: row.shelf, quantity: String(row.quantity),
  }))])))
  const [issues, setIssues] = useState({})
  const parts = new Map(shipment.lines.map(line => [line.id, partName(line.part, language) ?? '#' + line.part_id]))
  const count = Object.values(lines).reduce((sum, group) => sum + group.length, 0)
  const totals = new Map(shipment.items.map(item => [item.id, lines[item.id].reduce((sum, row) =>
    sum + (validQuantity(row.quantity) ? Number(row.quantity) : 0), 0)]))
  const invalid = item => totals.get(item.id) > item.accepted_quantity ||
    lines[item.id].some(row => !validQuantity(row.quantity) || !row.shelf?.id) ||
    new Set(lines[item.id].map(row => row.shelf?.id)).size !== lines[item.id].length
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
        if (!shelf || (access.role !== 'company_admin' && !canAccessWarehouse(access, row.warehouse?.id)) || seen.has(String(shelf)) || !validQuantity(row.quantity)) {
          problems[item.id] = 'Choose distinct shelves and enter valid quantities.'
        }
        seen.add(String(shelf))
        allocations.push({ shipment_item_id: item.id, shelf_id: String(shelf), quantity: Number(row.quantity) })
      }
    }
    setIssues(problems)
    if (!Object.keys(problems).length) save({ allocations })
  }
  return <form className="stack operation-form entry-sheet" onSubmit={submit} noValidate>
    <p className="muted">{t('Save partial allocations as a draft. Confirmation requires every accepted unit to be allocated.')}</p>
    <fieldset className="stack procurement-fieldset" disabled={action.busy}>
      {shipment.items.map(item => <Card key={item.id} title={parts.get(item.purchase_order_item_id) ?? '#' + item.part_id}
        actions={item.accepted_quantity > 0 && <Button variant="secondary" disabled={count >= 400 || lines[item.id].length >= 20}
          onClick={() => setLines(current => ({ ...current, [item.id]: [...current[item.id], blankAllocation()] }))}>{t('Add allocation')}</Button>}>
        <Details items={[
          ['Accepted quantity', number(item.accepted_quantity)], ['Allocated quantity', invalid(item) ? '—' : number(totals.get(item.id))],
          ['Remaining to allocate', <output className={invalid(item) ? 'field-error' : 'quantity-readout'}>{invalid(item) ? t('Check shelf and quantity.') : number(item.accepted_quantity - totals.get(item.id))}</output>],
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
