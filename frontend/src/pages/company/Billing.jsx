import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { useLocale } from '../../context/contexts'
import { useResource } from '../../hooks/useResource'
import { payments, subscriptions } from '../../services/company'
import { billingCycles, paymentStatuses, providers, subscriptionStatuses } from '../../utils/values'
import { ListPage } from '../../components/ListPage'
import { Badge, Card, Details, Empty, LinkButton, PageHeader, ResourceState } from '../../components/ui'
import { UsageCards } from './Usage'
import { SubscriptionCheckout } from './SubscriptionCheckout'

function SubscriptionRecord({ record }) {
  const { t, date, currency, number } = useLocale()
  const snapshot = record.plan_snapshot ?? {}
  const limit = key => !Object.hasOwn(snapshot, key) ? t('Unknown') : snapshot[key] === null ? t('Unlimited') : number(snapshot[key])
  const feature = key => !Object.hasOwn(snapshot, key) ? t('Unknown') : t(snapshot[key] ? 'Included in purchased plan' : 'Unavailable on purchased plan')
  return <div className="stack">
    <Card title={snapshot.name ?? 'Purchased plan'}>
      <Details items={[
        ['Subscription ID', '#' + record.id], ['Effective status', <Badge value={record.effective_status} />],
        ['Stored status', <Badge value={record.status} />], ['Billing cycle', t(record.billing_cycle)],
        ['Price', <bdi>{currency(record.price, record.currency)}</bdi>], ['Currency', record.currency],
        ['Starts at', date(record.starts_at, true)], ['Expires at', date(record.expires_at, true)],
        ['Created at', date(record.created_at, true)], ['Cancelled at', date(record.cancelled_at, true)],
        ['Activation method', record.activation_method && t(record.activation_method)],
      ]} />
    </Card>
    <Card title="Purchased plan">
      <Details items={[
        ['Monthly price', <bdi>{currency(snapshot.monthly_price, snapshot.currency)}</bdi>],
        ['Annual price', <bdi>{currency(snapshot.annual_price, snapshot.currency)}</bdi>],
        ['Employee limit', limit('employee_limit')], ['Warehouse limit', limit('warehouse_limit')], ['Part limit', limit('part_limit')],
        ['Forecasting', feature('has_forecasting')], ['AI assistant', feature('has_ai_chatbot')],
      ]} />
    </Card>
  </div>
}

export function CurrentSubscription() {
  const { t } = useLocale()
  const current = useResource(subscriptions.current)
  const usage = useResource(subscriptions.usage)
  return <div className="stack page-stack">
    <PageHeader title="Subscription" description="Review your purchased plan and available capacity."
      actions={<LinkButton to="/company/subscriptions" variant="secondary">{t('Subscription history')}</LinkButton>} />
    <ResourceState resource={current}>{({ subscription }) => subscription
      ? <SubscriptionRecord record={subscription} />
      : <Card><Empty title="No current subscription" detail="Check account status for more information." />
        <div className="company-card-body"><LinkButton to="/account-status" variant="secondary">{t('Account status')}</LinkButton></div></Card>}</ResourceState>
    <section className="stack" aria-label={t('Plan usage')}>
      <h2 className="company-section-title">{t('Plan usage')}</h2>
      <ResourceState resource={usage}>{data => <UsageCards usage={data} />}</ResourceState>
    </section>
  </div>
}

export function SubscriptionHistory() {
  const { t, date, currency } = useLocale()
  return <ListPage title="Subscription history" toolbarFilter="status" dateMode="calendar" loader={subscriptions.list}
    actions={<LinkButton to="/company/subscription" variant="secondary">{t('Current subscription')}</LinkButton>}
    filters={[
      { key: 'status', label: 'Stored status', options: subscriptionStatuses }, { key: 'billing_cycle', label: 'Billing cycle', options: billingCycles },
      { key: 'from', label: 'Expires from', type: 'date' }, { key: 'to', label: 'Expires to', type: 'date' },
    ]}
    sorts={[[ 'created_at', 'Created at' ], ['id', 'ID'], ['expires_at', 'Expires at'], ['status', 'Stored status']]}
    columns={[
      { label: 'Subscription', render: row => <Link className="row-link" to={'/company/subscriptions/' + row.id}>{row.plan_snapshot?.name ?? '#' + row.id}</Link> },
      { label: 'Effective status', render: row => <Badge value={row.effective_status} /> },
      { label: 'Billing cycle', render: row => t(row.billing_cycle) },
      { label: 'Price', align: 'end', render: row => <bdi>{currency(row.price, row.currency)}</bdi> },
      { label: 'Starts at', render: row => date(row.starts_at) },
      { label: 'Expires at', render: row => date(row.expires_at) },
    ]} />
}

export function SubscriptionDetail() {
  const { id } = useParams()
  return <SubscriptionDetails key={id} id={id} />
}

function SubscriptionDetails({ id }) {
  const resource = useResource(subscriptions.get, id)
  return <div className="stack page-stack">
    <PageHeader title="Subscription details" back="/company/subscriptions" />
    <ResourceState resource={resource}>{record => <SubscriptionRecord record={record} />}</ResourceState>
    <SubscriptionPayment initial={resource.data} refreshSubscription={resource.refresh} />
  </div>
}

function SubscriptionPayment({ initial, refreshSubscription }) {
  // The checkout status can refresh the subscription. Keep its component mounted during that read.
  const [record, setRecord] = useState(initial)
  if (initial && initial !== record) setRecord(initial)
  return record && <SubscriptionCheckout record={record} refreshSubscription={refreshSubscription} />
}

export function CompanyPayments() {
  const { t, date, currency } = useLocale()
  return <ListPage title="Payments" toolbarFilter="status" dateMode="historical" description="Review payment records and refunds by currency." loader={payments.list}
    filters={[
      { key: 'subscription_id', label: 'Subscription ID' }, { key: 'provider', label: 'Provider', options: providers },
      { key: 'status', label: 'Status', options: paymentStatuses }, { key: 'currency', label: 'Currency', type: 'text', maxLength: 3, transform: value => value.toUpperCase() },
      { key: 'from', label: 'Created from', type: 'date' }, { key: 'to', label: 'Created to', type: 'date' },
    ]}
    sorts={[[ 'created_at', 'Created at' ], ['id', 'ID'], ['paid_at', 'Paid at'], ['status', 'Status']]}
    columns={[
      { label: 'Payment ID', render: row => <Link className="row-link" to={'/company/payments/' + row.id}>#{row.id}</Link> },
      { label: 'Subscription', render: row => <Link className="inline-link" to={'/company/subscriptions/' + row.subscription_id}>#{row.subscription_id}</Link> },
      { label: 'Amount', align: 'end', render: row => <bdi>{currency(row.amount, row.currency)}</bdi> },
      { label: 'Refunded amount', render: row => <bdi>{currency(row.refunded_amount, row.currency)}</bdi> },
      { label: 'Provider', render: row => t(row.provider) },
      { label: 'Status', render: row => <Badge value={row.status} /> },
      { label: 'Paid at', render: row => date(row.paid_at, true) },
    ]} />
}

export function CompanyPaymentDetail() {
  const { id } = useParams()
  const { t, date, currency } = useLocale()
  const resource = useResource(payments.get, id)
  return <div className="stack page-stack">
    <PageHeader title={t('Payment #{id}', { id })} back="/company/payments" />
    <ResourceState resource={resource}>{row => <Card title="Payment details">
      <Details items={[
        ['Status', <Badge value={row.status} />],
        ['Subscription', <Link className="inline-link" to={'/company/subscriptions/' + row.subscription_id}>#{row.subscription_id}</Link>],
        ['Amount', <bdi>{currency(row.amount, row.currency)}</bdi>], ['Refunded amount', <bdi>{currency(row.refunded_amount, row.currency)}</bdi>],
        ['Currency', row.currency], ['Provider', t(row.provider)], ['Paid at', date(row.paid_at, true)], ['Created at', date(row.created_at, true)],
      ]} />
    </Card>}</ResourceState>
  </div>
}
