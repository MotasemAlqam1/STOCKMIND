import { useEffect, useRef, useState } from 'react'
import { Search, SlidersHorizontal } from 'lucide-react'
import { useSearchParams } from 'react-router'
import { useLocale } from '../context/contexts'
import { useResource } from '../hooks/useResource'
import { Button, Card, DataTable, InputField, PageHeader, Pagination, ResourceState, SelectField } from './ui'

function SearchFilter({ value, onSearch, minimum }) {
  const { t } = useLocale()
  const [draft, setDraft] = useState(null)
  const timer = useRef(null)
  useEffect(() => () => clearTimeout(timer.current), [value])
  const shown = draft?.base === value ? draft.text : value

  function change(event) {
    const text = event.target.value
    setDraft({ base: value, text })
    clearTimeout(timer.current)
    const query = text.trim()
    if (!query || query.length >= minimum) timer.current = setTimeout(() => onSearch(query), 300)
  }

  return <div className="search-field"><Search size={17} aria-hidden="true" />
    <input type="search" name="search" aria-label={t('Search')} placeholder={t('Search…')} value={shown} onChange={change} maxLength={100} />
  </div>
}

export function FilterField({ config, value, change }) {
  const { t } = useLocale()
  if (config.render) return config.render(value, change)
  if (config.options) return <SelectField name={config.key} label={config.label} value={value} onChange={event => change(event.target.value)}>
    <option value="">{t('All')}</option>
    {config.options.map(option => {
      const entry = typeof option === 'string' ? { value: option, label: option } : option
      return <option key={entry.value} value={entry.value}>{t(entry.label)}</option>
    })}
  </SelectField>
  return <InputField name={config.key} label={config.label} type={config.type ?? 'number'}
    {...((config.type ?? 'number') === 'number' && { min: config.min ?? 1, max: config.max, step: 1 })} value={value}
    maxLength={config.maxLength} onChange={event => change(config.transform ? config.transform(event.target.value) : event.target.value)} />
}

export function ListPage({ title, description, loader, filters = [], sorts, columns, actions, customTable, revision = 0, feedback,
  embedded = false, defaultSort = 'created_at', defaultDirection = 'desc', searchMinimum = 0, className = '' }) {
  const { t } = useLocale()
  const [params, setParams] = useSearchParams()
  const [expanded, setExpanded] = useState(false)
  const [cleared, setCleared] = useState(0)
  const keys = [...filters.map(filter => filter.key), 'sort', 'direction', 'page', 'per_page']
  const query = new URLSearchParams()
  keys.forEach(key => {
    const value = params.get(key)
    if (value && (key !== 'search' || value.trim().length >= searchMinimum)) query.set(key, value)
  })
  const resource = useResource(loader, query.toString(), true, revision)

  function change(key, value) {
    setParams(previous => {
      const next = new URLSearchParams(previous)
      if (value && (key !== 'page' || value !== '1')) next.set(key, value)
      else next.delete(key)
      if (key !== 'page') next.delete('page')
      return next
    }, { replace: key !== 'page' })
  }

  const searchable = filters.some(filter => filter.key === 'search')
  const extra = filters.filter(filter => filter.key !== 'search')
  return <div className={(embedded ? 'stack ' : 'stack page-stack ') + className}>
    {!embedded && <PageHeader title={title} description={description} actions={actions} />}
    {feedback}
    <Card title={embedded ? title : undefined} actions={embedded ? actions : undefined}>
      <div className="list-toolbar">
        {searchable && <SearchFilter key={cleared} minimum={searchMinimum} value={params.get('search') ?? ''} onSearch={value => change('search', value)} />}
        <div className="toolbar-actions">
          <Button variant="secondary" aria-expanded={expanded} onClick={() => setExpanded(open => !open)}><SlidersHorizontal size={16} />{t('Filters')}</Button>
          {!!query.toString() && <Button variant="ghost" onClick={() => {
            setCleared(value => value + 1)
            setParams({}, { replace: true })
          }}>{t('Clear filters')}</Button>}
        </div>
      </div>
      {expanded && <div className="filter-grid">
        {extra.map(filter => <FilterField key={filter.key} config={filter} value={params.get(filter.key) ?? ''} change={value => change(filter.key, value)} />)}
        <SelectField label="Sort by" value={params.get('sort') ?? defaultSort} onChange={event => change('sort', event.target.value)}>
          {sorts.map(([key, label]) => <option key={key} value={key}>{t(label)}</option>)}
        </SelectField>
        <SelectField label="Direction" value={params.get('direction') ?? defaultDirection} onChange={event => change('direction', event.target.value)}>
          <option value="desc">{t('Descending')}</option><option value="asc">{t('Ascending')}</option>
        </SelectField>
        <SelectField label="Rows per page" value={params.get('per_page') ?? '15'} onChange={event => change('per_page', event.target.value)}>
          {[15, 25, 50, 100].map(size => <option key={size} value={size}>{size}</option>)}
        </SelectField>
      </div>}
      <ResourceState resource={resource}>{data => <>
        {customTable ? customTable(data.data) : <DataTable columns={columns} rows={data.data} />}
        {data.meta && <Pagination page={data.meta.current_page} last={data.meta.last_page} total={data.meta.total}
          onPage={page => change('page', String(page))} />}
      </>}</ResourceState>
    </Card>
  </div>
}
