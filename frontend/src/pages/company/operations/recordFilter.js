import { createElement } from 'react'
import { RecordFilter } from './RecordFilters'

export const recordFilter = key => ({
  key, render: (value, change) => createElement(RecordFilter, { field: key, value, change }),
})
