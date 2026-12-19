import { useEffect, useId, useRef, useState } from 'react'
import { FileSearch, Search, SlidersHorizontal } from 'lucide-react'
import { useSearchParams } from 'react-router'
import { useLocale } from '../context/contexts'
import { useResource } from '../hooks/useResource'
import { validateDateRange } from '../utils/dateRange.mjs'
import { DateRangeFilter } from './DateRangeFilter'
import { Button, Card, DataTable, Dialog, Empty, InputField, PageHeader, Pagination, ResourceState, SelectField } from './ui'

function SearchFilter({ value, onSearch, minimum }) {
  const { t } = useLocale()
  const [draft, setDraft] = useState(null)
  const timer = useRef(null)
  const search = useRef(onSearch)
  useEffect(() => { search.current = onSearch }, [onSearch])
  useEffect(() => () => clearTimeout(timer.current), [value])
  const shown = draft?.base === value ? draft.text : value

  function change(event) {
    const text = event.target.value
    setDraft({ base: value, text })
    clearTimeout(timer.current)
    const query = text.trim()
    if (!query || query.length >= minimum) timer.current = setTimeout(() => search.current(query), 300)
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
  embedded = false, defaultSort = 'created_at', defaultDirection = 'desc', searchMinimum = 0, className = '', dateMode, emptyTitle, emptyAction, toolbarFilter }) {
  const { t, number } = useLocale()
  const [params, setParams] = useSearchParams()
  const [expanded, setExpanded] = useState(false)
  const [cleared, setCleared] = useState(0)
  const filtersButton = useRef(null)
  const closeFiltersButton = useRef(null)
  const filtersId = useId()
  const keys = [...filters.map(filter => filter.key), 'sort', 'direction', 'page', 'per_page']
  const query = new URLSearchParams()
  keys.forEach(key => {
    const value = params.get(key)
    if (value && (key !== 'search' || value.trim().length >= searchMinimum)) query.set(key, value)
  })
  const dateFields = dateMode ? filters.filter(({ type }) => type === 'date' || type === 'datetime-local') : []
  const dates = dateFields.map(({ key }) => query.get(key) ?? '')
  const invalidDates = dateMode && validateDateRange(dates, { mode: dateMode }).some(Boolean)
  const resource = useResource(loader, query.toString(), !invalidDates, revision, Boolean(toolbarFilter))
  const refreshing = Boolean(toolbarFilter && resource.loading && resource.data && resource.dataArgument === query.toString())
  const dateRejection = resource.error?.status === 422 && dateFields.some(({ key }) => resource.error.fields[key])
    ? resource.error : null
  const filtersOpen = expanded || invalidDates || Boolean(dateRejection)
  const filtered = filters.some(({ key }) => query.has(key))

  function clearFilters() {
    (closeFiltersButton.current ?? filtersButton.current)?.focus()
    setCleared(value => value + 1)
    setParams({}, { replace: true })
  }

  function changeDates(values) {
    if (values.every((value, index) => value === dates[index])) return
    (closeFiltersButton.current ?? filtersButton.current)?.focus()
    setParams(previous => {
      const next = new URLSearchParams(previous)
      dateFields.forEach(({ key }, index) => {
        if (values[index]) next.set(key, values[index])
        else next.delete(key)
      })
      next.delete('page')
      return next
    }, { replace: true })
  }

  function change(key, value) {
    if ((params.get(key) ?? '') === value) return
    setParams(previous => {
      const next = new URLSearchParams(previous)
      if (value && (key !== 'page' || value !== '1')) next.set(key, value)
      else next.delete(key)
      if (key !== 'page') next.delete('page')
      return next
    }, { replace: key !== 'page' })
  }

  const searchable = filters.some(filter => filter.key === 'search')
  const primary = filters.find(filter => filter.key === toolbarFilter)
  const extra = filters.filter(filter => filter.key !== 'search' && filter !== primary && !dateFields.includes(filter))
  const advancedCount = [...extra, ...dateFields].filter(({ key }) => query.has(key)).length
  const showInline = toolbarFilter ? !expanded && (invalidDates || dateRejection) : filtersOpen
  const pageSize = params.get('per_page') ?? '15'
  const pageSizes = ['15', '25', '50', '100']
  if (toolbarFilter && /^(?:[1-9]\d?|100)$/.test(pageSize) && !pageSizes.includes(pageSize)) pageSizes.unshift(pageSize)
  const advancedFilters = <>
      <div className="filter-grid">
        {extra.map(filter => <FilterField key={filter.key} config={filter} value={params.get(filter.key) ?? ''} change={value => change(filter.key, value)} />)}
        <SelectField label="Sort by" value={params.get('sort') ?? defaultSort} onChange={event => change('sort', event.target.value)}>
          {sorts.map(([key, label]) => <option key={key} value={key}>{t(label)}</option>)}
        </SelectField>
        <SelectField label="Direction" value={params.get('direction') ?? defaultDirection} onChange={event => change('direction', event.target.value)}>
          <option value="desc">{t('Descending')}</option><option value="asc">{t('Ascending')}</option>
        </SelectField>
        <SelectField label="Rows per page" value={pageSize} onChange={event => change('per_page', event.target.value)}>
          {pageSizes.map(size => <option key={size} value={size}>{size}</option>)}
        </SelectField>
      </div>
      {dateFields.length > 0 && <div className="list-date-range">
        <DateRangeFilter key={cleared + ':' + dates.join('|')} range={dates} fields={dateFields} mode={dateMode}
          onApply={changeDates} rejectedRange={dates} rejection={dateRejection} />
      </div>}
  </>

  return <div className={(embedded ? 'stack ' : 'stack page-stack ') + (toolbarFilter ? 'management-page ' : '') + className}>
    {!embedded && <PageHeader title={title} description={description} actions={actions} />}
    {feedback}
    <Card className="list-card" title={embedded ? title : undefined} actions={embedded ? actions : undefined}>
      <div className="list-toolbar">
        {searchable && <SearchFilter key={cleared} minimum={searchMinimum} value={params.get('search') ?? ''} onSearch={value => change('search', value)} />}
        {primary && <div className="toolbar-primary"><FilterField config={primary} value={params.get(primary.key) ?? ''}
          change={value => change(primary.key, value)} /></div>}
        <div className="toolbar-actions">
          <Button ref={filtersButton} variant="secondary" aria-expanded={toolbarFilter ? expanded : filtersOpen} aria-haspopup={toolbarFilter ? 'dialog' : undefined}
            aria-controls={toolbarFilter ? (expanded ? filtersId : undefined) : (showInline ? filtersId : undefined)}
            onClick={() => setExpanded(toolbarFilter ? !expanded : !filtersOpen)}>
            <SlidersHorizontal size={16} aria-hidden="true" />{t('Filters')}
            {advancedCount > 0 && <span className="filter-count">{number(advancedCount)}</span>}
          </Button>
          {!!query.toString() && <Button variant="ghost" onClick={clearFilters}>{t('Clear filters')}</Button>}
        </div>
      </div>
      {showInline && <div id={filtersId}>{advancedFilters}</div>}
      {refreshing && <p className="management-refreshing" role="status">{t('Updating results…')}</p>}
      {!dateRejection && <ResourceState resource={refreshing ? { ...resource, loading: false } : resource}>{data => <>
        {!data.data.length && filtered ? <Empty title="No results match your filters" detail="Try changing or clearing your filters."
          icon={FileSearch} action={<Button variant="ghost" onClick={clearFilters}>{t('Clear filters')}</Button>} />
          : !data.data.length && emptyTitle ? <Empty title={emptyTitle} action={emptyAction} />
            : customTable ? customTable(data.data) : <DataTable columns={columns} rows={data.data} label={title} />}
        {data.meta && <Pagination page={data.meta.current_page} last={data.meta.last_page} total={data.meta.total}
          loading={resource.loading} onPage={page => change('page', String(page))} />}
      </>}</ResourceState>}
    </Card>
    {toolbarFilter && expanded && <Dialog id={filtersId} title="Filters" onClose={() => setExpanded(false)} wide>
      <div className="management-filter-body">{advancedFilters}</div>
      <div className="dialog-actions management-filter-footer">
        {!!query.toString() && <Button variant="ghost" onClick={clearFilters}>{t('Clear filters')}</Button>}
        <Button ref={closeFiltersButton} variant="secondary" onClick={() => setExpanded(false)}>{t('Close')}</Button>
      </div>
    </Dialog>}
  </div>
}
