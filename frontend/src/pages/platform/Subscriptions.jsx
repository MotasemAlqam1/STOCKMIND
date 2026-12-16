import { useState } from 'react'
import { Plus } from 'lucide-react'
import { Link, useLocation, useNavigate, useParams } from 'react-router'
import { useLocale } from '../../context/contexts'
import { useAction } from '../../hooks/useAction'
import { useResource } from '../../hooks/useResource'
import { companies, plans, subscriptions } from '../../services/platform'
import { billingCycles, providers, subscriptionStatuses } from '../../utils/values'
import { ActionError, Badge, Button, Card, Details, Feedback, InputField, LinkButton, PageHeader, Pagination, ResourceState, SelectField, Submit } from '../../components/ui'
import { ConfirmAction } from '../../components/ConfirmAction'
import { ListPage } from '../../components/ListPage'
import { PaymentTotals } from './Directory'

export function SubscriptionsList() {
  const { t, date, currency } = useLocale()
  return <ListPage title="Subscriptions" toolbarFilter="status" dateMode="calendar" description="Review purchased plans, renewals, and access periods."
    loader={subscriptions.list} actions={<LinkButton to="/platform/subscriptions/new"><Plus size={18} />{t('New subscription')}</LinkButton>}
    filters={[{ key: 'search' }, { key: 'company_id', label: 'Company ID' }, { key: 'plan_id', label: 'Plan ID' },
      { key: 'status', label: 'Stored status', options: subscriptionStatuses },
      { key: 'billing_cycle', label: 'Billing cycle', options: billingCycles }, { key: 'activation_method', label: 'Activation method', options: providers },
      { key: 'from', label: 'Expires from', type: 'date' }, { key: 'to', label: 'Expires to', type: 'date' }]}
    sorts={[[ 'created_at', 'Created at' ], ['id', 'ID'], ['expires_at', 'Expires at'], ['status', 'Stored status'], ['price', 'Price']]}
    columns={[
      { label: 'Company', wide: true, render: row => <div className="cell-stack"><Link className="row-link" to={'/platform/subscriptions/' + row.id}><bdi>{row.company?.name ?? '#' + row.company_id}</bdi></Link><small><bdi>#{row.id}</bdi></small></div> },
      { label: 'Plan', wide: true, render: row => <bdi>{row.plan_snapshot?.name ?? row.plan?.name}</bdi> },
      { label: 'Billing cycle', render: row => t(row.billing_cycle) },
      { label: 'Price', align: 'end', render: row => <bdi>{currency(row.price, row.currency)}</bdi> },
      { label: 'Stored status', render: row => <Badge value={row.status} /> },
      { label: 'Effective status', render: row => <Badge value={row.effective_status} /> },
      { label: 'Activation method', render: row => row.activation_method ? t(row.activation_method) : '—' },
      { label: 'Starts at', render: row => date(row.starts_at, true) },
      { label: 'Expires at', render: row => date(row.expires_at, true) },
    ]} />
}

export function SubscriptionDetails() {
  const { id } = useParams()
  const location = useLocation()
  const { t, currency, date, number } = useLocale()
  const [dialog, setDialog] = useState(null)
  const [feedback, setFeedback] = useState(location.state?.message ?? '')
  const resource = useResource(subscriptions.get, id)

  function open(item, action) {
    const activate = action === 'activate'
    setDialog({
      title: activate ? 'Activate subscription' : 'Cancel subscription',
      label: activate ? 'Activate subscription' : 'Cancel subscription',
      description: activate ? 'Confirm the manual collection before granting access.' : 'Cancellation ends subscription access and does not refund a payment.',
      payment: activate, danger: !activate, run: () => subscriptions[action](item.id),
      subject: <Details items={[
        ['Company', item.company?.name], ['Plan', item.plan_snapshot?.name ?? item.plan?.name],
        ['Billing cycle', t(item.billing_cycle)], ['Price', <bdi>{currency(item.price, item.currency)}</bdi>],
        ['Stored status', <Badge value={item.status} />], ['Activation method', item.activation_method ? t(item.activation_method) : '—'],
      ]} />,
    })
  }

  return <div className="stack page-stack management-page">
    {!resource.data && <PageHeader title="Subscription information" back="/platform/subscriptions" />}
    <Feedback message={feedback} />
    <ResourceState resource={resource}>{({ data: item, payments_by_currency: paymentTotals }) => {
      const pending = item.status === 'pending' && item.effective_status !== 'cancelled'
      const companyActive = item.company?.status === 'active'
      const canActivate = pending && item.activation_method === 'manual' && companyActive
      const canCancel = pending || (item.status === 'active' && !['cancelled', 'expired'].includes(item.effective_status))
      const canRenew = companyActive && item.effective_status === 'expired' && ['active', 'expired'].includes(item.status)
      const snapshot = item.plan_snapshot
      return <>
        <PageHeader title={t('Subscription #{id}', { id: item.id })} back="/platform/subscriptions" actions={<>
          {canActivate && <Button onClick={() => open(item, 'activate')}>{t('Activate subscription')}</Button>}
          {canRenew && <LinkButton to={'/platform/subscriptions/' + item.id + '/renew'}>{t('Renew subscription')}</LinkButton>}
          {canCancel && <Button variant="danger" onClick={() => open(item, 'cancel')}>{t('Cancel subscription')}</Button>}
        </>} />
        {pending && !item.activation_method && <p className="notice">{t('A legacy activation method requires review before approval of payment.')}</p>}
        <div className="chart-row">
          <Card title="Subscription information"><Details items={[
            ['Company', item.company && <Link className="row-link" to={'/platform/companies/' + item.company_id}>{item.company.name}</Link>],
            ['Plan', snapshot?.name ?? item.plan?.name], ['Billing cycle', t(item.billing_cycle)],
            ['Price', <bdi>{currency(item.price, item.currency)}</bdi>], ['Activation method', item.activation_method ? t(item.activation_method) : '—'],
            ['Stored status', <Badge value={item.status} />], ['Effective status', <Badge value={item.effective_status} />],
            ['Created at', date(item.created_at, true)], ['Starts at', date(item.starts_at, true)], ['Expires at', date(item.expires_at, true)],
            ['Cancelled at', date(item.cancelled_at, true)], ['Activated by', item.activated_by?.name],
          ]} /></Card>
          <Card title="Purchased plan snapshot"><Details items={[
            ['Plan', snapshot?.name], ['Currency', snapshot?.currency],
            ['Monthly price', <bdi>{currency(snapshot?.monthly_price, snapshot?.currency)}</bdi>], ['Annual price', <bdi>{currency(snapshot?.annual_price, snapshot?.currency)}</bdi>],
            ...[['Warehouse limit', 'warehouse_limit'], ['Employee limit', 'employee_limit'], ['Part limit', 'part_limit']].map(([label, key]) => [
              label, snapshot?.[key] === null ? t('Unlimited') : number(snapshot?.[key]),
            ]),
            ['Forecasting', snapshot?.has_forecasting == null ? '—' : t(snapshot.has_forecasting ? 'Yes' : 'No')],
            ['AI chatbot', snapshot?.has_ai_chatbot == null ? '—' : t(snapshot.has_ai_chatbot ? 'Yes' : 'No')],
          ]} /></Card>
        </div>
        <PaymentTotals rows={paymentTotals} />
        <div className="page-actions"><LinkButton to={'/platform/payments?subscription_id=' + item.id} variant="secondary">{t('View payment history')}</LinkButton></div>
      </>
    }}</ResourceState>
    {dialog && <ConfirmAction config={dialog} onClose={() => setDialog(null)} onConflict={resource.refresh}
      onSuccess={() => { resource.refresh(); setFeedback('Subscription status updated.') }} />}
  </div>
}

function Lookup({ label, searchLabel, value, onSelect, loader, fixed, fieldError }) {
  const { t } = useLocale()
  const [query, setQuery] = useState({ search: '', page: 1 })
  const params = new URLSearchParams({ ...fixed, per_page: '15', page: String(query.page) })
  if (query.search) params.set('search', query.search)
  const options = useResource(loader, params.toString())

  function submitSearch(event) {
    event.preventDefault()
    const value = new FormData(event.currentTarget).get('lookup')?.trim() ?? ''
    setQuery({ search: value, page: 1 })
  }

  return <section className="lookup-box">
    <form className="lookup-search" onSubmit={submitSearch}>
      <InputField label={searchLabel} name="lookup" type="search" maxLength={100} />
      <Button variant="secondary" type="submit">{t('Search')}</Button>
    </form>
    <ResourceState resource={options} compact>{result => <>
      <SelectField label={label} value={value ? String(value.id) : ''} error={fieldError} onChange={event =>
        onSelect(result.data.find(row => String(row.id) === event.target.value) ?? null)}>
        <option value="">{t('Choose…')}</option>
        {value && !result.data.some(row => row.id === value.id) && <option value={value.id}>{value.name}</option>}
        {result.data.map(row => <option key={row.id} value={row.id}>{row.name}</option>)}
      </SelectField>
      {result.meta.last_page > 1 && <Pagination page={result.meta.current_page} last={result.meta.last_page} total={result.meta.total}
        onPage={page => setQuery(current => ({ ...current, page }))} />}
    </>}</ResourceState>
  </section>
}

function SubscriptionForm({ source }) {
  const { t, currency } = useLocale()
  const navigate = useNavigate()
  const action = useAction()
  const [company, setCompany] = useState(null)
  const [plan, setPlan] = useState(null)
  const [billing, setBilling] = useState('monthly')
  const fields = action.error?.fields ?? {}

  function submit(event) {
    event.preventDefault()
    if (!plan || (!company && !source)) return
    const input = { plan_id: plan.id, billing_cycle: billing }
    void action.run(() => source ? subscriptions.renew(source.id, input) : subscriptions.create({ ...input, company_id: company.id }),
      item => navigate('/platform/subscriptions/' + item.id, { replace: true, state: { message: 'Pending subscription created.' } }))
  }

  return <div className="stack">
    <Card title="Company and plan"><div className="form-grid card-form">
      {source ? <Details items={[[ 'Company', source.company?.name ?? '#' + source.company_id ], ['Previous subscription', '#' + source.id]]} />
        : <Lookup label="Company" searchLabel="Find an active company" loader={companies.list} fixed={{ status: 'active' }}
          value={company} onSelect={setCompany} fieldError={fields.company_id} />}
      <Lookup label="Plan" searchLabel="Find an active plan" loader={plans.list} fixed={{ is_active: '1' }}
        value={plan} onSelect={next => { setPlan(next); setBilling('monthly') }} fieldError={fields.plan_id} />
    </div></Card>
    <form className="stack" onSubmit={submit}>
      <Card title="Billing"><div className="form-grid card-form">
        <SelectField label="Billing cycle" value={billing} onChange={event => setBilling(event.target.value)} error={fields.billing_cycle}>
          <option value="monthly">{t('monthly')}</option>
          {plan?.annual_price != null && <option value="annual">{t('annual')}</option>}
        </SelectField>
        <Details items={[[ 'Selected plan price', plan && <bdi>{currency(billing === 'annual' ? plan.annual_price : plan.monthly_price, plan.currency)}</bdi> ]]} />
        <p className="span-all muted">{t('The server copies the plan price. Creation leaves the subscription pending.')}</p>
      </div></Card>
      <ActionError error={action.error} />
      <div className="page-actions"><Submit action={action} disabled={!plan || (!company && !source)}>Create pending subscription</Submit>
        <LinkButton to={source ? '/platform/subscriptions/' + source.id : '/platform/subscriptions'} variant="secondary">{t('Cancel')}</LinkButton></div>
    </form>
  </div>
}

export function SubscriptionEditor() {
  const { id } = useParams()
  const { t } = useLocale()
  const resource = useResource(subscriptions.get, id, Boolean(id))
  return <div className="stack page-stack management-page">
    <PageHeader title={id ? 'Renew subscription' : 'New subscription'} back="/platform/subscriptions" />
    {id ? <ResourceState resource={resource}>{({ data }) => data.effective_status === 'expired' && data.company?.status === 'active'
      ? <SubscriptionForm source={data} /> : <p className="notice">{t('Only expired subscriptions for active companies can be renewed.')}</p>}</ResourceState>
      : <SubscriptionForm />}
  </div>
}
