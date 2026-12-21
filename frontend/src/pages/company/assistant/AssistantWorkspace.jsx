import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { MessageSquare } from 'lucide-react'
import { ActionError, Badge, Button, Card, Details, Empty, InputField, LinkButton, PageHeader, ResourceState, SelectField, Submit, TextareaField } from '../../../components/ui'
import { canAccessWarehouse, canAskAssistant, canOperate } from '../../../context/workspaceAccess.mjs'
import { useAuth, useLocale } from '../../../context/contexts'
import { useResource } from '../../../hooks/useResource'
import { parts } from '../../../services/catalog'
import { assistant, paymentAiError } from '../../../services/paymentsAi'
import { purchaseOrders } from '../../../services/procurement'
import { warehouses } from '../../../services/warehouses'
import { RecordPicker } from '../operations/RecordPicker'
import './assistant.css'

const base = '/company/ai'
const topics = {
  stock_on_hand: { label: 'Stock on hand', suggestion: 'How many units are on hand?' },
  purchase_order_status: { label: 'Purchase order status', suggestion: 'What is outstanding on this order?' },
  demand_history: { label: 'Demand history', suggestion: 'What demand was fulfilled in this period?', forecasting: true },
  forecast: { label: 'Forecast', suggestion: 'What demand is forecast for this part?', forecasting: true },
  purchase_recommendation: { label: 'Purchase recommendations', suggestion: 'What purchase quantities are recommended?', forecasting: true },
}
const safeId = value => /^[1-9]\d*$/.test(String(value)) && Number.isSafeInteger(Number(value)) ? Number(value) : null
const withOrderName = row => ({ ...row, name: row.order_number })
const getOrder = (id, signal) => purchaseOrders.get(id, signal).then(withOrderName)
const factLabels = {
  on_hand: 'Stock on hand', units_on_hand: 'Stock on hand', ordered: 'Ordered quantity', accepted: 'Accepted quantity',
  outstanding: 'Outstanding quantity', outstanding_total: 'Outstanding supply', order_status: 'Purchase order status', units: 'Fulfilled demand',
  eligible_days: 'Eligible days', zero_demand_days: 'Zero-demand days', since: 'From (UTC)', until: 'Before (UTC)',
  sufficiency: 'Data sufficiency', classification: 'Movement class', average_daily_demand: 'Average units / day',
  method: 'Forecast method', forecast_start: 'Forecast starts', horizon_days: 'Forecast horizon (days)', forecast_total: 'Forecast total',
  evaluated_days: 'Evaluated days', skipped_days: 'Skipped days', mae: 'MAE', mae_reason: 'MAE availability',
  wape: 'WAPE', wape_reason: 'WAPE availability', immediate_stockout_risk: 'Immediate stockout risk',
  currency: 'Currency', status: 'Status', reason: 'Reason', lead_time_days: 'Lead time (days)', minimum_order_quantity: 'Minimum order quantity',
  unit_cost: 'Unit cost', reorder_point: 'Reorder point', target_stock: 'Target stock', reorder_triggered: 'Reorder triggered',
  timing_gap: 'Timing gap', recommended_quantity: 'Recommended quantity', estimated_cost: 'Estimated cost',
  lead_window_supply: 'Lead-window supply',
}

function scopeFrom(turns, intent) {
  if (!Object.hasOwn(topics, intent)) return null
  for (const turn of turns) {
    const ref = turn.references?.find(item => item.type === intent)
    const warehouse = safeId(ref?.warehouse_id)
    const subject = safeId(intent === 'purchase_order_status' ? ref?.purchase_order_id : ref?.part_id)
    if (warehouse && subject) return { intent, warehouse, subject }
  }
  return null
}

function referenceLink(ref) {
  const warehouse = safeId(ref.warehouse_id)
  const part = safeId(ref.part_id)
  const order = safeId(ref.purchase_order_id)
  const supplier = safeId(ref.supplier_id)
  if (ref.type === 'purchase_order_status' && warehouse && order) return '/company/purchase-orders/' + order
  if (ref.type === 'supplier' && supplier) return '/company/suppliers/' + supplier
  if (!warehouse || !part) return null
  if (ref.type === 'stock_on_hand') return '/company/inventory?' + new URLSearchParams({ warehouse_id: warehouse, part_id: part })
  const view = { demand_history: 'demand', forecast: 'forecast', purchase_recommendation: 'recommendations' }[ref.type]
  return typeof view === 'string' ? '/company/intelligence?' + new URLSearchParams({ warehouse, part, view }) : null
}

function FactValue({ value }) {
  const { t } = useLocale()
  if (typeof value === 'boolean') return t(value ? 'Yes' : 'No')
  if (typeof value === 'number' || typeof value === 'string') return <bdi>{typeof value === 'string' ? t(value) : value}</bdi>
  return t('Unavailable')
}

function Turn({ turn }) {
  const { t, date, number } = useLocale()
  const facts = (turn.facts ?? []).filter(row => Object.hasOwn(factLabels, row.key))
  const proposals = turn.facts?.find(row => row.key === 'proposals')?.value
  const links = (turn.references ?? []).flatMap(ref => {
    const to = referenceLink(ref)
    return to ? [{ to, label: ref.type === 'supplier' ? 'Supplier' : topics[ref.type].label }] : []
  })
  return <article className="assistant-turn stack compact-gap">
    <div className="assistant-turn-header">
      <strong>{t('Question')}</strong><small>{date(turn.created_at, true)}</small>
    </div>
    <p dir="auto" className="assistant-question">{turn.question}</p>
    {turn.status === 'completed' ? <>
      <div className="assistant-turn-header">
        <strong>{t('AI assistant')}</strong>
        <Badge value={turn.outcome} />
      </div>
      <p className="assistant-answer" lang={turn.locale === 'ar' ? 'ar' : 'en'} dir={turn.locale === 'ar' ? 'rtl' : 'ltr'}>{turn.answer}</p>
      {(facts.length > 0 || Array.isArray(proposals) && proposals.length > 0) && <details className="assistant-facts">
        <summary>{t('Verified facts')}</summary>
        {facts.length > 0 && <Details items={facts.map(({ key, value }) => [factLabels[key], <FactValue value={value} />])} />}
        {Array.isArray(proposals) && proposals.map(proposal => <section key={proposal.rank} className="assistant-proposal">
          <h3>{t('Supplier proposal {rank}', { rank: number(proposal.rank) })}</h3>
          <Details items={Object.entries(proposal).filter(([key]) => Object.hasOwn(factLabels, key))
            .map(([key, value]) => [factLabels[key], <FactValue value={value} />])} />
        </section>)}
      </details>}
      {links.length > 0 && <ul className="assistant-references" aria-label={t('Source references')}>
        {links.map(({ to, label }) => <li key={to}><Link to={to} className="inline-link">
          {t(label)} {t('source')}
        </Link></li>)}
      </ul>}
      {(turn.limitations ?? []).map(note => <p key={note} className="muted" lang={turn.locale} dir="auto">{note}</p>)}
    </> : <p className="muted">{t(turn.status === 'pending'
      ? 'This question is still processing. Refresh the conversation to check again.'
      : 'This question could not be completed.')}</p>}
  </article>
}

function CursorActions({ back, next }) {
  const { t } = useLocale()
  if (!back && !next) return null
  return <div className="assistant-actions">
    {back && <Button variant="secondary" onClick={back}>{t('Previous page')}</Button>}
    {next && <Button variant="secondary" onClick={next}>{t('Next page')}</Button>}
  </div>
}

function Composer({ scope, conversation, onSent, onCheck, checking = false }) {
  const { access } = useAuth()
  const availableTopics = Object.keys(topics).filter(key => canAskAssistant(access, key))
  const { language, t } = useLocale()
  const [intent, setIntent] = useState(scope?.intent ?? availableTopics[0])
  const [warehouse, setWarehouse] = useState(scope?.warehouse ?? '')
  const [subject, setSubject] = useState(scope?.subject ?? '')
  const [question, setQuestion] = useState('')
  const [windowDays, setWindowDays] = useState('')
  const [horizon, setHorizon] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const [checkNeeded, setCheckNeeded] = useState(false)
  const running = useRef(null)
  const isOrder = intent === 'purchase_order_status'
  const hasWindow = ['demand_history', 'forecast'].includes(intent)
  const validWindow = !windowDays || /^[0-9]{1,2}$/.test(windowDays) && Number(windowDays) >= 7 && Number(windowDays) <= 90
  const validHorizon = !horizon || /^[0-9]{1,2}$/.test(horizon) && Number(horizon) >= 1 && Number(horizon) <= 30
  const loadOrders = useCallback((query, signal) => {
    const params = new URLSearchParams(query)
    params.set('warehouse_id', warehouse)
    return purchaseOrders.list(params, signal).then(data => ({ ...data, data: data.data.map(withOrderName) }))
  }, [warehouse])
  const allowed = canAskAssistant(access, intent) && canAccessWarehouse(access, warehouse) && safeId(warehouse) && safeId(subject) && question.trim() && validWindow && validHorizon
  useEffect(() => () => running.current?.abort(), [])

  async function send(event) {
    event.preventDefault()
    if (!allowed || checking || busy || running.current || checkNeeded || (error?.retryAt && Date.now() < error.retryAt)) return
    const controller = new AbortController()
    running.current = controller
    setBusy(true)
    setError(null)
    try {
      const turn = await assistant.send({
        ...(conversation && { conversation_key: conversation }), locale: language, intent, question: question.trim(),
        args: {
          warehouse_id: safeId(warehouse), [isOrder ? 'purchase_order_id' : 'part_id']: safeId(subject),
          ...(hasWindow && windowDays && { window_days: Number(windowDays) }),
          ...(intent === 'forecast' && horizon && { horizon_days: Number(horizon) }),
        },
      }, controller.signal)
      if (!controller.signal.aborted) {
        setQuestion('')
        onSent(turn.conversation_key)
      }
    } catch (failure) {
      if (!controller.signal.aborted) {
        const result = paymentAiError(failure, 'ai')
        setError(result)
        if (!result.status || result.status >= 500) setCheckNeeded(true)
      }
    } finally {
      if (!controller.signal.aborted) {
        running.current = null
        setBusy(false)
      }
    }
  }

  if (!intent || !canAskAssistant(access, intent) || (scope && !canAccessWarehouse(access, scope.warehouse))) {
    return <Card><Empty title="This conversation has no available source scope." /></Card>
  }
  const fields = error?.fields ?? {}
  return <Card title={scope ? 'Ask a follow-up question' : 'New conversation'}>
    <form className="assistant-content stack" onSubmit={send}>
      {!scope ? <div className="assistant-selectors">
        <SelectField label="Topic" name="intent" value={intent} disabled={busy} error={fields.intent}
          onChange={event => { setIntent(event.target.value); setSubject(''); setHorizon(''); setWindowDays('') }}>
          {availableTopics.map(key => <option key={key} value={key}>{t(topics[key].label)}</option>)}
        </SelectField>
        <RecordPicker label="Warehouse" name="assistant-warehouse" loader={warehouses.list} get={warehouses.get} value={warehouse}
          error={fields['args.warehouse_id']} onChange={id => { if (!busy) { setWarehouse(id); setSubject('') } }} />
        {warehouse && <RecordPicker key={warehouse + intent} label={isOrder ? 'Purchase order' : 'Part'} name="assistant-subject"
          activeOnly={!isOrder} loader={isOrder ? loadOrders : parts.list} get={isOrder ? getOrder : parts.get}
          error={fields[isOrder ? 'args.purchase_order_id' : 'args.part_id']} value={subject} onChange={id => { if (!busy) setSubject(id) }} />}
      </div> : <p className="muted">{t(topics[intent].label)}</p>}
      {hasWindow && <div className="assistant-selectors">
        <InputField label="Demand window (days)" name="assistant-window" inputMode="numeric" maxLength={2} dir="ltr"
          value={windowDays} disabled={busy} error={fields['args.window_days'] ?? (!validWindow ? ['Enter 7 to 90 days.'] : null)}
          onChange={event => setWindowDays(event.target.value)} />
        {intent === 'forecast' && <InputField label="Forecast horizon (days)" name="assistant-horizon" inputMode="numeric" maxLength={2} dir="ltr"
          value={horizon} disabled={busy} error={fields['args.horizon_days'] ?? (!validHorizon ? ['Enter 1 to 30 days.'] : null)}
          onChange={event => setHorizon(event.target.value)} />}
      </div>}
      <TextareaField label="Question" name="question" rows={3} dir="auto" maxLength={500} value={question} disabled={busy}
        error={fields.question} onChange={event => setQuestion(event.target.value)} />
      <p className="muted assistant-hint">{t('Avoid entering credentials, card details, or personal information.')}</p>
      <ActionError error={error} />
      <div className="assistant-actions">
        <Button variant="secondary" disabled={busy} onClick={() => setQuestion(t(topics[intent].suggestion))}>{t('Use suggested question')}</Button>
        {checkNeeded ? <Button onClick={() => { onCheck(); setCheckNeeded(false) }}>{t('Check conversations')}</Button>
          : <Submit action={{ busy, error }} disabled={!allowed || checking}>{'Send question'}</Submit>}
      </div>
      {busy && <p className="muted" role="status">{t('Checking verified data. An answer usually takes 4 to 15 seconds.')}</p>}
    </form>
  </Card>
}

function Conversation({ keyValue, onSent, onCheck }) {
  const { t } = useLocale()
  const [pages, setPages] = useState([])
  const [knownScope, setKnownScope] = useState(null)
  const argument = useMemo(() => [keyValue, pages.at(-1) ?? ''], [keyValue, pages])
  const history = useResource(assistant.history, argument)
  const currentScope = history.data && scopeFrom(history.data.data.turns, history.data.data.intent)
  if (currentScope && (!knownScope || currentScope.intent !== knownScope.intent || currentScope.warehouse !== knownScope.warehouse
    || currentScope.subject !== knownScope.subject)) setKnownScope(currentScope)
  const scope = currentScope || knownScope
  return <div className="stack">
    <Card title="Conversation" actions={<Button variant="secondary" onClick={history.refresh}>{t('Refresh conversation')}</Button>}>
      <div className="assistant-content stack">
        <ResourceState resource={history} compact>{result => <>
          {result.data.turns.length ? [...result.data.turns].reverse().map(turn => <Turn key={turn.id} turn={turn} />)
            : <Empty title="No visible messages" />}
          <CursorActions back={pages.length ? () => setPages(value => value.slice(0, -1)) : null}
            next={result.meta.next_cursor ? () => setPages(value => [...value, result.meta.next_cursor]) : null} />
        </>}</ResourceState>
      </div>
    </Card>
    {scope && history.data && <Composer scope={scope} conversation={keyValue}
      onSent={() => { setPages([]); history.refresh(); onSent(keyValue) }}
      onCheck={() => { setPages([]); history.refresh(); onCheck() }} />}
    {history.data && !scope && <Card><Empty title="This conversation has no available source scope."
      detail="Start a new conversation to choose a warehouse and record." /></Card>}
  </div>
}

function Assistant() {
  const { t, date } = useLocale()
  const { conversation } = useParams()
  const navigate = useNavigate()
  const [pages, setPages] = useState([])
  const [revision, setRevision] = useState(0)
  const list = useResource(assistant.list, pages.at(-1) ?? '', true, revision)
  function refreshConversations() {
    setPages([])
    setRevision(value => value + 1)
  }
  function sent(key) {
    refreshConversations()
    if (key !== conversation) navigate(base + '/' + encodeURIComponent(key))
  }

  return <div className="assistant-layout">
    <Card title="Conversations" className="assistant-history">
      <div className="assistant-content stack compact-gap">
        <LinkButton to={base} variant="secondary"><MessageSquare size={16} aria-hidden="true" />{t('New conversation')}</LinkButton>
        <small>{t('History shows the last 30 days.')}</small>
        <ResourceState resource={list} compact>{data => <>
          {data.data.length > 0 ? <nav aria-label={t('Conversations')}><ul className="assistant-threads">
            {data.data.map(item => <li key={item.conversation_key}>
              <Link to={base + '/' + encodeURIComponent(item.conversation_key)}
                aria-current={item.conversation_key === conversation ? 'page' : undefined}>
                <strong>{t(topics[item.intent]?.label ?? 'Conversation')}</strong><small>{date(item.updated_at, true)}</small>
              </Link>
            </li>)}
          </ul></nav> : <p className="muted">{t('No recent conversations')}</p>}
          <CursorActions back={pages.length ? () => setPages(value => value.slice(0, -1)) : null}
            next={data.meta.next_cursor ? () => setPages(value => [...value, data.meta.next_cursor]) : null} />
        </>}</ResourceState>
      </div>
    </Card>
    {conversation ? <Conversation key={conversation} keyValue={conversation}
      onSent={sent} onCheck={refreshConversations} />
      : <Composer key="new" onSent={sent} onCheck={refreshConversations}
        checking={list.loading || Boolean(list.error)} />}
  </div>
}

export default function AssistantWorkspace() {
  const { t } = useLocale()
  const { access } = useAuth()
  return <div className="stack page-stack">
    <PageHeader title="AI assistant" description="Ask about verified inventory and purchasing records." />
    {canOperate(access, 'company.ai.use') ? <Assistant />
      : <Card><Empty title="AI assistant unavailable" detail="Your purchased subscription does not include the AI assistant." />
        {access.role === 'company_admin' && <div className="company-card-body"><LinkButton to="/company/subscription" variant="secondary">{t('Subscription')}</LinkButton></div>}</Card>}
  </div>
}
