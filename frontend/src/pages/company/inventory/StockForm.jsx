import { partName } from '../../../utils/partPresentation.mjs'
import { floorLabel, shelfLabel } from '../../../utils/locationPresentation.mjs'
import { useCallback, useEffect, useState } from 'react'
import { useNavigate } from 'react-router'
import { ActionError, Button, Card, Details, Dialog, Empty, InputField, LinkButton, PageHeader, ResourceState, SelectField, Submit, TextareaField } from '../../../components/ui'
import { canAccessWarehouse } from '../../../context/workspaceAccess.mjs'
import { useAuth, useLocale } from '../../../context/contexts'
import { useAction } from '../../../hooks/useAction'
import { useResource } from '../../../hooks/useResource'
import { parts } from '../../../services/catalog'
import { inventory } from '../../../services/inventory'
import { floors, shelves, warehouses } from '../../../services/warehouses'
import { RecordPicker } from '../operations/RecordPicker'
import { clearPendingStock, readPendingStock, retainPendingStock } from './pendingStock'
import { base, MAX_QUANTITY, operations, reasons } from './stockOptions'

const emptyLocation = { warehouse: '', floor: '', shelf: '', location: null }

function LocationPicker({ title, value, change, error }) {
  const { number } = useLocale()
  const loadFloors = useCallback((query, signal) => floors.list(value.warehouse, query, signal), [value.warehouse])
  const loadShelves = useCallback((query, signal) => shelves.list(value.warehouse, value.floor, query, signal), [value.warehouse, value.floor])
  return <Card title={title} className="operation-form-card">
    <div className="form-grid">
      <RecordPicker label="Warehouse" loader={warehouses.list} value={value.warehouse} onChange={(warehouse, row) =>
        change({ ...emptyLocation, warehouse, location: { warehouse: row } })} />
      {value.warehouse && <RecordPicker key={value.warehouse} label="Floor" loader={loadFloors} value={value.floor} getLabel={row => floorLabel(row, number)} onChange={(floor, row) =>
        change({ ...value, floor, shelf: '', location: { warehouse: value.location.warehouse, floor: row } })} />}
      {!!value.floor && <RecordPicker key={value.warehouse + '/' + value.floor} label="Shelf" loader={loadShelves} value={value.shelf} error={error}
        onChange={(shelf, row) => change({ ...value, shelf, location: { ...value.location, code: row.code } })} />}
    </div>
  </Card>
}

function stockQuery(part, shelf) {
  return new URLSearchParams({ part_id: part, shelf_id: shelf }).toString()
}

function Preview({ part, source, destination, quantity }) {
  const { t, number } = useLocale()
  const from = useResource(inventory.summary, stockQuery(part, source), Boolean(part && source))
  const to = useResource(inventory.summary, stockQuery(part, destination), Boolean(part && destination))
  if (!part || (!source && !destination)) return null
  if (source && source === destination) return <p role="alert" className="notice notice-error">{t('Choose different shelves.')}</p>
  const shortage = source && from.data && BigInt(quantity) > BigInt(from.data.units_on_hand)
  return <Card title="Stock preview" className="operation-form-card">
    <div className="company-card-body stack compact-gap" aria-live="polite">
      {!!source && <ResourceState resource={from} compact>{data => <Details items={[
        ['Available at source', number(BigInt(data.units_on_hand))],
        ['Deduct', quantity ? number(quantity) : '—'],
        ...(quantity ? [['Projected source', BigInt(quantity) > BigInt(data.units_on_hand)
          ? <span role="alert" className="field-error">{t('Insufficient stock')}</span>
          : number(BigInt(data.units_on_hand) - BigInt(quantity))]] : []),
      ]} />}</ResourceState>}
      {!!destination && <ResourceState resource={to} compact>{data => <Details items={[
        ['Destination on hand', number(BigInt(data.units_on_hand))],
        ['Add units', quantity ? number(quantity) : '—'],
        ...(quantity && !shortage ? [['Projected destination', number(BigInt(data.units_on_hand) + BigInt(quantity))]] : []),
      ]} />}</ResourceState>}
      {source && destination && !shortage && <strong>{t('Total stock stays the same.')}</strong>}
      <p className="muted">{t('The server checks stock again when you submit.')}</p>
    </div>
  </Card>
}

export function StockForm({ operation, storageKey }) {
  const { access } = useAuth()
  const inScope = location => access.role === 'company_admin' || canAccessWarehouse(access, location.warehouse)
  const { t, number, language } = useLocale()
  const navigate = useNavigate()
  const [part, setPart] = useState('')
  const [selectedPart, setSelectedPart] = useState(null)
  const [source, setSource] = useState(emptyLocation)
  const [destination, setDestination] = useState(emptyLocation)
  const [quantity, setQuantity] = useState('')
  const [reason, setReason] = useState('')
  const [direction, setDirection] = useState('in')
  const [notes, setNotes] = useState('')
  const [errors, setErrors] = useState({})
  const [pending, setPending] = useState(() => readPendingStock(storageKey, operation))
  const [confirm, setConfirm] = useState(false)
  const [confirmRetry, setConfirmRetry] = useState(false)
  const action = useAction()
  const transfer = operation === 'transfer'
  const deducts = operation === 'issue' || (operation === 'adjustment' && direction === 'out')
  const requiresNotes = operation === 'receipt' || operation === 'adjustment' || (operation === 'issue' && reason === 'other')
  const pendingInScope = !pending?.restored || access.role === 'company_admin'
    || (pending.warehouseIds?.length === (transfer ? 2 : 1) && pending.warehouseIds.every(id => canAccessWarehouse(access, id)))
  const count = /^\d+$/.test(quantity) && Number(quantity) >= 1 && Number(quantity) <= MAX_QUANTITY ? Number(quantity) : 0

  useEffect(() => {
    if (!pending || pending.retained) return
    const warn = event => { event.preventDefault(); event.returnValue = '' }
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [pending])

  function fieldError(name) {
    return errors[name] ?? action.error?.fields[name]
  }

  function createPayload() {
    const located = inScope(source) ? source.shelf : ''
    const next = {}
    const validId = value => /^[1-9]\d*$/.test(value) && Number.isSafeInteger(Number(value))
    const required = ['Choose a valid record.']
    if (!validId(part)) next.part_id = required
    if (!validId(located)) next[transfer ? 'from_shelf_id' : 'shelf_id'] = required
    if (transfer && (!inScope(destination) || !validId(destination.shelf) || destination.shelf === located)) {
      next.to_shelf_id = [destination.shelf === located && located ? 'Choose a different destination shelf.' : required[0]]
    }
    if (!count) next.quantity = ['Enter a whole quantity from 1 to 4,294,967,295.']
    if (operation === 'issue' && !reason) next.issue_reason = ['Choose an issue reason.']
    const note = notes.replace(/\r\n?/g, '\n').trim()
    if (requiresNotes && !note) next.notes = ['This field is required.']
    setErrors(next)
    if (Object.keys(next).length) return null
    return {
      part_id: Number(part), quantity: count,
      ...(transfer ? { from_shelf_id: Number(located), to_shelf_id: Number(destination.shelf) } : { shelf_id: Number(located) }),
      ...(operation === 'issue' && { issue_reason: reason }),
      ...(operation === 'adjustment' && { direction }),
      ...(note && { notes: note }),
    }
  }

  function send(payload) {
    if (!pendingInScope) return
    void action.run(async () => {
      const original = pending ?? { key: crypto.randomUUID(), payload: Object.freeze(payload), uncertain: false,
        warehouseIds: transfer ? [source.warehouse, destination.warehouse] : [source.warehouse] }
      const command = { ...original, retained: retainPendingStock(storageKey, operation, original) }
      setPending(command)
      try {
        const result = await inventory[operation](command)
        clearPendingStock(storageKey, command.key)
        return result
      } catch (error) {
        const status = error.response?.status
        const uncertain = command.uncertain || !status || status >= 500 || error.response?.data?.code === 'inventory_idempotency_conflict'
        const retry = uncertain || status === 419 || status === 429
        if (!retry) clearPendingStock(storageKey, command.key)
        setPending(retry ? { ...command, uncertain } : null)
        throw error
      } finally {
        setConfirm(false)
        setConfirmRetry(false)
      }
    }, ({ movement, replay }) => {
      setPending(null)
      navigate(base + '/movements/' + movement.id, { replace: true, state: { saved: true, replay } })
    })
  }

  function submit(event) {
    event.preventDefault()
    if (pending?.restored) { setConfirmRetry(true); return }
    if (pending) { send(); return }
    const payload = createPayload()
    if (payload && transfer) setConfirm(payload)
    else if (payload) send(payload)
  }

  if (!pendingInScope) return <div className="stack page-stack">
    <PageHeader title={operations[operation]} back={base} />
    <Card><Empty title="This account cannot access the requested area."
      action={<LinkButton to={base + '/movements'}>{t('Movement history')}</LinkButton>} /></Card>
  </div>

  return <div className="stack page-stack">
    <PageHeader title={operations[operation]} back={base} />
    <form className="stack operation-form stock-form" onSubmit={submit} noValidate>
      {!pending?.restored && <fieldset className="stack operation-fieldset" disabled={action.busy || Boolean(pending)}>
        <Card title="Stock details" className="operation-form-card"><div className="form-grid">
          <RecordPicker label="Part" loader={parts.list} value={part} error={fieldError('part_id')} onChange={(value, row) => {
            setPart(value); setSelectedPart(row)
          }} />
          <InputField label="Quantity" name="quantity" type="number" min="1" max={MAX_QUANTITY} step="1" required dir="ltr"
            value={quantity} error={quantity && !count ? ['Enter a positive whole quantity.'] : fieldError('quantity')} onChange={event => setQuantity(event.target.value)} />
          {operation === 'issue' && <SelectField label="Issue reason" name="issue_reason" value={reason} required
            error={fieldError('issue_reason')} onChange={event => setReason(event.target.value)}>
            <option value="">{t('Choose an issue reason.')}</option>
            {Object.entries(reasons).map(([key, label]) => <option key={key} value={key}>{t(label)}</option>)}
          </SelectField>}
          {operation === 'adjustment' && <fieldset className="direction-choice">
            <legend>{t('Adjustment direction')}</legend>
            {['in', 'out'].map(value => <label key={value}>
              <input name="direction" type="radio" checked={direction === value} onChange={() => setDirection(value)} />
              <span aria-hidden="true">{value === 'in' ? '＋' : '−'}</span>
              {t(value === 'in' ? 'Increase stock · Adjustment in' : 'Decrease stock · Adjustment out')}
            </label>)}
            {fieldError('direction') && <small role="alert">{t(fieldError('direction')[0])}</small>}
          </fieldset>}
          <div className="operation-field-wide">
            {requiresNotes || fieldError('notes')
              ? <TextareaField label="Notes" name="notes" required={requiresNotes} maxLength={2000} rows={2}
                value={notes} error={fieldError('notes')} onChange={event => setNotes(event.target.value)} />
              : <details className="workflow-details"><summary>{t('Optional notes')}{notes.trim() && ' •'}</summary>
                <TextareaField label="Notes" name="notes" maxLength={2000} rows={2}
                  value={notes} onChange={event => setNotes(event.target.value)} /></details>}
          </div>
        </div></Card>
        <LocationPicker title={transfer || deducts ? 'Source location' : 'Destination location'} value={source} change={setSource}
          error={fieldError(transfer ? 'from_shelf_id' : 'shelf_id')} />
        {transfer && <LocationPicker title="Destination location" value={destination} change={setDestination} error={fieldError('to_shelf_id')} />}
      </fieldset>}
      <Preview part={part} source={transfer || deducts ? source.shelf : ''} destination={transfer ? destination.shelf : deducts ? '' : source.shelf} quantity={count} />
      <ActionError error={action.error} />
      {fieldError('idempotency_key') && <p className="field-error">{t('The stock request key was rejected.')}</p>}
      {Object.keys(errors).some(key => key.includes('shelf_id')) && <p role="alert" className="field-error">
        {t(errors.to_shelf_id?.[0] ?? errors.from_shelf_id?.[0] ?? errors.shelf_id?.[0])}</p>}
      {pending?.restored && <p role="status" className="notice">{t('A previous submission may have recorded stock. Review the saved command before retrying.')}</p>}
      {(!pending || !pending.retained) && <p role="status" className="notice">{t('Commands with notes are kept only on this page. If a result is unclear after leaving or reloading, check Movement History before submitting again.')}</p>}
      {pending && !pending.retained && <p role="alert" className="notice">{t('Keep this page open to retry the original command. If you leave, check Movement History before submitting again.')}</p>}
      <div className="page-actions"><Submit action={action}>{pending ? 'Retry original command' : transfer ? 'Review transfer' : 'Post stock movement'}</Submit></div>
    </form>
    {confirmRetry && pending?.restored && <Dialog title="Confirm stock retry" busy={action.busy} onClose={() => setConfirmRetry(false)}>
      <div className="dialog-body stack">
        <Details items={[
          ['Part ID', pending.payload.part_id], ['Quantity', number(pending.payload.quantity)],
          ['Shelf ID', pending.payload.shelf_id],
          ['Source shelf', pending.payload.from_shelf_id], ['Destination shelf', pending.payload.to_shelf_id],
          ['Issue reason', pending.payload.issue_reason && t(reasons[pending.payload.issue_reason])],
        ]} />
        <div className="dialog-actions"><Button variant="secondary" onClick={() => setConfirmRetry(false)} disabled={action.busy}>{t('Cancel')}</Button>
          <Button busy={action.busy} onClick={() => send()}>{t('Retry original command')}</Button></div>
      </div>
    </Dialog>}
    {confirm && <Dialog title="Confirm stock transfer" busy={action.busy} onClose={() => setConfirm(false)}>
      <div className="dialog-body stack">
        <Details items={[
          ['Part', <bdi>{partName(selectedPart, language)}</bdi>], ['Quantity', number(confirm.quantity)],
          ['Source location', <bdi>{shelfLabel(source.location, number)}</bdi>], ['Destination location', <bdi>{shelfLabel(destination.location, number)}</bdi>],
        ]} />
        <div className="dialog-actions"><Button variant="secondary" onClick={() => setConfirm(false)} disabled={action.busy}>{t('Cancel')}</Button>
          <Button busy={action.busy} onClick={() => send(confirm)}>{t('Post stock movement')}</Button></div>
      </div>
    </Dialog>}
  </div>
}
