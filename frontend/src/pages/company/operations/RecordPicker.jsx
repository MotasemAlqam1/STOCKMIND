import { partName } from '../../../utils/partPresentation.mjs'
import { useId, useRef, useState } from 'react'
import { Button, Field, InputField, Pagination, ResourceState } from '../../../components/ui'
import { useLocale } from '../../../context/contexts'
import { useResource } from '../../../hooks/useResource'

export function RecordPicker({ label, name, loader, get, value, current, getLabel, disabledOption, onChange, error, activeOnly = true, clearable = false, searchable = true }) {
  const { t, language } = useLocale()
  const resultsId = useId()
  const trigger = useRef(null)
  const [open, setOpen] = useState(false)
  const [draft, setDraft] = useState('')
  const [query, setQuery] = useState({ search: '', page: 1 })
  const [chosen, setChosen] = useState(null)
  const selected = value && String(chosen?.id) === String(value) ? chosen
    : value && String(current?.id) === String(value) ? current : null
  const unresolved = useResource(get, value, Boolean(value && !selected && get))
  const record = selected ?? unresolved.data
  const labelFor = getLabel ?? (row => partName(row, language) ?? row.code)
  const selection = record ? labelFor(record) : value ? `#${value}` : ''
  const resource = useResource(loader, new URLSearchParams({ page: query.page, per_page: 15,
    ...(activeOnly && { is_active: 1 }), ...(query.search && { search: query.search }),
  }).toString(), open)

  function search() {
    const keyword = draft.trim()
    if (keyword.length === 1) return
    setQuery({ search: keyword, page: 1 })
  }

  function close() {
    setOpen(false)
    trigger.current?.focus()
  }

  return <div className="stack compact-gap operation-picker" onKeyDown={event => {
    if (event.key !== 'Escape' || !open) return
    event.preventDefault()
    event.stopPropagation()
    close()
  }}>
    <Field label={label} error={error}>{attributes => <Button {...attributes} ref={trigger} name={name} variant="secondary"
      aria-label={`${t(label)} · ${selection || t('Choose a record')}`}
      aria-controls={open ? resultsId : undefined} aria-expanded={open} onClick={() => setOpen(state => !state)}>
      {selection ? <bdi dir={record ? undefined : 'ltr'}>{selection}</bdi> : t('Choose a record')}
    </Button>}</Field>
    {clearable && value && <Button variant="ghost" onClick={() => { setChosen(null); onChange('') }}>{t('Clear selection')}</Button>}
    {open && <div id={resultsId} className="operation-picker-results stack compact-gap">
      {searchable && <div className="operation-search-row">
        <InputField label="Search records" type="search" value={draft} maxLength={100} onChange={event => setDraft(event.target.value)}
          onKeyDown={event => { if (event.key === 'Enter') { event.preventDefault(); search() } }} />
        <Button variant="secondary" onClick={search} disabled={draft.trim().length === 1}>{t('Search')}</Button>
      </div>}
      <ResourceState resource={resource} compact>{data => <>
        {data.data.length ? <ul className="operation-choices">{data.data.map(row => <li key={row.id}>
          <Button variant="ghost" disabled={disabledOption?.(row)} aria-pressed={String(value) === String(row.id)} onClick={() => {
            setChosen(row); onChange(String(row.id), row); close()
          }}><bdi>{labelFor(row)}</bdi>{row.sku && <small><bdi dir="ltr">{row.sku}</bdi></small>}</Button>
        </li>)}</ul> : <p className="muted">{t('No records found')}</p>}
        {data.meta.last_page > 1 && <Pagination page={data.meta.current_page} last={data.meta.last_page} total={data.meta.total}
          onPage={page => setQuery(previous => ({ ...previous, page }))} />}
      </>}</ResourceState>
    </div>}
  </div>
}
