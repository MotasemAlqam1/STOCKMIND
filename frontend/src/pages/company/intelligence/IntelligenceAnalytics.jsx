import { partName } from '../../../utils/partPresentation.mjs'
import { useMemo, useState } from 'react'
import { Bar, BarChart, CartesianGrid, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { Badge, Card, DataTable, Details, Empty, LinkButton, ResourceState, SelectField } from '../../../components/ui'
import { useLocale } from '../../../context/contexts'
import { useResource } from '../../../hooks/useResource'
import { intelligence } from '../../../services/intelligence'

export function IntelligenceValue({ value, suffix }) {
  const { t } = useLocale()
  return value == null ? <span className="muted">{t('Unavailable')}</span> : <bdi dir="ltr">{value}{suffix}</bdi>
}

export function Classification({ value }) {
  return value ? <Badge value={value} /> : <IntelligenceValue />
}

export function ForecastUnavailable() {
  const { t } = useLocale()
  return <Card><Empty title="Forecasting is unavailable" detail="Your purchased subscription does not include forecasting. Demand history is still available." />
    <div className="insight-content insight-actions"><LinkButton to="/company/subscription" variant="secondary">{t('View subscription')}</LinkButton></div>
  </Card>
}

export function IntelligenceResult({ resource, children }) {
  if (resource.error?.code === 'feature_unavailable') return <ForecastUnavailable />
  return <ResourceState resource={resource}>{children}</ResourceState>
}

export function DemandSummary({ data }) {
  const { t, language } = useLocale()
  const name = partName({ name: data.part_name, name_ar: data.part_name_ar }, language)
  return <Card title={t('Analysis for {part}', { part: name })}>
    <div className="insight-content stack">
      <div className="insight-status"><Badge value={data.sufficiency} /><Classification value={data.classification} />
        {data.stockout && <Badge value="No stock on hand" />}</div>
      <Details items={[
        ['On hand', <IntelligenceValue value={data.units_on_hand} />],
        ['Average units / day', <IntelligenceValue value={data.average_daily_demand} />],
        ['Coverage days', <IntelligenceValue value={data.stock_coverage_days} />],
        ['Eligible days', <IntelligenceValue value={data.eligible_days + ' / ' + data.requested_days} />],
        ['Observed period (UTC)', <bdi dir="ltr">{data.since} → {data.until}</bdi>],
        ['History scope', t(data.history_scope)],
      ]} />
      {data.source_shelf_depletion_days > 0 && <p className="muted">{t('Demand issues emptied a source shelf on {days} days.', { days: data.source_shelf_depletion_days })}</p>}
      <p className="muted">{t('Demand counts fulfilled stock issues. Lost sales and unmet demand are unavailable.')}</p>
    </div>
  </Card>
}

function SeriesChart({ rows, forecast = false }) {
  const { t } = useLocale()
  const Chart = forecast ? LineChart : BarChart
  const label = t(forecast ? 'Forecast units' : 'Observed units')
  return <div className="insight-plot" dir="ltr" aria-hidden="true" data-chart={forecast ? 'forecast' : 'history'}>
    <ResponsiveContainer width="100%" height="100%" minWidth={0} minHeight={0}>
      <Chart data={rows} margin={{ top: 12, right: 14, bottom: 8, left: 4 }} accessibilityLayer={false}>
        <CartesianGrid stroke="var(--border)" vertical={false} />
        <XAxis dataKey="date" tickFormatter={date => date.slice(5)} minTickGap={26} tick={{ fill: 'var(--muted)', fontSize: 11 }} />
        <YAxis width={45} tick={{ fill: 'var(--muted)', fontSize: 11 }} />
        <Tooltip contentStyle={{ background: 'var(--surface)', color: 'var(--body)', borderColor: 'var(--border)' }} />
        {forecast ? <Line type="linear" dataKey="amount" name={label} stroke="var(--violet)" strokeWidth={3}
          strokeDasharray="6 4" dot={rows.length === 1} isAnimationActive={false} />
          : <Bar dataKey="amount" name={label} fill="var(--primary)" radius={[3, 3, 0, 0]} isAnimationActive={false} />}
      </Chart>
    </ResponsiveContainer>
  </div>
}

export function DemandPanel({ warehouse, part, window, version }) {
  const { t } = useLocale()
  const query = useMemo(() => [warehouse, part, window ? { window_days: window } : {}], [warehouse, part, window])
  const resource = useResource(intelligence.demand, query, true, version)
  return <IntelligenceResult resource={resource}>{data => <>
    <DemandSummary data={data} />
    <Card title="Observed demand by UTC day">
      <div className="insight-content">
        <p className="muted">{t('Bars show fulfilled units. Missing observations leave gaps. An eligible zero is recorded as zero.')}</p>
        {data.series.some(day => day.eligible) ? <SeriesChart rows={data.series.map(day =>
          ({ date: day.date, amount: day.quantity == null ? null : Number(day.quantity) }))} />
          : <Empty title="No eligible observations" />}
        <details className="insight-table-disclosure"><summary>{t('View daily observations')}</summary>
          <DataTable rows={data.series.map(day => ({ ...day, id: day.date }))} columns={[
            { label: 'Date (UTC)', render: row => <bdi dir="ltr">{row.date}</bdi> },
            { label: 'Observed units', render: row => <IntelligenceValue value={row.quantity} /> },
            { label: 'Observation', render: row => t(row.eligible ? 'Eligible day' : 'Excluded day') },
          ]} />
        </details>
      </div>
    </Card>
  </>}</IntelligenceResult>
}

export function ForecastPanel({ warehouse, part, window, version }) {
  const { t } = useLocale()
  const [horizon, setHorizon] = useState('30')
  const query = useMemo(() => [warehouse, part, { horizon_days: horizon, ...(window && { window_days: window }) }],
    [warehouse, part, horizon, window])
  const resource = useResource(intelligence.forecast, query, true, version)
  return <>
    <Card className="insight-scope"><div className="insight-content insight-narrow">
      <SelectField name="horizon_days" label="Forecast horizon (days)" value={horizon} onChange={event => setHorizon(event.target.value)}>
        {[1, 5, 7, 14, 30, 60, 90].map(days => <option key={days} value={days}>{days}</option>)}
      </SelectField>
    </div></Card>
    <IntelligenceResult resource={resource}>{data => <Forecast data={data} />}</IntelligenceResult>
    {resource.data && <p className="muted">{t('Forecasts estimate future fulfilled issues using the trailing average.')}</p>}
  </>
}

function Forecast({ data }) {
  const { t } = useLocale()
  const { evaluation } = data
  const rows = data.forecast_total == null ? [] : Array.from({ length: data.horizon_days }, (_, index) => ({
    date: new Date(Date.parse(data.forecast_start + 'T00:00:00Z') + index * 86400000).toISOString().slice(0, 10),
    amount: Number(data.average_daily_demand),
  }))
  return <>
    <DemandSummary data={data} />
    <Card title="Moving-average forecast">
      <div className="insight-content stack">
        <Details items={[
          ['Forecast start (UTC)', <bdi dir="ltr">{data.forecast_start}</bdi>],
          ['Horizon days', <IntelligenceValue value={data.horizon_days} />],
          ['Forecast total units', <IntelligenceValue value={data.forecast_total} />],
          ['Forecast units / day', <IntelligenceValue value={data.average_daily_demand} />],
        ]} />
        {rows.length > 0 ? <>
          <SeriesChart rows={rows} forecast />
          <p className="muted">{t('The dashed line is the projected daily rate. The API calculates the total before rounding the rate.')}</p>
          <details className="insight-table-disclosure"><summary>{t('View daily forecast')}</summary>
            <DataTable rows={rows.map(row => ({ ...row, id: row.date }))} columns={[
              { label: 'Date (UTC)', render: row => <bdi dir="ltr">{row.date}</bdi> },
              { label: 'Forecast units', render: () => <IntelligenceValue value={data.average_daily_demand} /> },
            ]} />
          </details>
        </> : <Empty title="Forecast cannot be calculated" detail={data.sufficiency} />}
      </div>
    </Card>
    {evaluation && <Card title="Chronological backtest">
      <div className="insight-content stack">
        <Details items={[
          ['Evaluation period (UTC)', <bdi dir="ltr">
            <time className="whitespace-nowrap" dateTime={evaluation.since}>{evaluation.since}</time>
            {' → '}
            <time className="whitespace-nowrap" dateTime={evaluation.until}>{evaluation.until}</time>
          </bdi>],
          ['Evaluated days', evaluation.evaluated_days], ['Skipped days', evaluation.skipped_days],
          ['Observed units', <IntelligenceValue value={evaluation.actual_units} />],
          ['MAE (units)', evaluation.mae == null ? t(evaluation.mae_reason) : <IntelligenceValue value={evaluation.mae} />],
          ['WAPE', evaluation.wape == null ? t(evaluation.wape_reason) : <IntelligenceValue value={evaluation.wape} suffix="%" />],
        ]} />
        <p className="muted">{t('Each test day uses earlier observations. MAE is average absolute error. WAPE divides total absolute error by observed units.')}</p>
      </div>
    </Card>}
  </>
}
