import { useMemo, useState } from 'react'
import { Link } from 'react-router'
import { Badge, Card, Details, Empty } from '../../../components/ui'
import { canUsePurchaseRecommendation } from '../../../context/workspaceAccess.mjs'
import { useAuth, useLocale } from '../../../context/contexts'
import { useResource } from '../../../hooks/useResource'
import { suppliers } from '../../../services/catalog'
import { intelligence } from '../../../services/intelligence'
import { RecordPicker } from '../operations/RecordPicker'
import { orderBase, validQuantity } from '../procurement/options'
import { DemandSummary, IntelligenceResult, IntelligenceValue } from './IntelligenceAnalytics'

export function Recommendations({ warehouse, part, window, version }) {
  const { t } = useLocale()
  const [supplier, setSupplier] = useState('')
  const query = useMemo(() => [warehouse, part, { ...(window && { window_days: window }), ...(supplier && { supplier_id: supplier }) }],
    [warehouse, part, window, supplier])
  const resource = useResource(intelligence.recommendations, query, true, version)
  return <>
    <Card title="Supplier comparison"><div className="insight-content insight-narrow">
      <RecordPicker label="Filter by supplier" name="intelligence-supplier" loader={suppliers.list}
        get={suppliers.get} value={supplier} onChange={setSupplier} clearable />
      <p className="muted">{t('Proposals rank by lead time, exact order cost, minimum quantity, then supplier ID.')}</p>
    </div></Card>
    <IntelligenceResult resource={resource}>{data => <>
      <DemandSummary data={data} />
      <Card title="Stock and incoming supply">
        <div className="insight-content stack">
          <Details items={[
            ['On hand', <IntelligenceValue value={data.units_on_hand} />],
            ['Outstanding units', <IntelligenceValue value={data.outstanding_total} />],
            ['Dated outstanding', <IntelligenceValue value={data.outstanding_dated} />],
            ['Overdue units', <IntelligenceValue value={data.outstanding_overdue} />],
            ['Undated units', <IntelligenceValue value={data.outstanding_unknown} />],
            ['Beyond planning window', <IntelligenceValue value={data.outstanding_later} />],
            ['Minimum stock', <IntelligenceValue value={data.minimum_stock} />],
            ['Safety stock', <IntelligenceValue value={data.safety_stock} />],
            ['Target coverage (days)', <IntelligenceValue value={data.target_coverage_days} />],
          ]} />
          {data.immediate_stockout_risk && <Badge value="Immediate stockout risk" />}
          {data.same_day_arrival_uncertain && <p className="muted">{t('Same-day arrivals have uncertain timing.')}</p>}
          <p className="muted">{t('Positions include eligible dated supply. Current stock excludes all open purchase quantities.')}</p>
        </div>
      </Card>
      <div className="insight-status">
        <Badge value={data.status} />
        {data.preferred_supplier_eligible === false && <Badge value="Preferred supplier is ineligible" />}
        {data.has_more && <span className="muted">{t('Showing the first 25 ranked suppliers. Use the supplier filter to narrow the results.')}</span>}
      </div>
      {data.proposals.length ? <div className="insight-suppliers">
        {data.proposals.map(proposal => <Proposal key={proposal.supplier_id} {...{ proposal, data, warehouse, part }} />)}
      </div> : <Card><Empty title="No supplier proposal" detail={data.status} /></Card>}
    </>}</IntelligenceResult>
  </>
}

function Proposal({ proposal, data, warehouse, part }) {
  const { t } = useLocale()
  const { user, access } = useAuth()
  const eligible = canUsePurchaseRecommendation(access, warehouse)
    && proposal.status === 'order_recommended' && validQuantity(proposal.recommended_quantity)
  const leadSupply = (BigInt(proposal.lead_inventory_position) - BigInt(data.units_on_hand)).toString()
  const money = value => <IntelligenceValue value={value} suffix={' ' + data.currency} />
  const handoff = {
    user: String(user.id), warehouse, part, supplier: proposal.supplier_id, quantity: proposal.recommended_quantity,
    cost: proposal.unit_cost, currency: data.currency, minimum: proposal.minimum_order_quantity, lead: proposal.lead_time_days,
  }

  return <Card title={proposal.supplier_name || '#' + proposal.supplier_id}>
    <div className="insight-content stack">
      <div className="insight-status"><Badge value={proposal.status} />{proposal.preferred && <Badge value="Preferred supplier" />}</div>
      <Details items={[
        ['Lead time (days)', <IntelligenceValue value={proposal.lead_time_days} />],
        ['Lead-window supply', <IntelligenceValue value={leadSupply} />],
        ['Lead inventory position', <IntelligenceValue value={proposal.lead_inventory_position} />],
        ['Reorder point', <IntelligenceValue value={proposal.reorder_point} />],
        ['Reorder trigger', t(proposal.reorder_triggered ? 'Triggered' : 'Above threshold')],
        ['Target inventory position', <IntelligenceValue value={proposal.target_inventory_position} />],
        ['Target stock', <IntelligenceValue value={proposal.target_stock} />],
        ['Net quantity', <IntelligenceValue value={proposal.net_quantity} />],
        ['Supplier MOQ', <IntelligenceValue value={proposal.minimum_order_quantity} />],
        ['MOQ increase', <IntelligenceValue value={proposal.moq_increment} />],
        ['Recommended units', <IntelligenceValue value={proposal.recommended_quantity} />],
        ['Unit cost', money(proposal.unit_cost)],
        ['Estimated order cost', money(proposal.estimated_cost)],
      ]} />
      <details className="insight-table-disclosure"><summary>{t('How this was calculated')}</summary>
        <p>{t('Reorder point uses lead-time demand plus safety stock, with the minimum as a floor.')}</p>
        <p>{t('Target stock covers lead time plus target days and safety stock. Net need is target stock less target position after the reorder trigger.')}</p>
        <p>{t('The supplier minimum raises a positive net quantity. Estimated cost multiplies exact unit cost by recommended units.')}</p>
      </details>
      {proposal.timing_gap && <p className="muted">{t('Projected stock may run short by day {day}.', { day: proposal.first_gap_day })}</p>}
      {eligible && <div className="insight-actions"><Link className="button button-secondary" to={orderBase + '/new'} state={{ intelligence: handoff }}>
        {t('Review in purchase order form')}</Link></div>}
    </div>
  </Card>
}
