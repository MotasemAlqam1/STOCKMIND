import { useMemo, useState } from 'react'
import { ActionError, Card, Details, Feedback, InputField, Submit } from '../../../components/ui'
import { canOperate } from '../../../context/workspaceAccess.mjs'
import { useAuth, useLocale } from '../../../context/contexts'
import { useAction } from '../../../hooks/useAction'
import { useResource } from '../../../hooks/useResource'
import { parts, suppliers } from '../../../services/catalog'
import { intelligence, intelligenceId } from '../../../services/intelligence'
import { RecordPicker } from '../operations/RecordPicker'
import { IntelligenceResult } from './IntelligenceAnalytics'

const fields = [
  ['minimum_stock', 'Minimum stock', 0, 4294967295],
  ['safety_stock', 'Safety stock', 0, 4294967295],
  ['demand_window_days', 'Demand window (days)', 7, 180],
  ['target_coverage_days', 'Target coverage (days)', 1, 90],
  ['dead_stock_days', 'Dead-stock window (days)', 7, 180],
]

export function ReplenishmentSettings({ warehouse, part, onSaved }) {
  const { access } = useAuth()
  const { number } = useLocale()
  const writable = access.role === 'company_admin' && canOperate(access, 'company.settings.manage', 'company.suppliers.view')
  const ids = useMemo(() => [warehouse, part], [warehouse, part])
  const resource = useResource(intelligence.settings, ids)
  return <IntelligenceResult resource={resource}>{data =>
    writable ? <SettingsForm data={data} ids={ids} onSaved={onSaved} />
      : <Card title="Replenishment settings"><Details items={fields.map(([key, label]) => [label, number(data[key])])} /></Card>
  }</IntelligenceResult>
}

function SettingsForm({ data, ids, onSaved }) {
  const { t } = useLocale()
  const [record, setRecord] = useState(data)
  const [values, setValues] = useState(() => Object.fromEntries(fields.map(([key]) => [key, String(data[key])])))
  const [preferred, setPreferred] = useState(data.preferred_supplier_id ?? '')
  const [validation, setValidation] = useState({})
  const [message, setMessage] = useState('')
  const action = useAction()
  const supplierOptions = useMemo(() => (input, signal) => parts.suppliers(ids[1], input, signal).then(page => ({
    ...page, data: page.data.filter(term => term.is_procurement_eligible && term.supplier
      && term.lead_time_days <= 365 && Number(term.unit_cost) > 0)
      .map(term => ({ ...term.supplier, id: String(term.supplier_id) })),
  })), [ids])

  function submit(event) {
    event.preventDefault()
    setMessage('')
    const errors = {}
    const numbers = {}
    for (const [key, , min, max] of fields) {
      const value = Number(values[key])
      if (!/^\d+$/.test(values[key]) || value < min || value > max) errors[key] = 'Enter a whole quantity within the allowed range.'
      else numbers[key] = value
    }
    if (preferred && !intelligenceId(preferred)) errors.preferred_supplier_id = 'Choose a valid record.'
    setValidation(errors)
    if (Object.keys(errors).length) return
    // Preserve the full signed-BIGINT supplier ID in the strict JSON integer field.
    const payload = JSON.stringify(numbers).slice(0, -1) + ',"preferred_supplier_id":' + (preferred || 'null') + '}'
    void action.run(() => intelligence.replaceSettings(ids, payload), saved => {
      setRecord(saved)
      setMessage('Replenishment settings saved.')
      onSaved()
    })
  }

  const error = key => validation[key] ?? action.error?.fields[key]
  return <Card title="Replenishment settings">
    <form className="insight-content stack" onSubmit={submit} noValidate>
      <p className="muted">{t(record.persisted ? 'Saved settings apply to this warehouse and part.' : 'These defaults are active until you save settings for this warehouse and part.')}</p>
      {record.preferred_supplier_eligible === false && <p className="notice" role="status">{t('The saved supplier is ineligible. Choose another supplier or clear the preference.')}</p>}
      <fieldset className="insight-controls insight-fields" disabled={action.busy}>
        {fields.map(([key, label, min, max]) => <InputField key={key} name={key} label={label} value={values[key]} dir="ltr"
          inputMode="numeric" maxLength={String(max).length} required hint={t('Allowed range {min}–{max}', { min, max })} error={error(key)}
          onChange={event => setValues(previous => ({ ...previous, [key]: event.target.value }))} />)}
        <RecordPicker name="preferred_supplier_id" label="Preferred supplier" loader={supplierOptions} get={suppliers.get} value={preferred}
          onChange={setPreferred} error={error('preferred_supplier_id')} clearable />
      </fieldset>
      <Feedback message={message} /><ActionError error={action.error} />
      <div className="insight-actions"><Submit action={action}>Save replenishment settings</Submit></div>
    </form>
  </Card>
}
