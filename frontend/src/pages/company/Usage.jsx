import { useLocale } from '../../context/contexts'
import { Card, Details } from '../../components/ui'

const categories = [
  ['employees', 'Employees'],
  ['warehouses', 'Warehouses'],
  ['parts', 'Parts'],
]

export function CapacityDetails({ usage }) {
  const { t, number } = useLocale()
  if (!usage) return null
  const status = usage.over_limit ? 'Above purchased limit'
    : usage.limit_state === 'unlimited' ? 'Unlimited'
    : usage.limit_state === 'unknown' ? 'Capacity unknown'
    : usage.available === 0 ? 'Capacity reached' : 'Capacity available'

  return <div className="stack company-capacity" data-capacity={usage.over_limit || usage.available === 0 ? 'limited' : undefined}>
    <div className="capacity-indicator">
      <strong>{t(status)}</strong>
      {usage.limit_state === 'finite' && <progress aria-label={t('Purchased capacity usage')}
        value={Math.min(usage.used, usage.limit)} max={usage.limit} />}
    </div>
    <Details items={[
      ['In use', number(usage.used)],
      ['Purchased limit', usage.limit_state === 'finite' ? number(usage.limit) : t(usage.limit_state === 'unlimited' ? 'Unlimited' : 'Unknown')],
      ['Available', usage.limit_state === 'finite' ? number(usage.available) : t(usage.limit_state === 'unlimited' ? 'Unlimited' : 'Unknown')],
    ]} />
  </div>
}

export function UsageCards({ usage }) {
  return <div className="company-usage-grid">
    {categories.map(([key, label]) => <Card key={key} title={label}>
      <CapacityDetails usage={usage[key]} />
    </Card>)}
  </div>
}
