import { useState } from 'react'
import { useLocale } from '../../context/contexts'
import { useAction } from '../../hooks/useAction'
import { useResource } from '../../hooks/useResource'
import { permissions } from '../../services/company'
import { ActionError, Button, Card, DataTable, Feedback, ResourceState, SelectField, Submit } from '../../components/ui'

const groups = {
  dashboard: 'Dashboard', employees: 'Employees', permissions: 'Permissions', warehouses: 'Warehouses',
  categories: 'Categories', parts: 'Parts', suppliers: 'Suppliers', inventory: 'Inventory',
  purchase_orders: 'Purchase orders', shipments: 'Shipments', reports: 'Reports', forecasting: 'Forecasting',
  ai: 'AI assistant', notifications: 'Notifications', subscription: 'Subscription', settings: 'Company settings',
}

function PermissionTable({ registry, record, refreshed }) {
  const { t } = useLocale()
  const action = useAction()
  const [draft, setDraft] = useState({})
  const [onlyEditable, setOnlyEditable] = useState(true)
  const overrides = new Map(record.overrides.map(override => [override.permission, override]))
  const defaults = new Set(record.role_defaults)
  const effective = new Set(record.effective_permissions)
  const ceiling = new Set(record.role_ceiling)
  const editable = row => !row.non_delegable && row.actor_has_permission && ceiling.has(row.key)
    && row.assignable_to_roles.includes(record.role)
  const changes = Object.entries(draft).map(([permission, effect]) => ({ permission, effect }))
  const rowsByGroup = new Map()

  for (const row of registry) {
    if (onlyEditable && !editable(row)) continue
    const group = row.key.split('.')[1]
    if (!rowsByGroup.has(group)) rowsByGroup.set(group, [])
    rowsByGroup.get(group).push({ ...row, id: row.key })
  }

  function change(row, effect) {
    setDraft(previous => {
      const next = { ...previous }
      if (effect === (overrides.get(row.key)?.effect ?? 'inherit')) delete next[row.key]
      else next[row.key] = effect
      return next
    })
  }

  function submit(event) {
    event.preventDefault()
    if (!changes.length) return
    void action.run(() => permissions.save(record.employee_id, changes), () => refreshed('Permissions updated.'))
  }

  return <form className="stack card-form" onSubmit={submit}>
    <p className="muted">{t(record.is_active ? 'Grants and revocations override the role default. Use Reset to restore inheritance.'
      : 'Activate the employee to edit permission overrides.')}</p>
    <label className="check"><input type="checkbox" checked={onlyEditable} onChange={event => setOnlyEditable(event.target.checked)} />
      {t('Show editable permissions only')}</label>
    {[...rowsByGroup].map(([group, rows]) => <details className="company-permission-group" key={group} open>
      <summary>{t(groups[group] ?? group)}</summary>
      <DataTable rows={rows} columns={[
        { label: 'Permission', render: row => <><strong>{t(row.key)}</strong>{row.feature && <div className="muted">
          {t(row.feature_available ? 'Included in purchased plan' : 'Unavailable on purchased plan')}
        </div>}</> },
        { label: 'Role default', render: row => t(defaults.has(row.key) ? 'Allowed' : 'Denied') },
        { label: 'Effective permission', render: row => t(effective.has(row.key) ? 'Allowed' : 'Denied') },
        { label: 'Override', render: row => {
          const override = overrides.get(row.key)
          const canEdit = record.is_active && editable(row)
          const value = draft[row.key] ?? override?.effect ?? 'inherit'
          const index = changes.findIndex(change => change.permission === row.key)
          const fieldError = index < 0 ? undefined : action.error?.fields['overrides.' + index + '.effect']
            ?? action.error?.fields['overrides.' + index + '.permission'] ?? action.error?.fields['overrides.' + index]
          return <div className="company-override">
            <SelectField label={t('Override for {permission}', { permission: t(row.key) })} value={value}
              error={fieldError} disabled={!canEdit || action.busy} onChange={event => change(row, event.target.value)}>
              <option value="inherit" disabled={!!override}>{t('Inherit')}</option>
              <option value="grant">{t('Grant')}</option><option value="revoke">{t('Revoke')}</option>
            </SelectField>
            {override && canEdit && <Button variant="ghost" disabled={action.busy || changes.length > 0}
              aria-label={t('Reset override for {permission}', { permission: t(row.key) })}
              onClick={() => void action.run(() => permissions.reset(record.employee_id, row.key), () => refreshed('Permission reset.'))}>
              {t('Reset override')}
            </Button>}
            {!editable(row) && <small className="muted">{t(row.non_delegable ? 'Non-delegable' : 'Outside role ceiling')}</small>}
          </div>
        } },
      ]} />
    </details>)}
    {action.error?.fields.overrides && <p className="field-error">{t('Review permission changes.')}</p>}
    <ActionError error={action.error} />
    {record.is_active && <div className="page-actions">
      <Submit action={action} disabled={!changes.length}>Save permissions</Submit>
      {!!changes.length && <Button variant="ghost" disabled={action.busy} onClick={() => setDraft({})}>{t('Discard changes')}</Button>}
    </div>}
  </form>
}

export function EmployeePermissions({ id }) {
  const registry = useResource(permissions.list)
  const employee = useResource(permissions.get, id)
  const [feedback, setFeedback] = useState('')

  return <section id="employee-permissions">
    <Card title="Roles and permissions">
      <Feedback message={feedback} />
      <ResourceState resource={registry}>{rows =>
        <ResourceState resource={employee}>{record =>
          <PermissionTable registry={rows} record={record} refreshed={message => {
            setFeedback(message)
            employee.refresh()
          }} />
        }</ResourceState>
      }</ResourceState>
    </Card>
  </section>
}
