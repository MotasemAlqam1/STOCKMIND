export function dateTime(value, locale, withTime = false) {
  if (!value) return '—'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'
  return new Intl.DateTimeFormat(locale, {
    dateStyle: 'medium', ...(withTime && { timeStyle: 'short' }), timeZone: 'UTC',
  }).format(date)
}

export function money(value, currency, locale) {
  if (value == null || !currency) return '—'
  return new Intl.NumberFormat(locale, {
    style: 'currency', currency, currencyDisplay: 'code', minimumFractionDigits: 2, maximumFractionDigits: 2,
  }).format(value)
}

export function monthName(iso, locale) {
  return new Intl.DateTimeFormat(locale, { month: 'short', year: '2-digit', timeZone: 'UTC' })
    .format(new Date(iso + '-01T00:00:00Z'))
}
