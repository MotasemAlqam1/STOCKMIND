import { createElement } from 'react'
import { Badge } from '../../../components/ui'

export const standardFilters = [{ key: 'search' }, { key: 'is_active', label: 'Status', options: [
  { value: '1', label: 'Active' }, { value: '0', label: 'Inactive' },
] }]
export const standardSorts = [['name', 'Name'], ['code', 'Code'], ['id', 'ID'], ['created_at', 'Created at'], ['is_active', 'Status']]
export const statusColumn = { label: 'Status', render: row => createElement(Badge, { value: row.is_active ? 'active' : 'inactive' }) }
