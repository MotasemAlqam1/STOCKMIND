import { Link } from 'react-router'
import { Building2, Package, RefreshCw, UserCheck, UserMinus } from 'lucide-react'
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { useLocale } from '../../context/contexts'
import { useResource } from '../../hooks/useResource'
import { dashboard } from '../../services/company'
import { Badge, Button, Card, DataTable, Empty, LinkButton, PageHeader, ResourceError } from '../../components/ui'
import { UsageCards } from './Usage'
import '../platform/dashboard.css'
import './dashboard.css'

function EmployeeDistribution({ employees }) {
  const { t, number } = useLocale()
  const roles = Object.entries(employees.by_role).map(([role, counts]) => ({
    id: role, label: t(role), ...counts,
  }))

  return <Card title="Employee distribution" className="chart-card">
    {employees.active + employees.inactive > 0
      ? <div aria-hidden="true" data-testid="company-role-chart">
        <div className="chart-plot"><ResponsiveContainer width="100%" height="100%" minWidth={0} minHeight={0}>
          <BarChart data={roles} layout="vertical" margin={{ right: 16, bottom: 2 }}>
            <CartesianGrid stroke="var(--border)" horizontal={false} strokeDasharray="3 3" />
            <XAxis type="number" allowDecimals={false} tickFormatter={number} tick={{ fill: 'var(--body)', fontSize: 11 }} />
            <YAxis type="category" dataKey="label" width={118} tick={{ fill: 'var(--body)', fontSize: 11 }} />
            <Tooltip cursor={{ fill: 'var(--primary-soft)' }} formatter={value => number(value)}
              contentStyle={{ background: 'var(--surface)', border: '1px solid var(--border)', borderRadius: 8 }}
              labelStyle={{ color: 'var(--heading)' }} />
            <Bar dataKey="active" name={t('Active')} fill="var(--chart-1)" radius={4} maxBarSize={14} isAnimationActive={false} />
            <Bar dataKey="inactive" name={t('Inactive')} fill="var(--chart-3)" radius={4} maxBarSize={14} isAnimationActive={false} />
          </BarChart>
        </ResponsiveContainer></div>
        <ul className="employee-chart-key">
          <li><span />{t('Active')}</li>
          <li><span />{t('Inactive')}</li>
        </ul>
      </div>
      : <Empty title="No employees yet" />}
    <DataTable rows={roles} columns={[
      { label: 'Role', render: row => row.label },
      { label: 'Active', align: 'end', render: row => <bdi>{number(row.active)}</bdi> },
      { label: 'Inactive', align: 'end', render: row => <bdi>{number(row.inactive)}</bdi> },
    ]} />
  </Card>
}

function DashboardActivity({ subscription, notifications }) {
  const { t, date } = useLocale()
  return <div className="stack dashboard-activity">
    <Card title="Current subscription" actions={<Link to="/company/subscription" className="inline-link">{t('View subscription')}</Link>}>
      {subscription ? <div className="company-card-body subscription-overview">
        <strong><bdi>{subscription.plan_snapshot?.name ?? t('Purchased plan')}</bdi></strong>
        <Badge value={subscription.effective_status} />
        <span className="muted">{t('Expires at')} <bdi>{date(subscription.expires_at)}</bdi></span>
      </div> : <Empty title="No current subscription" />}
    </Card>
    <Card title="Recent notifications" actions={<Link to="/company/notifications" className="inline-link">{t('company.notifications.view')}</Link>}>
      {notifications.length ? <ul className="preview-list">{notifications.map(item => <li key={item.id}>
        <strong dir="auto">{item.title}</strong><p dir="auto">{item.message}</p><small><bdi>{date(item.created_at, true)}</bdi></small>
      </li>)}</ul> : <Empty title="No notifications" />}
    </Card>
  </div>
}

export default function CompanyDashboard() {
  const { t } = useLocale()
  const resource = useResource(dashboard.get, '', true, 0, true)
  const { data, error, loading } = resource

  return <div className="stack page-stack company-dashboard">
    <PageHeader title="Dashboard" description="Review company activity and purchased capacity."
      actions={<>
        <Button variant="secondary" disabled={loading || Boolean(error)} onClick={resource.refresh}>
          <RefreshCw size={16} aria-hidden="true" />{t('Refresh')}
        </Button>
        <LinkButton to="/company/employees/new">{t('Add employee')}</LinkButton>
      </>} />
    {error && <ResourceError error={error} onRetry={resource.refresh} />}
    {loading && !data && <div className="stack dashboard-placeholder" role="status" aria-label={t('Loading')}>
      <div className="stat-grid" aria-hidden="true">{[1, 2, 3, 4].map(index => <div key={index} className="stat-card" />)}</div>
      <div className="chart-row featured-charts" aria-hidden="true"><div className="card" /><div className="card" /></div>
    </div>}
    {data && <CompanyOverview data={data} updating={loading} />}
  </div>
}

function CompanyOverview({ data, updating }) {
  const { t, number } = useLocale()
  const counts = [
    ['Active employees', data.employees.active, UserCheck, 'green'],
    ['Inactive employees', data.employees.inactive, UserMinus, 'amber'],
    ['Active warehouses', data.warehouse_count, Building2, 'violet', '/company/warehouses'],
    ['Active parts', data.part_count, Package, 'blue', '/company/parts'],
  ]
  return <>
    <span role="status" className={updating ? 'dashboard-refreshing' : 'sr-only'}>
      {updating ? t('Updating dashboard') : ''}
    </span>
    <div className="stat-grid">
      {counts.map(([label, value, Icon, tone, to]) => <Card key={label} className="stat-card">
        <div className="dashboard-stat-head">
          <span className="stat-label">{to ? <Link to={to} className="inline-link">{t(label)}</Link> : t(label)}</span>
          <span className={'stat-icon stat-' + tone}><Icon size={17} aria-hidden="true" /></span>
        </div>
        <strong><bdi>{number(value)}</bdi></strong>
      </Card>)}
    </div>
    <div className="chart-row featured-charts company-dashboard-charts">
      <EmployeeDistribution employees={data.employees} />
      <DashboardActivity subscription={data.current_subscription} notifications={data.recent_notifications} />
    </div>
    <section className="stack" aria-labelledby="company-plan-usage">
      <h2 id="company-plan-usage" className="company-section-title">{t('Plan usage')}</h2>
      <UsageCards usage={data.usage} />
    </section>
  </>
}
