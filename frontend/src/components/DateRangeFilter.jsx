import { useEffect, useId, useState } from 'react'
import { CalendarDays, RefreshCw } from 'lucide-react'
import { useLocale } from '../context/contexts'
import { utcToday, validateDateRange, validRangeValue } from '../utils/dateRange.mjs'
import { Button } from './ui'
import './date-range.css'

const defaults = [{ key: 'from', label: 'From' }, { key: 'to', label: 'To' }]
const emptyRange = ['', '']

function useUtcToday() {
  const [today, setToday] = useState(utcToday)
  useEffect(() => {
    let timer
    function schedule() {
      const date = utcToday()
      setToday(date)
      timer = setTimeout(schedule, Date.parse(date + 'T00:00:00Z') + 86400000 - Date.now())
    }
    schedule()
    return () => clearTimeout(timer)
  }, [])
  return today
}

function fieldMessage(error, key) {
  const original = error?.fields?.[key]?.[0]
  if (original === 'Select an ordered range spanning at most 24 calendar months.') return 'Choose a range of at most 24 calendar months.'
  if (original === 'The until timestamp must be later than since.') return 'End time must be later than the start time.'
  if (!original) return ''
  const dateMessages = ['Enter a valid start date.', 'Enter a valid end date.', 'Start date cannot be after today (UTC).',
    'End date cannot be after today (UTC).', 'End date must be on or after the start date.']
  return dateMessages.includes(original) ? original : 'Review this field.'
}

export function DateRangeFilter({ range, fields = defaults, mode = 'historical', maxMonths, loading, onApply,
  onRefresh, onReset, rejection, rejectedRange }) {
  const { t } = useLocale()
  const id = useId()
  const today = useUtcToday()
  const [draft, setDraft] = useState(range)
  const [bad, setBad] = useState([false, false])
  const timestamp = mode === 'timestamp'
  const validation = validateDateRange(draft, { mode, maxMonths, today })
  const rejected = rejection && draft.every((value, index) => value === rejectedRange?.[index])
  const messages = fields.map(({ key }, index) => bad[index]
    ? (index === 0 ? 'Enter a valid start date.' : 'Enter a valid end date.')
    : validation[index] || (rejected && fieldMessage(rejection, key)))
  const fallback = rejected && !messages.some(Boolean)
  const boundaries = draft.map(value => validRangeValue(value, mode) && (mode !== 'historical' || value <= today) ? value : '')

  function read(event, index) {
    const { value, validity } = event.currentTarget
    const canonical = value && timestamp ? value + (value.length === 16 ? ':00Z' : 'Z') : value
    setDraft(previous => previous[index] === canonical ? previous : previous.map((item, i) => i === index ? canonical : item))
    setBad(previous => previous[index] === validity.badInput ? previous : previous.map((item, i) => i === index ? validity.badInput : item))
  }

  function submit(event) {
    event.preventDefault()
    const invalid = fields.some(({ key }) => event.currentTarget.elements.namedItem(key).validity.badInput)
    if (!loading && !rejected && !invalid && !validateDateRange(draft, { mode, maxMonths }).some(Boolean)) onApply(draft)
  }

  const asInput = value => timestamp ? value.slice(0, -1) : value
  return <form className={'range-form date-range-form' + (onRefresh ? ' dashboard-range' : '')} onSubmit={submit} noValidate>
    <div className="date-range-controls">
      {onRefresh && <span className="range-icon"><CalendarDays size={17} aria-hidden="true" /></span>}
      {fields.map(({ key, label }, index) => {
        const inputId = id + '-' + key
        return <div className="field" key={key}>
          <label htmlFor={inputId}>{t(label)}</label>
          <input id={inputId} name={key} type={timestamp ? 'datetime-local' : 'date'} dir={timestamp ? 'ltr' : undefined}
            step={timestamp ? 1 : undefined} value={asInput(draft[index])} onChange={event => read(event, index)}
            onInput={event => read(event, index)}
            min={index === 1 && boundaries[0] ? asInput(boundaries[0]) : undefined}
            max={index === 0 && boundaries[1] ? asInput(boundaries[1]) : mode === 'historical' ? today : undefined}
            aria-invalid={messages[index] ? true : undefined}
            aria-describedby={messages[index] ? inputId + '-error' : fallback ? id + '-error' : undefined} />
        </div>
      })}
      <div className="date-range-actions">
        <Button variant="secondary" type="submit" disabled={loading || rejected || messages.some(Boolean)}>{t('Apply range')}</Button>
        {onRefresh && <Button variant="secondary" disabled={loading} onClick={onRefresh}>
          <RefreshCw size={15} aria-hidden="true" />{t('Refresh')}
        </Button>}
        {onReset && <Button variant="ghost" disabled={loading || (!draft.some(Boolean) && !bad.some(Boolean) && !range.some(Boolean))}
          onClick={event => {
            event.currentTarget.form.reset()
            setDraft(emptyRange)
            setBad([false, false])
            onReset()
          }}>{t('Reset range')}</Button>}
      </div>
    </div>
    <div className="date-range-feedback" aria-live="polite">
      {messages.map((message, index) => message && <p key={fields[index].key} id={id + '-' + fields[index].key + '-error'}>
        <strong>{t(fields[index].label)}</strong> <span>{t(message)}</span>
      </p>)}
      {fallback && <p id={id + '-error'}>{t('Review the selected date range.')}</p>}
    </div>
  </form>
}
