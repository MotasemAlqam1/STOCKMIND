import { useState } from 'react'
import { useLocale } from '../../context/contexts'
import { useAction } from '../../hooks/useAction'
import { useResource } from '../../hooks/useResource'
import { warehouses } from '../../services/company'
import { ActionError, Badge, Button, Card, Empty, Feedback, InputField, Pagination, ResourceState, Submit } from '../../components/ui'

function AssignmentForm({ data, saved }) {
  const { t } = useLocale()
  const [selected, setSelected] = useState(() => new Map(data.warehouses.map(item => [item.id, item])))
  const [filter, setFilter] = useState('')
  const [query, setQuery] = useState({ search: '', page: 1 })
  const options = useResource(warehouses.options, new URLSearchParams({
    page: query.page, per_page: '15', ...(query.search && { search: query.search }),
  }).toString())
  const action = useAction()
  const original = new Set(data.warehouses.map(item => item.id))
  const dirty = original.size !== selected.size || [...selected.keys()].some(id => !original.has(id))

  function toggle(warehouse) {
    setSelected(previous => {
      const next = new Map(previous)
      if (next.has(warehouse.id)) next.delete(warehouse.id)
      else next.set(warehouse.id, warehouse)
      return next
    })
  }

  return <div className="stack card-form">
    <p className="muted">{t('Select active warehouses to assign. Existing inactive assignments can be kept or removed.')}</p>
    <h3 className="company-section-title">{t('Selected warehouses')}</h3>
    {selected.size ? <ul className="company-warehouse-list">
      {[...selected.values()].map((warehouse, index) => <li key={warehouse.id}>
        <span><bdi>{warehouse.name}</bdi> <small className="muted"><bdi>{warehouse.code}</bdi></small></span>
        {!warehouse.is_active && <Badge value="inactive" />}
        {action.error?.fields['warehouse_ids.' + index] && <small className="field-error">{t('Review this warehouse.')}</small>}
        <Button variant="ghost" disabled={action.busy} onClick={() => toggle(warehouse)}
          aria-label={t('Remove {warehouse}', { warehouse: warehouse.name })}>{t('Remove')}</Button>
      </li>)}
    </ul> : <Empty title="No warehouse assignments" />}
    <form className="company-search" onSubmit={event => {
      event.preventDefault()
      setQuery({ search: filter.trim(), page: 1 })
    }}>
      <InputField label="Search warehouses" type="search" maxLength={100} value={filter} onChange={event => setFilter(event.target.value)} />
      <Button type="submit" variant="secondary">{t('Search')}</Button>
    </form>
    <form className="stack" onSubmit={event => {
      event.preventDefault()
      if (!dirty) return
      void action.run(() => warehouses.save(data.employee_id, [...selected.keys()]), saved)
    }}>
      <ResourceState resource={options}>{result => <>
        {result.data.length ? <ul className="company-warehouse-list">
          {result.data.map(warehouse => <li key={warehouse.id}>
            <label className="check"><input type="checkbox" checked={selected.has(warehouse.id)} disabled={action.busy}
              onChange={() => toggle(warehouse)} /> <bdi>{warehouse.name}</bdi> <small className="muted"><bdi>{warehouse.code}</bdi></small></label>
          </li>)}
        </ul> : <Empty title="No active warehouses found" />}
        <Pagination page={result.meta.current_page} last={result.meta.last_page} total={result.meta.total}
          onPage={page => setQuery(previous => ({ ...previous, page }))} />
      </>}</ResourceState>
      {Object.keys(action.error?.fields ?? {}).some(key => key.startsWith('warehouse_ids')) &&
        <p className="field-error">{t('Review the selected warehouses.')}</p>}
      <ActionError error={action.error} />
      <div className="page-actions">
        <Submit action={action} disabled={!dirty}>Save assignments</Submit>
        <Button variant="secondary" disabled={!selected.size || action.busy} onClick={() => setSelected(new Map())}>{t('Clear selection')}</Button>
      </div>
    </form>
  </div>
}

export function WarehouseAssignments({ id }) {
  const assignments = useResource(warehouses.get, id)
  const [feedback, setFeedback] = useState('')
  return <section id="employee-warehouses">
    <Card title="Warehouse assignments">
      <Feedback message={feedback} />
      <ResourceState resource={assignments}>{data => <AssignmentForm data={data} saved={() => {
        setFeedback('Warehouse assignments updated.')
        assignments.refresh()
      }} />}</ResourceState>
    </Card>
  </section>
}
