import { useState } from 'react'
import { Building2, CalendarX, ClipboardCheck, CreditCard, ScrollText, Tag, Users, Wallet } from 'lucide-react'
import { Link } from 'react-router'
import { Area, AreaChart, Bar, BarChart, CartesianGrid, Cell, Pie, PieChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { useAuth, useLocale } from '../../context/contexts'
import { useResource } from '../../hooks/useResource'
import { dashboard } from '../../services/platform'
import { monthName } from '../../utils/format'
import { Badge, Card, Empty, PageHeader, ResourceError } from '../../components/ui'
import { DateRangeFilter } from '../../components/DateRangeFilter'
import './dashboard.css'

const statusColors = {
  active: 'var(--chart-2)',
  pending: 'var(--chart-4)',
  rejected: 'var(--chart-5)',
  suspended: 'var(--chart-3)',
  cancelled: 'var(--chart-3)',
  expired: 'var(--muted)',
}

function Stat({ label, value, detail, icon: Icon, tone, to }) {
  const { t, number } = useLocale()
  return <Link className="stat-card" to={to}>
    <div className="dashboard-stat-head">
      <span className="stat-label">{t(label)}</span>
      <span className={'stat-icon stat-' + tone}><Icon size={17} aria-hidden="true" /></span>
    </div>
    <strong><bdi>{number(value)}</bdi></strong>
    <span className="stat-detail">{detail}</span>
  </Link>
}

function ChartCard({ title, children, empty, period = false }) {
  return <Card title={title} className="chart-card">
    {empty ? <Empty title={period ? 'No data for the selected period' : 'No data for this chart'} icon={CalendarX} /> : children}
  </Card>
}

function StatusChart({ title, statuses }) {
  const { t, number } = useLocale()
  const rows = Object.entries(statuses).map(([name, value]) => ({ name: t(name), value, color: statusColors[name] ?? 'var(--chart-1)' }))
  const total = rows.reduce((sum, row) => sum + row.value, 0)

  return <ChartCard title={title} empty={!total}><div className="donut-wrap">
    <div className="donut" aria-hidden="true">
      <ResponsiveContainer width="100%" height="100%">
        <PieChart accessibilityLayer={false}><Pie data={rows} dataKey="value" nameKey="name" innerRadius="65%" outerRadius="85%" stroke="none" paddingAngle={3} isAnimationActive={false}>
          {rows.map(row => <Cell key={row.name} fill={row.color} />)}
        </Pie><Tooltip contentStyle={{ background: 'var(--surface)', borderColor: 'var(--border)', color: 'var(--heading)' }} /></PieChart>
      </ResponsiveContainer>
      <div className="dashboard-donut-total"><strong>{number(total)}</strong><span>{t('Total')}</span></div>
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
    margin: { top: 12, right: 16, bottom: 4, left: 2 },
  }
  const axisNodes = <>
    <CartesianGrid vertical={false} stroke="var(--border)" strokeDasharray="3 4" />
    <XAxis {...axes} dataKey={kind === 'plans' ? 'name' : 'month'} tickFormatter={labelFor} minTickGap={16} />
    <YAxis {...axes} allowDecimals={Boolean(paymentCurrency)} tickFormatter={number} width={46} />
    <Tooltip contentStyle={tooltipStyle} labelFormatter={labelFor}
      formatter={(value, name, item) => [paymentCurrency ? currency(item.payload.net, paymentCurrency) : number(value), label]} />
  </>
  const hasData = chartProps.data.some(row => Number(row[measurement]) !== 0)
  return <ChartCard title={title} empty={!hasData} period={kind !== 'plans'}>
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
  return <Card title={title} actions={<Link to={'/platform/' + page} className="inline-link">{t('View all')}</Link>}>
    {rows.length ? <ul className="recent-list">{rows.map(row => {
      const item = describe(row)
      return <li key={row.id}><Link to={'/platform/' + page.split('?')[0] + '/' + row.id}>
        <div><strong><bdi>{item.label}</bdi></strong><small>{item.note}</small></div>
        {item.value ?? <Badge value={row.status} />}
      </Link></li>
    })}</ul> : <Empty />}
  </Card>
}

function SummaryFigure({ label, value, icon: Icon }) {
  return <div className="dashboard-summary-card">
    <span>{label}</span><Icon size={17} aria-hidden="true" />
    <strong><bdi>{value}</bdi></strong>
  </div>
}

function rangeValues(query) {
  const params = new URLSearchParams(query ?? '')
  return ['from', 'to'].map(key => params.get(key) ?? '')
}

function DashboardSkeleton() {
  const { t } = useLocale()
  return <div className="stack dashboard-placeholder" role="status" aria-label={t('Loading')}>
    <div className="stat-grid" aria-hidden="true">{[1, 2, 3, 4].map(index => <div key={index} className="stat-card" />)}</div>
    <div className="chart-row featured-charts" aria-hidden="true"><div className="card" /><div className="card" /></div>
  </div>
}

function PlatformDashboard() {
  const { t, date, currency, number } = useLocale()
  const [query, setQuery] = useState('')
  const resource = useResource(dashboard.get, query, true, 0, true)
  const applied = resource.dataArgument ?? ''
  const validation = resource.error?.status === 422 ? resource.error : null
  const data = resource.data

  function updateRange([from, to]) {
    const params = new URLSearchParams()
    if (from) params.set('from', from)
    if (to) params.set('to', to)
    const next = params.toString()
    if (next === query && resource.error) resource.refresh()
    else setQuery(next)
  }

  function refreshApplied() {
    if (query === applied) resource.refresh()
    else setQuery(applied)
  }

  return <div className="stack page-stack platform-dashboard">
    <div className="dashboard-toolbar">
      <PageHeader title="Dashboard overview" description="Monitor companies, subscriptions, and platform activity." />
      <DateRangeFilter range={rangeValues(applied)} maxMonths={24} loading={resource.loading} onApply={updateRange}
        onReset={() => updateRange(['', ''])} onRefresh={refreshApplied} rejection={validation} rejectedRange={rangeValues(query)} />
    </div>
    {resource.error && !validation && <ResourceError error={resource.error} onRetry={resource.refresh} />}
    {resource.loading && !data && <DashboardSkeleton />}
    {data && <>
      <span role="status" className={resource.loading ? 'dashboard-refreshing' : 'sr-only'}>
        {resource.loading ? t('Updating dashboard. Showing the last loaded range.') : ''}
      </span>
      <div className="stat-grid">
        <Stat label="Total companies" value={data.companies.total} detail={t('{count} active', { count: number(data.companies.active) })} icon={Building2} tone="blue" to="/platform/companies" />
        <Stat label="Pending approvals" value={data.companies.pending} detail={t('{count} suspended', { count: number(data.companies.suspended) })} icon={ClipboardCheck} tone="amber" to="/platform/companies?status=pending" />
        <Stat label="Company users" value={data.users.total} detail={t('{count} active', { count: number(data.users.active) })} icon={Users} tone="violet" to="/platform/users" />
        <Stat label="Active subscriptions" value={data.subscriptions.active} detail={t('{count} expiring in 30 days', { count: number(data.subscriptions.expiring_within_30_days) })} icon={ScrollText} tone="green" to="/platform/subscriptions?status=active" />
      </div>
      <div className="section-heading"><h2>{t('Platform analytics')}</h2>
        <span>{t('Displayed range')} · {date(data.range.from)} – {date(data.range.to)}</span>
      </div>
      <div className="chart-row featured-charts">
        <ChartSeries title="Company registrations" data={data.charts.company_registrations} kind="registrations" />
        <StatusChart title="Company status" statuses={data.charts.company_status} />
      </div>
      <section className="dashboard-summary" aria-label={t('Platform summary')}>
        <SummaryFigure label={t('Active plans')} value={number(data.plans.active)} icon={Tag} />
        <SummaryFigure label={t('Collected payments')} value={number(data.payments.successful)} icon={CreditCard} />
        {data.payments.by_currency.map(item => <SummaryFigure key={item.currency}
          label={<>{t('Net collected')} · <bdi>{item.currency}</bdi></>} value={currency(item.net, item.currency)} icon={Wallet} />)}
      </section>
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
    </>}
  </div>
}

export default function Dashboard() {
  const { user, phase, isPlatform } = useAuth()
  // Keep the retained response inside one authorized account's component lifetime.
  return phase === 'ready' && isPlatform
    ? <PlatformDashboard key={JSON.stringify([user.id, user.company_id, user.role])} />
    : null
}
