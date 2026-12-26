import { useState } from 'react'
import { Plus } from 'lucide-react'
import { Link, useLocation, useNavigate, useParams } from 'react-router'
import { useLocale } from '../../context/contexts'
import { useAction } from '../../hooks/useAction'
import { useResource } from '../../hooks/useResource'
import { plans } from '../../services/platform'
import { currencies, flags } from '../../utils/values'
import { ActionError, Badge, Button, Card, Feedback, InputField, LinkButton, PageHeader, ResourceState, SelectField, Submit, TextareaField } from '../../components/ui'
import { ConfirmAction } from '../../components/ConfirmAction'
import { ListPage } from '../../components/ListPage'

const limits = [['warehouse_limit', 'Warehouse limit'], ['employee_limit', 'Employee limit'], ['part_limit', 'Part limit']]

export function PlansList() {
  const { state } = useLocation()
  const { t, currency, number } = useLocale()
  const columns = [
    { label: 'Plan', wide: true, render: row => <div className="cell-stack"><Link className="row-link" to={'/platform/plans/' + row.id + '/edit'}><bdi>{row.name}</bdi></Link>{row.description && <small>{row.description}</small>}</div> },
    { label: 'Monthly price', align: 'end', render: row => <bdi>{currency(row.monthly_price, row.currency)}</bdi> },
    { label: 'Annual price', align: 'end', render: row => <bdi>{currency(row.annual_price, row.currency)}</bdi> },
    ...limits.map(([key, label]) => ({ label, align: 'end', render: row => row[key] == null ? t('Unlimited') : number(row[key]) })),
    { label: 'Forecasting', render: row => t(row.has_forecasting ? 'Yes' : 'No') },
    { label: 'AI chatbot', render: row => t(row.has_ai_chatbot ? 'Yes' : 'No') },
    { label: 'Status', render: row => <Badge value={row.is_active ? 'active' : 'inactive'} /> },
  ]
  return <ListPage title="Plans" feedback={state?.saved && <Feedback message="Plan saved." />} toolbarFilter="is_active" description="Manage pricing, limits, and availability for new subscriptions."
    actions={<LinkButton to="/platform/plans/new"><Plus size={18} />{t('New plan')}</LinkButton>}
    loader={plans.list} columns={columns}
    filters={[{ key: 'search' }, { key: 'currency', label: 'Currency', options: currencies }, { key: 'is_active', label: 'Status', options: flags }]}
    sorts={[[ 'created_at', 'Created at' ], ['id', 'ID'], ['name', 'Name'], ['monthly_price', 'Monthly price'], ['is_active', 'Status']]} />
}

function LimitField({ plan, name, label, error }) {
  const { t } = useLocale()
  const [unlimited, setUnlimited] = useState(plan?.[name] == null)
  return <div className="stack compact-gap">
    <InputField label={label} name={name} type="number" dir="ltr" min={1} max={4294967295} step={1} disabled={unlimited}
      required={!unlimited} defaultValue={plan?.[name] ?? ''} error={error} />
    <label className="check"><input type="checkbox" checked={unlimited} onChange={event => setUnlimited(event.target.checked)} />
      {t('Unlimited')} <span className="sr-only">{t(label)}</span>
    </label>
  </div>
}

function PlanForm({ plan, afterSave }) {
  const { t } = useLocale()
  const action = useAction()
  const fields = action.error?.fields ?? {}

  function submit(event) {
    event.preventDefault()
    const data = new FormData(event.currentTarget)
    const payload = {
      name: data.get('name').trim(), description: data.get('description').trim() || null, currency: data.get('currency'),
      monthly_price: data.get('monthly_price').trim(), annual_price: data.get('annual_price').trim() || null,
      has_forecasting: data.has('has_forecasting'), has_ai_chatbot: data.has('has_ai_chatbot'),
    }
    for (const [key] of limits) payload[key] = data.has(key) ? Number(data.get(key)) : null
    void action.run(() => plan ? plans.update(plan.id, payload) : plans.create(payload), afterSave)
  }

  return <form onSubmit={submit} className="stack">
    <Card title="Plan information"><div className="form-grid card-form">
      <InputField label="Plan name" name="name" defaultValue={plan?.name} maxLength={255} required error={fields.name} />
      <SelectField label="Currency" name="currency" defaultValue={plan?.currency ?? 'USD'} error={fields.currency}>
        {currencies.map(code => <option key={code}>{code}</option>)}
      </SelectField>
      <InputField label="Monthly price" name="monthly_price" dir="ltr" defaultValue={plan?.monthly_price} inputMode="decimal" required
        pattern="[0-9]{1,10}([.][0-9]{1,2})?" maxLength={13} error={fields.monthly_price} />
      <InputField label="Annual price" name="annual_price" dir="ltr" defaultValue={plan?.annual_price ?? ''} inputMode="decimal"
        pattern="[0-9]{1,10}([.][0-9]{1,2})?" maxLength={13} error={fields.annual_price} />
      <div className="span-all"><TextareaField label="Description" name="description" rows={3} maxLength={10000}
        defaultValue={plan?.description ?? ''} error={fields.description} /></div>
    </div></Card>
    <Card title="Usage limits"><div className="form-grid card-form thirds">{limits.map(([name, label]) =>
      <LimitField key={name} plan={plan} name={name} label={label} error={fields[name]} />)}</div></Card>
    <Card title="Features"><div className="form-grid card-form">
      <label className="check"><input type="checkbox" name="has_forecasting" defaultChecked={plan?.has_forecasting} />{t('Forecasting')}</label>
      <label className="check"><input type="checkbox" name="has_ai_chatbot" defaultChecked={plan?.has_ai_chatbot} />{t('AI chatbot')}</label>
    </div></Card>
    <ActionError error={action.error} />
    <div className="page-actions"><Submit action={action}>{plan ? 'Save plan' : 'Create plan'}</Submit>
      <LinkButton to="/platform/plans" variant="secondary">{t('Cancel')}</LinkButton></div>
  </form>
}

export function PlanEditor() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { t } = useLocale()
  const [dialog, setDialog] = useState(null)
  const [success, setSuccess] = useState('')
  const resource = useResource(plans.get, id, Boolean(id))

  const saved = () => navigate('/platform/plans', { replace: true, state: { saved: true } })

  function open(plan) {
    const active = !plan.is_active
    setDialog({
      title: active ? 'Activate plan' : 'Deactivate plan', label: active ? 'Activate' : 'Deactivate',
      description: active ? 'This plan becomes available for new subscriptions.' : 'New subscriptions cannot select this plan. Existing purchases stay unchanged.',
      subject: plan.name, danger: !active, run: () => plans.setActive(plan.id, active),
    })
  }

  return <div className="stack page-stack management-page">
    {id && !resource.data && <PageHeader title="Plan information" back="/platform/plans" />}
    <Feedback message={success} />
    {id ? <ResourceState resource={resource}>{({ data: plan }) => <>
      <PageHeader title={<bdi>{plan.name}</bdi>} back="/platform/plans" actions={<><Badge value={plan.is_active ? 'active' : 'inactive'} />
        <Button variant={plan.is_active ? 'danger' : 'primary'} onClick={() => open(plan)}>{t(plan.is_active ? 'Deactivate' : 'Activate')}</Button></>} />
      <PlanForm plan={plan} afterSave={saved} />
    </>}</ResourceState> : <>
      <PageHeader title="New plan" back="/platform/plans" />
      <PlanForm afterSave={saved} />
    </>}
    {dialog && <ConfirmAction config={dialog} onClose={() => setDialog(null)} onConflict={resource.refresh}
      onSuccess={() => { resource.refresh(); setSuccess('Plan status updated.') }} />}
  </div>
}
