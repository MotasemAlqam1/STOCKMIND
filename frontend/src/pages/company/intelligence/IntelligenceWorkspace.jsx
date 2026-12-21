import { partName } from '../../../utils/partPresentation.mjs'
import { useMemo, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { Activity, BarChart3, Boxes, Settings2, Truck } from 'lucide-react'
import { Button, Card, DataTable, Empty, InputField, LinkButton, PageHeader, Pagination, ResourceState } from '../../../components/ui'
import { canAccessWarehouse, canOperate, canViewIntelligence, hasEntitlement } from '../../../context/workspaceAccess.mjs'
import { CompanyAccessDenied } from '../../auth/CompanyAccess'
import { useAuth, useLocale } from '../../../context/contexts'
import { useResource } from '../../../hooks/useResource'
import { parts } from '../../../services/catalog'
import { intelligence, intelligenceId } from '../../../services/intelligence'
import { warehouses } from '../../../services/warehouses'
import { RecordPicker } from '../operations/RecordPicker'
import { DemandPanel, ForecastPanel, IntelligenceValue, Classification, ForecastUnavailable } from './IntelligenceAnalytics'
import { Recommendations } from './IntelligenceRecommendations'
import { ReplenishmentSettings } from './ReplenishmentSettings'
import './intelligence.css'

const sections = [
  ['overview', 'Overview', Boxes],
  ['demand', 'Demand history', BarChart3],
  ['forecast', 'Forecast', Activity],
  ['recommendations', 'Recommendations', Truck],
  ['settings', 'Replenishment settings', Settings2],
]
const panels = { demand: DemandPanel, forecast: ForecastPanel, recommendations: Recommendations, settings: ReplenishmentSettings }

function Overview({ warehouse, part, window, version, detailLink }) {
  const { t, language } = useLocale()
  const [page, setPage] = useState(1)
  const query = useMemo(() => [warehouse, { page, per_page: 15, ...(part && { part_id: part }), ...(window && { window_days: window }) }],
    [warehouse, page, part, window])
  const resource = useResource(intelligence.overview, query, true, version)
  return <Card title="Configured parts">
    <ResourceState resource={resource}>{result => <>
      {result.data.length ? <DataTable rows={result.data.map(row => ({ ...row, id: row.part_id }))} columns={[
        { label: 'Part', render: row => detailLink ? <Link className="row-link" to={detailLink(row.part_id)}><bdi>{partName({ name: row.part_name, name_ar: row.part_name_ar }, language) || row.sku}</bdi></Link> : <bdi>{partName({ name: row.part_name, name_ar: row.part_name_ar }, language) || row.sku}</bdi> },
        { label: 'Movement class', render: row => <Classification value={row.classification} /> },
        { label: 'On hand', render: row => <IntelligenceValue value={row.units_on_hand} /> },
        { label: 'Average units / day', render: row => <IntelligenceValue value={row.average_daily_demand} /> },
        { label: 'Coverage days', render: row => <IntelligenceValue value={row.stock_coverage_days} /> },
      ]} /> : <Empty title="No configured parts" detail="Choose an active part to view its demand or set replenishment rules." />}
      {result.meta.total > 0 && <Pagination page={result.meta.current_page} last={Math.min(1000, result.meta.last_page)} total={result.meta.total} onPage={setPage} />}
    </>}</ResourceState>
    <p className="insight-note muted">{t('Overview lists parts with saved settings in the selected warehouse.')}</p>
  </Card>
}

function AnalysisWindow({ current, onApply }) {
  const { t } = useLocale()
  const [draft, setDraft] = useState(current)
  const valid = draft === '' || (/^\d+$/.test(draft) && Number(draft) >= 7 && Number(draft) <= 180)
  return <form className="insight-control" onSubmit={event => { event.preventDefault(); if (valid) onApply(draft) }} noValidate>
    <InputField label="Demand window (days)" name="window_days" dir="ltr" inputMode="numeric" maxLength={3} value={draft}
      hint="7–180 days. Leave blank to use saved settings." error={!valid ? 'Enter 7–180 days.' : null}
      onChange={event => setDraft(event.target.value)} />
    <Button type="submit" variant="secondary" disabled={!valid || draft === current}>{t('Apply')}</Button>
  </form>
}

export default function IntelligenceWorkspace() {
  const { access } = useAuth()
  const admin = access.role === 'company_admin'
  const { t } = useLocale()
  const [params, setParams] = useSearchParams()
  const [version, setVersion] = useState(0)
  const warehouse = intelligenceId(params.get('warehouse'))
  const part = intelligenceId(params.get('part'))
  const window = /^[0-9]{1,3}$/.test(params.get('window') ?? '') && Number(params.get('window')) >= 7
    && Number(params.get('window')) <= 180 ? params.get('window') : ''
  const visible = admin ? sections : sections.filter(([key]) => canViewIntelligence(access, key))
  const requested = params.get('view')
  const view = sections.some(([key]) => key === requested) ? requested : visible[0]?.[0]
  const featureView = !['overview', 'demand'].includes(view)
  const forecastUnavailable = admin && featureView && !hasEntitlement(access, 'has_forecasting')
  const Panel = panels[view]
  const canPickPart = canOperate(access, 'company.parts.view')
  if ((!forecastUnavailable && !canViewIntelligence(access, view))
    || (warehouse && !canAccessWarehouse(access, warehouse))) return <CompanyAccessDenied />
  if (!admin && access.warehouses?.length === 0) return <div className="stack page-stack">
    <PageHeader title="Inventory Intelligence" />
    <Card><Empty title="No assigned warehouses" detail="Only authorized active warehouses can be analyzed." /></Card>
  </div>

  function state(next) {
    const values = { warehouse, part, window, view, ...next }
    return new URLSearchParams(Object.entries(values).filter(([, value]) => value))
  }
  const change = next => setParams(state(next))
  const detailLink = canViewIntelligence(access, 'demand') ? id => ({ search: '?' + state({ part: id, view: 'demand' }).toString() }) : null
  const panel = Panel && <Panel key={[warehouse, part, view].join('/')} warehouse={warehouse} part={part} window={window} version={version}
    onSaved={() => setVersion(value => value + 1)} />

  return <div className="stack page-stack intelligence">
    <PageHeader title="Inventory Intelligence" description="Review fulfilled demand and plan replenishment for your warehouse."
      actions={admin && canOperate(access, 'company.notifications.view') && <LinkButton to="/company/notifications?type=inventory_intelligence" variant="secondary">{t('Intelligence alerts')}</LinkButton>} />
    <Card className="insight-scope"><div className="insight-content insight-controls">
      <RecordPicker label="Warehouse" name="intelligence-warehouse" loader={warehouses.list} get={warehouses.get}
        value={warehouse} onChange={id => change({ warehouse: id, part: '', view })} />
      {warehouse && canPickPart && <RecordPicker key={warehouse} label="Part" name="intelligence-part" loader={parts.list} get={parts.get}
        value={part} clearable onChange={id => change({ part: id, view: id && view === 'overview' && detailLink ? 'demand' : view })} />}
      {warehouse && view !== 'settings' && <AnalysisWindow key={window} current={window} onApply={value => change({ window: value })} />}
    </div></Card>
    <nav className="insight-nav" aria-label={t('Intelligence views')}>{visible.map(([key, label, Icon]) =>
      <Link key={key} to={{ search: '?' + state({ view: key }).toString() }} aria-current={key === view ? 'page' : undefined}>
        <Icon size={17} aria-hidden="true" />{t(label)}</Link>)}</nav>
    {forecastUnavailable ? <ForecastUnavailable /> : featureView
      ? warehouse && part ? panel : <Card><Empty title="Choose a warehouse and part" /></Card>
      : !warehouse ? <Card><Empty title="Choose a warehouse" detail="Only authorized active warehouses can be analyzed." /></Card>
      : view === 'overview' ? <Overview key={[warehouse, part, window].join('/')} {...{ warehouse, part, window, version, detailLink }} />
        : part ? panel : <Card><Empty title="Choose a warehouse and part" /></Card>}
  </div>
}
