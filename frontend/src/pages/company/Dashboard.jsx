import { Link } from 'react-router'
import { Building2, Package, UserCheck, UserMinus } from 'lucide-react'
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { useLocale } from '../../context/contexts'
import { useResource } from '../../hooks/useResource'
import { dashboard } from '../../services/company'
import { Badge, Card, DataTable, Empty, LinkButton, PageHeader, ResourceState } from '../../components/ui'
import { UsageCards } from './Usage'

export default function CompanyDashboard() {
  const { t, number, date } = useLocale()
  const resource = useResource(dashboard.get)

  return <div className="stack page-stack">
    <PageHeader title="Dashboard" description="Review company activity and purchased capacity."
      actions={<LinkButton to="/company/employees/new">{t('Add employee')}</LinkButton>} />
    <ResourceState resource={resource}>{data => {
      const counts = [
        ['Active employees', data.employees.active, UserCheck, 'green'],
        ['Inactive employees', data.employees.inactive, UserMinus, 'amber'],
        ['Active warehouses', data.warehouse_count, Building2, 'violet', '/company/warehouses'],
        ['Active parts', data.part_count, Package, '', '/company/parts'],
      ]
      const roles = Object.entries(data.employees.by_role).map(([role, count]) => ({
        id: role, label: t(role), ...count,
      }))
      return <>
        <div className="stat-grid">
          {counts.map(([label, value, Icon, tone, to]) => <Card key={label} className="stat-card">
            <span className={'stat-icon stat-' + tone}><Icon size={20} aria-hidden="true" /></span>
            <span className="stat-label">{to ? <Link to={to} className="inline-link">{t(label)}</Link> : t(label)}</span><strong>{number(value)}</strong>
          </Card>)}
        </div>
        <div className="chart-row">
          <Card title="Employee distribution" className="chart-card">
            {data.employees.active + data.employees.inactive > 0
              ? <div className="chart-plot" aria-hidden="true" data-testid="company-role-chart">
                <ResponsiveContainer width="100%" height="100%" minWidth={0} minHeight={0}>
                  <BarChart data={roles} layout="vertical" margin={{ left: 6, right: 14, bottom: 2 }}>
                    <CartesianGrid stroke="var(--border)" horizontal={false} />
                    <XAxis type="number" allowDecimals={false} tick={{ fill: 'var(--body)' }} />
                    <YAxis type="category" dataKey="label" width={115} tick={{ fill: 'var(--body)', fontSize: 10 }} />
                    <Tooltip cursor={{ fill: 'var(--primary-soft)' }} />
                    <Bar dataKey="active" name={t('Active')} fill="var(--primary)" radius={4} isAnimationActive={false} />
                    <Bar dataKey="inactive" name={t('Inactive')} fill="var(--violet)" radius={4} isAnimationActive={false} />
                  </BarChart>
                </ResponsiveContainer>
              </div>
              : <Empty title="No employees yet" />}
            <DataTable rows={roles} columns={[
              { label: 'Role', render: row => row.label }, { label: 'Active', render: row => number(row.active) },
              { label: 'Inactive', render: row => number(row.inactive) },
            ]} />
          </Card>
          <Card title="Current subscription" actions={<Link to="/company/subscription" className="inline-link">{t('View subscription')}</Link>}>
            <div className="company-card-body">
            {data.current_subscription ? <div className="stack">
              <strong>{data.current_subscription.plan_snapshot?.name ?? t('Purchased plan')}</strong>
              <div><Badge value={data.current_subscription.effective_status} /></div>
              <span className="muted">{t('Expires at')} {date(data.current_subscription.expires_at)}</span>
            </div> : <Empty title="No current subscription" />}
            <hr className="company-divider" />
            <h3 className="company-section-title">{t('Recent notifications')}</h3>
            {data.recent_notifications.length ? <ul className="preview-list">{data.recent_notifications.map(item => <li key={item.id}>
              <strong>{item.title}</strong><p>{item.message}</p><small>{date(item.created_at, true)}</small>
            </li>)}</ul> : <Empty title="No notifications" />}
            </div>
          </Card>
        </div>
        <section className="stack" aria-label={t('Plan usage')}><h2 className="company-section-title">{t('Plan usage')}</h2><UsageCards usage={data.usage} /></section>
      </>
    }}</ResourceState>
  </div>
}
