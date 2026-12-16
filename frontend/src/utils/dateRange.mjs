export const utcToday = (now = new Date()) => now.toISOString().slice(0, 10)

const datePattern = /^\d{4}-\d{2}-\d{2}$/
const timestampPattern = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/

export function validRangeValue(value, mode) {
  const timestamp = mode === 'timestamp'
  if (!(timestamp ? timestampPattern : datePattern).test(value)) return false
  const parsed = new Date(timestamp ? value : value + 'T00:00:00Z')
  return Number.isFinite(parsed.getTime()) && parsed.toISOString().slice(0, timestamp ? 19 : 10) === (timestamp ? value.slice(0, -1) : value)
}

export function validateDateRange([start, end], { mode = 'historical', today = utcToday(), maxMonths } = {}) {
  const errors = [
    start && !validRangeValue(start, mode) ? 'Enter a valid start date.' : '',
    end && !validRangeValue(end, mode) ? 'Enter a valid end date.' : '',
  ]
  if (mode === 'historical') {
    if (!errors[0] && start > today) errors[0] = 'Start date cannot be after today (UTC).'
    if (!errors[1] && end > today) errors[1] = 'End date cannot be after today (UTC).'
  }
  if (errors.some(Boolean) || !start) return errors
  if (end && (end < start || (mode === 'timestamp' && start === end))) {
    errors[1] = mode === 'timestamp' ? 'End time must be later than the start time.' : 'End date must be on or after the start date.'
  } else if (maxMonths && monthIndex(end || today) - monthIndex(start) >= maxMonths) {
    errors[1] = 'Choose a range of at most 24 calendar months.'
  }
  return errors
}

function monthIndex(date) {
  return Number(date.slice(0, 4)) * 12 + Number(date.slice(5, 7))
}
