import { Link, useParams } from 'react-router'
import { useLocale } from '../../context/contexts'
import { useResource } from '../../hooks/useResource'
import { payments } from '../../services/platform'
import { currencies, paymentStatuses, providers } from '../../utils/values'
import { Badge, Card, Details, PageHeader, ResourceState } from '../../components/ui'
import { ListPage } from '../../components/ListPage'

export function PaymentsList() {
  const { t, date, currency } = useLocale()
  return <ListPage title="Payments" toolbarFilter="status" dateMode="historical" description="Review payment records and refunds by currency."
    loader={payments.list}
    filters={[{ key: 'company_id', label: 'Company ID' }, { key: 'subscription_id', label: 'Subscription ID' },
      { key: 'provider', label: 'Provider', options: providers }, { key: 'status', label: 'Status', options: paymentStatuses },
      { key: 'currency', label: 'Currency', options: currencies },
      { key: 'from', label: 'Created from', type: 'date' }, { key: 'to', label: 'Created to', type: 'date' }]}
    sorts={[[ 'created_at', 'Created at' ], ['id', 'ID'], ['paid_at', 'Paid at'], ['amount', 'Amount'], ['status', 'Status']]}
    columns={[
      { label: 'Payment ID', render: row => <Link className="row-link" to={'/platform/payments/' + row.id}>#{row.id}</Link> },
      { label: 'Company', wide: true, render: row => <bdi>{row.company?.name ?? '#' + row.company_id}</bdi> },
      { label: 'Subscription', render: row => <Link className="inline-link" to={'/platform/subscriptions/' + row.subscription_id}>#{row.subscription_id}</Link> },
      { label: 'Amount', align: 'end', render: row => <bdi>{currency(row.amount, row.currency)}</bdi> },
      { label: 'Refunded amount', align: 'end', render: row => <bdi>{currency(row.refunded_amount, row.currency)}</bdi> },
      { label: 'Provider', render: row => t(row.provider) },
      { label: 'Status', render: row => <Badge value={row.status} /> },
      { label: 'Paid at', render: row => date(row.paid_at, true) },
      { label: 'Created at', render: row => date(row.created_at, true) },
    ]} />
}

export function PaymentDetails() {
  const { id } = useParams()
  const { t, date, currency } = useLocale()
  const resource = useResource(payments.get, id)
  return <div className="stack page-stack management-page">
    {!resource.data && <PageHeader title="Payment details" back="/platform/payments" />}
    <ResourceState resource={resource}>{({ data: row }) => <>
      <PageHeader title={t('Payment #{id}', { id: row.id })} back="/platform/payments" actions={<Badge value={row.status} />} />
      <Card title="Payment details"><Details items={[
        ['Company', <Link className="row-link" to={'/platform/companies/' + row.company_id}>{row.company?.name ?? '#' + row.company_id}</Link>],
        ['Subscription', <Link className="row-link" to={'/platform/subscriptions/' + row.subscription_id}>#{row.subscription_id}</Link>],
        ['Amount', <bdi>{currency(row.amount, row.currency)}</bdi>], ['Refunded amount', <bdi>{currency(row.refunded_amount, row.currency)}</bdi>],
        ['Currency', row.currency], ['Provider', t(row.provider)], ['Status', <Badge value={row.status} />],
        ['Paid at', date(row.paid_at, true)], ['Created at', date(row.created_at, true)], ['Recorded by', row.recorded_by?.name],
      ]} /></Card>
    </>}</ResourceState>
  </div>
}
