import { useState } from 'react'
import { Activity, Building2, CalendarDays, RefreshCw, ScrollText, Users } from 'lucide-react'
import { Link } from 'react-router'
import { Area, AreaChart, Bar, BarChart, CartesianGrid, Cell, Pie, PieChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { useLocale } from '../../context/contexts'
import { useResource } from '../../hooks/useResource'
import { dashboard } from '../../services/platform'
import { monthName } from '../../utils/format'
import { Badge, Button, Card, Empty, InputField, PageHeader, ResourceState } from '../../components/ui'

const chartColors = ['var(--chart-1)', 'var(--chart-2)', 'var(--chart-3)', 'var(--chart-4)', 'var(--chart-5)']

function Stat({ label, value, detail, icon: Icon, tone, to }) {
  const { t, number } = useLocale()
  return <Link className="stat-card" to={to}>
    <span className={'stat-icon stat-' + tone}><Icon size={21} aria-hidden="true" /></span>
    <span className="stat-label">{t(label)}</span>
    <strong>{number(value)}</strong>
    <span className="stat-detail">{detail}</span>
  </Link>
}

function ChartCard({ title, children, empty }) {
  return <Card title={title} className="chart-card">
    {empty ? <Empty title="No data for this chart" /> : children}
  </Card>
}

function StatusChart({ title, statuses }) {
  const { t, number } = useLocale()
  const rows = Object.entries(statuses).map(([name, value], index) => ({ name: t(name), value, color: chartColors[index % chartColors.length] }))
  const total = rows.reduce((sum, row) => sum + row.value, 0)

  return <ChartCard title={title} empty={!total}><div className="donut-wrap">
    <div className="donut" aria-hidden="true">
      <ResponsiveContainer width="100%" height="100%">
        <PieChart accessibilityLayer={false}><Pie data={rows} dataKey="value" nameKey="name" innerRadius="65%" outerRadius="85%" stroke="none" paddingAngle={3} isAnimationActive={false}>
          {rows.map(row => <Cell key={row.name} fill={row.color} />)}
        </Pie><Tooltip contentStyle={{ background: 'var(--surface)', borderColor: 'var(--border)', color: 'var(--heading)' }} /></PieChart>
      </ResponsiveContainer>
      <strong>{number(total)}</strong>
    </div>
    <ul className="chart-legend">{rows.map(row => <li key={row.name}><span style={{ background: row.color }} /><span>{row.name}</span><strong>{number(row.value)}</strong></li>)}</ul>
  </div></ChartCard>
}

const tooltipStyle = { background: 'var(--surface)', borderColor: 'var(--border)', borderRadius: 8, color: 'var(--heading)' }
const axes = { stroke: 'var(--muted)', tickLine: false, axisLine: false, fontSize: 11 }

function ChartSeries({ title, data, kind, paymentCurrency }) {
  const { t, language, currency, number } = useLocale()
  const measurement = paymentCurrency ? 'displayNet' : 'count'
  const label = paymentCurrency ? t('Net collected') : t('Count')
  const labelFor = value => kind === 'plans' ? value : monthName(value, language)
  const chartProps = {
    accessibilityLayer: false,
    data: paymentCurrency ? data.map(row => ({ ...row, displayNet: Number(row.net) })) : data,
    margin: { top: 14, right: 14, bottom: 0, left: 2 },
  }
  const axisNodes = <>
    <CartesianGrid vertical={false} stroke="var(--border)" strokeDasharray="4 4" />
    <XAxis {...axes} dataKey={kind === 'plans' ? 'name' : 'month'} tickFormatter={labelFor} minTickGap={16} />
    <YAxis {...axes} allowDecimals={Boolean(paymentCurrency)} width={46} />
    <Tooltip contentStyle={tooltipStyle} labelFormatter={labelFor}
      formatter={(value, name, item) => [paymentCurrency ? currency(item.payload.net, paymentCurrency) : value, label]} />
  </>
  const hasData = chartProps.data.some(row => Number(row[measurement]) !== 0)
  return <ChartCard title={title} empty={!hasData}>
    <div className="chart-plot" role="img" aria-label={t(title)}>
      <ResponsiveContainer width="100%" height="100%">
        {kind === 'registrations'
          ? <AreaChart {...chartProps}>{axisNodes}<Area type="monotone" dataKey={measurement} stroke="var(--chart-1)" fill="var(--primary-soft)" strokeWidth={2.5} isAnimationActive={false} /></AreaChart>
          : <BarChart {...chartProps}>{axisNodes}<Bar dataKey={measurement} fill={kind === 'plans' ? 'var(--chart-3)' : 'var(--chart-1)'} radius={[5, 5, 0, 0]} maxBarSize={42} isAnimationActive={false} /></BarChart>}
      </ResponsiveContainer>
    </div>
    <div className="sr-only">
      <table>
        <caption>{t(title)}</caption>
        <thead><tr><th scope="col">{t(kind === 'plans' ? 'Plan' : 'Month')}</th><th scope="col">{label}</th></tr></thead>
        <tbody>{data.map(row => <tr key={kind === 'plans' ? row.plan_id : row.month}>
          <th scope="row">{labelFor(kind === 'plans' ? row.name : row.month)}</th>
          <td>{paymentCurrency ? currency(row.net, paymentCurrency) : number(row.count)}</td>
        </tr>)}</tbody>
      </table>
    </div>
  </ChartCard>
}

function Recent({ title, rows, page, describe }) {
  const { t } = useLocale()
  return <Card title={title} actions={<Link to={'/platform/' + page.split('?')[0] + (page.includes('?') ? '?' + page.split('?')[1] : '')} className="inline-link">{t('View all')}</Link>}>
    {rows.length ? <ul className="recent-list">{rows.map(row => {
      const item = describe(row)
      return <li key={row.id}><Link to={'/platform/' + page.split('?')[0] + '/' + row.id}>
        <div><strong>{item.label}</strong><small>{item.note}</small></div>
        {item.value ?? <Badge value={row.status} />}
      </Link></li>
    })}</ul> : <Empty />}
  </Card>
}

export default function Dashboard() {
  const { t, date, currency, number } = useLocale()
  const [query, setQuery] = useState('')
  const resource = useResource(dashboard.get, query)
  const applied = new URLSearchParams(query)

  function updateRange(event) {
    event.preventDefault()
    const params = new URLSearchParams()
    for (const [key, value] of new FormData(event.currentTarget)) if (value) params.set(key, value)
    setQuery(params.toString())
  }

  return <div className="stack page-stack">
    <PageHeader title="Dashboard overview" description="Monitor companies, subscriptions, and platform activity."
      actions={<Button variant="secondary" onClick={resource.refresh}><RefreshCw size={16} />{t('Refresh')}</Button>} />
    <form key={query} className="range-form" onSubmit={updateRange}>
      <span className="range-icon"><CalendarDays size={19} /></span>
      <InputField label="From" name="from" type="date" defaultValue={applied.get('from') ?? ''} />
      <InputField label="To" name="to" type="date" defaultValue={applied.get('to') ?? ''} error={resource.error?.fields.to} />
      <Button variant="secondary" type="submit">{t('Apply range')}</Button>
      {query && <Button variant="ghost" onClick={() => setQuery('')}>{t('Reset range')}</Button>}
    </form>
    <ResourceState resource={resource}>{data => <>
      <div className="stat-grid">
        <Stat label="Total companies" value={data.companies.total} detail={t('{count} active', { count: number(data.companies.active) })} icon={Building2} tone="blue" to="/platform/companies" />
        <Stat label="Pending approvals" value={data.companies.pending} detail={t('{count} suspended', { count: number(data.companies.suspended) })} icon={Activity} tone="amber" to="/platform/companies?status=pending" />
        <Stat label="Company users" value={data.users.total} detail={t('{count} active', { count: number(data.users.active) })} icon={Users} tone="violet" to="/platform/users" />
        <Stat label="Active subscriptions" value={data.subscriptions.active} detail={t('{count} expiring in 30 days', { count: number(data.subscriptions.expiring_within_30_days) })} icon={ScrollText} tone="green" to="/platform/subscriptions?status=active" />
      </div>
      <section className="metrics-band" aria-label={t('Collected payments')}>
        <div><span>{t('Active plans')}</span><strong>{number(data.plans.active)}</strong></div>
        <div><span>{t('Collected payments')}</span><strong>{number(data.payments.successful)}</strong></div>
        {data.payments.by_currency.map(item => <div key={item.currency}><span>{t('Net collected')} · {item.currency}</span><strong><bdi>{currency(item.net, item.currency)}</bdi></strong></div>)}
      </section>
      <div className="section-heading"><h2>{t('Platform analytics')}</h2><span>{date(data.range.from)} – {date(data.range.to)}</span></div>
      <div className="chart-row featured-charts">
        <ChartSeries title="Company registrations" data={data.charts.company_registrations} kind="registrations" />
        <StatusChart title="Company status" statuses={data.charts.company_status} />
      </div>
      <div className="chart-row">
        <StatusChart title="Subscription status" statuses={data.charts.subscription_status} />
        <ChartSeries title="Subscriptions by plan" data={data.charts.subscriptions_by_plan} kind="plans" />
      </div>
      <div className="chart-row">
        {[...new Set(data.charts.monthly_collections.map(row => row.currency))].map(code =>
          <ChartSeries key={code} title={t('Monthly collections') + ' · ' + code} paymentCurrency={code}
            data={data.charts.monthly_collections.filter(row => row.currency === code)} />)}
      </div>
      <div className="section-heading"><h2>{t('Recent activity')}</h2></div>
      <div className="chart-row">
        <Recent title="Recent companies" page="companies" rows={data.recent.companies}
          describe={row => ({ label: row.name, note: date(row.created_at) })} />
        <Recent title="Pending approvals" page="companies?status=pending" rows={data.recent.pending_companies}
          describe={row => ({ label: row.name, note: date(row.created_at) })} />
        <Recent title="Recent payments" page="payments" rows={data.recent.payments}
          describe={row => ({ label: row.company?.name ?? '#' + row.id, note: date(row.paid_at), value: <bdi>{currency(row.amount, row.currency)}</bdi> })} />
        <Recent title="Upcoming expirations" page="subscriptions" rows={data.recent.upcoming_expirations}
          describe={row => ({ label: row.company?.name ?? '#' + row.id, note: date(row.expires_at) })} />
      </div>
    </>}</ResourceState>
  </div>
}
