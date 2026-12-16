import { useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { useLocale } from '../../context/contexts'
import { companies, users } from '../../services/platform'
import { useResource } from '../../hooks/useResource'
import { companyStatuses, flags, roles, subscriptionStatuses } from '../../utils/values'
import { Badge, Button, Card, DataTable, Details, Empty, Feedback, PageHeader, Pagination, ResourceState } from '../../components/ui'
import { ConfirmAction } from '../../components/ConfirmAction'
import { ListPage } from '../../components/ListPage'

const companiesFilters = [
  { key: 'search' }, { key: 'status', label: 'Status', options: companyStatuses }, { key: 'plan_id', label: 'Plan ID' },
  { key: 'subscription_status', label: 'Subscription status', options: subscriptionStatuses },
  { key: 'from', label: 'Registered from', type: 'date' }, { key: 'to', label: 'Registered to', type: 'date' },
]
const userFilters = [
  { key: 'search' }, { key: 'role', label: 'Role', options: roles }, { key: 'company_id', label: 'Company ID' },
  { key: 'is_active', label: 'Account status', options: flags },
]
export function CompaniesList() {
  const { date } = useLocale()
  const columns = [
    { label: 'Company', wide: true, render: row => <Link className="row-link" to={'/platform/companies/' + row.id}><bdi>{row.name}</bdi></Link> },
    { label: 'Email address', wide: true, render: row => <bdi>{row.email}</bdi> },
    { label: 'Phone', render: row => <bdi>{row.phone ?? '—'}</bdi> },
    { label: 'Currency', render: row => row.currency },
    { label: 'Status', render: row => <Badge value={row.status} /> },
    { label: 'Registered', render: row => date(row.created_at) },
  ]
  return <ListPage title="Companies" toolbarFilter="status" dateMode="historical" description="Review company registrations and manage platform access."
    loader={companies.list} columns={columns} filters={companiesFilters}
    sorts={[[ 'created_at', 'Registered' ], ['name', 'Name'], ['status', 'Status'], ['id', 'ID']]} />
}

export function UsersList() {
  const { t, date } = useLocale()
  return <ListPage title="Users" toolbarFilter="role" description="Review platform and company accounts."
    loader={users.list} filters={userFilters}
    sorts={[[ 'created_at', 'Registered' ], ['name', 'Name'], ['email', 'Email address'], ['is_active', 'Account status'], ['id', 'ID']]}
    columns={[
      { label: 'Name', wide: true, render: row => <Link className="row-link" to={'/platform/users/' + row.id}><bdi>{row.name}</bdi></Link> },
      { label: 'Email address', wide: true, render: row => <bdi>{row.email}</bdi> },
      { label: 'Phone', render: row => <bdi>{row.phone ?? '—'}</bdi> },
      { label: 'Role', render: row => t(row.role) },
      { label: 'Company', wide: true, render: row => <bdi>{row.company?.name ?? t('Platform')}</bdi> },
      { label: 'Account status', render: row => <Badge value={row.is_active ? 'active' : 'inactive'} /> },
      { label: 'Registered', render: row => date(row.created_at) },
    ]} />
}

const transitions = {
  approve: { title: 'Approve company', description: 'Approval grants company status. Its subscription is activated separately.', label: 'Approve' },
  reject: { title: 'Reject company', description: 'Provide the reason for rejecting this registration.', label: 'Reject', reason: 'required', danger: true },
  suspend: { title: 'Suspend company', description: 'Suspension blocks operational access. Existing subscriptions remain unchanged.', label: 'Suspend', reason: 'optional', danger: true },
  reactivate: { title: 'Reactivate company', description: 'Operational access still requires a valid subscription.', label: 'Reactivate' },
}

export function CompanyDetails() {
  const { id } = useParams()
  const [params, setParams] = useSearchParams()
  const page = params.get('administrators_page') ?? '1'
  const { date, number, t, currency } = useLocale()
  const [dialog, setDialog] = useState(null)
  const [success, setSuccess] = useState('')
  const resource = useResource(companies.get, id + '/' + page)

  function open(action, company) {
    const config = transitions[action]
    setDialog({ ...config, subject: company.name, run: reason => companies.transition(id, action, config.reason && reason ? { reason } : {}) })
  }

  return <div className="stack page-stack management-page">
    {!resource.data && <PageHeader title="Company details" back="/platform/companies" />}
    <Feedback message={success} />
    <ResourceState resource={resource}>{({ data: company, details }) => {
      const actions = { pending: ['approve', 'reject'], active: ['suspend'], suspended: ['reactivate'] }[company.status] ?? []
      const subscription = details.current_subscription
      const history = Object.entries(details.subscription_history ?? {})
      return <>
        <PageHeader title={<bdi>{company.name}</bdi>} back="/platform/companies" actions={actions.map(action =>
          <Button key={action} variant={transitions[action].danger ? 'danger' : 'primary'} onClick={() => open(action, company)}>{t(transitions[action].label)}</Button>)} />
        <dl className="management-stats" aria-label={t('Operational summary')}>
          {[['Employees', details.employees_count], ['Warehouses', details.warehouses_count], ['Parts', details.parts_count]]
            .map(([label, value]) => <div className="card" key={label}><dt>{t(label)}</dt><dd>{number(value)}</dd></div>)}
        </dl>
        <div className="chart-row management-detail-grid">
          <Card title="Company information"><Details items={[
            ['Status', <Badge value={company.status} />], ['Email address', <bdi>{company.email}</bdi>],
            ['Phone', <bdi>{company.phone}</bdi>], ['Address', company.address], ['Registered', date(company.created_at)],
            ['Currency', company.currency], ['Approved by', company.approved_by?.name], ['Approved at', date(company.approved_at, true)],
            ...(company.rejection_reason ? [['Rejection reason', company.rejection_reason]] : []),
          ]} /></Card>
          <div className="stack">
            <Card title="Current subscription">
              {subscription ? <Details items={[
                ['Subscription', <Link className="row-link" to={'/platform/subscriptions/' + subscription.id}>#{subscription.id}</Link>],
                ['Plan', subscription.plan?.name ?? subscription.plan_snapshot?.name], ['Status', <Badge value={subscription.effective_status} />],
                ['Price', <bdi>{currency(subscription.price, subscription.currency)}</bdi>], ['Expires at', date(subscription.expires_at)],
              ]} /> : <Empty title="No current subscription" />}
            </Card>
            {history.length > 0 && <Card title="Subscription history"><Details items={
              history.map(([status, count]) => [status, number(count)])
            } /></Card>}
          </div>
        </div>
        <Card title="Company administrators">
          <DataTable rows={details.administrators} columns={[
            { label: 'Name', wide: true, render: user => <Link className="row-link" to={'/platform/users/' + user.id}><bdi>{user.name}</bdi></Link> },
            { label: 'Email address', wide: true, render: user => <bdi>{user.email}</bdi> },
            { label: 'Account status', render: user => <Badge value={user.is_active ? 'active' : 'inactive'} /> },
          ]} />
          {details.administrators_pagination?.last_page > 1 && <Pagination total={details.administrators_pagination.total}
            page={details.administrators_pagination.page} last={details.administrators_pagination.last_page}
            onPage={value => setParams({ administrators_page: String(value) })} />}
        </Card>
        <PaymentTotals rows={details.payments_by_currency} />
      </>
    }}</ResourceState>
    {dialog && <ConfirmAction config={dialog} onClose={() => setDialog(null)} onConflict={resource.refresh}
      onSuccess={() => { resource.refresh(); setSuccess('Company status updated.') }} />}
  </div>
}

export function PaymentTotals({ rows }) {
  const { currency } = useLocale()
  return <Card title="Payments by currency">
    <DataTable rows={(rows ?? []).map(row => ({ ...row, id: row.currency }))} columns={[
      { label: 'Currency', render: row => row.currency },
      { label: 'Gross collected', align: 'end', render: row => <bdi>{currency(row.gross, row.currency)}</bdi> },
      { label: 'Refunded amount', align: 'end', render: row => <bdi>{currency(row.refunded, row.currency)}</bdi> },
      { label: 'Net collected', align: 'end', render: row => <bdi>{currency(row.net, row.currency)}</bdi> },
    ]} />
  </Card>
}

export function UserDetails() {
  const { id } = useParams()
  const { date, t } = useLocale()
  const [dialog, setDialog] = useState(null)
  const [success, setSuccess] = useState('')
  const resource = useResource(users.get, id)

  function open(user) {
    const active = !user.is_active
    setDialog({
      title: active ? 'Activate account' : 'Deactivate account', label: active ? 'Activate' : 'Deactivate',
      subject: user.name, danger: !active, run: () => users.setActive(id, active),
      description: active ? 'The user will need to sign in again.' : 'This revokes the user’s current sessions and account access.',
    })
  }

  return <div className="stack page-stack management-page">
    {!resource.data && <PageHeader title="Account information" back="/platform/users" />}
    <Feedback message={success} />
    <ResourceState resource={resource}>{({ data: user }) => <>
      <PageHeader title={<bdi>{user.name}</bdi>} back="/platform/users" actions={user.role !== 'super_admin' && user.company
        ? <Button variant={user.is_active ? 'danger' : 'primary'} onClick={() => open(user)}>{t(user.is_active ? 'Deactivate' : 'Activate')}</Button>
        : null} />
      <Card title="Account information"><Details items={[
        ['Email address', <bdi>{user.email}</bdi>], ['Phone', <bdi>{user.phone ?? '—'}</bdi>],
        ['Role', t(user.role)], ['Company', user.company ? <Link className="row-link" to={'/platform/companies/' + user.company.id}>{user.company.name}</Link> : t('Platform')],
        ['Account status', <Badge value={user.is_active ? 'active' : 'inactive'} />], ['Registered', date(user.created_at)],
        ['Email verified at', date(user.email_verified_at)],
      ]} /></Card>
    </>}</ResourceState>
    {dialog && <ConfirmAction config={dialog} onClose={() => setDialog(null)} onConflict={resource.refresh}
      onSuccess={() => { resource.refresh(); setSuccess('Account status updated.') }} />}
  </div>
}
