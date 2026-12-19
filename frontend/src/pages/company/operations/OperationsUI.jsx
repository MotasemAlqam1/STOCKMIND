import { useState } from 'react'
import { Link } from 'react-router'
import { Plus } from 'lucide-react'
import { ConfirmAction } from '../../../components/ConfirmAction'
import { ListPage } from '../../../components/ListPage'
import { Badge, Button, Card, Details, LinkButton, ResourceState } from '../../../components/ui'
import { useLocale } from '../../../context/contexts'
import { useResource } from '../../../hooks/useResource'
import { subscriptions } from '../../../services/company'
import { CapacityDetails } from '../Usage'
import { standardFilters, standardSorts } from './listOptions'

export function OperationsList({ filters = standardFilters, sorts = standardSorts, defaultSort = sorts[0][0], ...props }) {
  return <ListPage toolbarFilter="is_active" {...props} filters={filters} sorts={sorts} defaultSort={defaultSort} defaultDirection="asc" searchMinimum={2} />
}

export function Identifier({ value }) {
  return value == null || value === '' ? '—' : <bdi className="operation-identifier" dir="ltr">{value}</bdi>
}

export function RecordLink({ to, record, field = 'name' }) {
  return <Link className="inline-link operation-inline" to={to}>{field === 'code' ? <Identifier value={record.code} /> : <bdi>{record[field]}</bdi>}</Link>
}

export function AddRecord({ children, to, onClick }) {
  const { t } = useLocale()
  const content = <><Plus size={16} aria-hidden="true" />{t(children)}</>
  return to ? <LinkButton to={to}>{content}</LinkButton> : <Button onClick={onClick}>{content}</Button>
}

export function Capacity({ kind, revision, compact = false }) {
  const resource = useResource(subscriptions.usage, '', true, revision)
  return <Card className={'operation-capacity' + (compact ? ' operation-capacity-compact' : '')} title={kind === 'warehouses' ? 'Warehouse capacity' : 'Part capacity'}>
    <ResourceState resource={resource} compact>{data => <CapacityDetails usage={data[kind]} />}</ResourceState>
  </Card>
}

export function Lifecycle({ record, run, onSaved, onConflict, reason, subject, parentBlocked = false }) {
  const { t } = useLocale()
  const [confirm, setConfirm] = useState(false)
  const active = record.is_active
  const label = active ? 'Deactivate' : 'Activate'
  return <>
    <Button variant="secondary" onClick={() => setConfirm(true)} disabled={!active && parentBlocked}>{t(label)}</Button>
    {confirm && <ConfirmAction config={{ title: active ? 'Confirm deactivation' : 'Confirm activation', label,
      description: active ? reason : 'This restores the record to active status when it meets the current requirements.',
      subject: <bdi>{subject ?? record.name ?? record.code}</bdi>, danger: active, run }}
    onClose={() => setConfirm(false)} onSuccess={onSaved} onConflict={onConflict} />}
  </>
}

export function RecordFacts({ record, items }) {
  const { date } = useLocale()
  return <Details items={[
    ['Status', <Badge value={record.is_active ? 'active' : 'inactive'} />], ...items,
    ['Created at', date(record.created_at, true)], ['Updated at', date(record.updated_at, true)],
  ]} />
}
