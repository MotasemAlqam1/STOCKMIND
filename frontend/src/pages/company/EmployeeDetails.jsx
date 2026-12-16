import { useState } from 'react'
import { useLocation, useParams } from 'react-router'
import { useLocale } from '../../context/contexts'
import { useAction } from '../../hooks/useAction'
import { useResource } from '../../hooks/useResource'
import { employees, roles } from '../../services/company'
import { ActionError, Badge, Button, Card, Details, Dialog, Feedback, PageHeader, ResourceState, SelectField, Submit } from '../../components/ui'
import { ConfirmAction } from '../../components/ConfirmAction'
import { EmployeeFields, TemporaryPasswordFields } from './EmployeeForm'
import { employeeContact } from '../../utils/companyForms'
import { EmployeePermissions } from './EmployeePermissions'
import { WarehouseAssignments } from './WarehouseAssignments'

function ContactEditor({ record, saved }) {
  const action = useAction()
  return <form className="stack company-form card-form" onSubmit={event => {
    event.preventDefault()
    const payload = employeeContact(event.currentTarget)
    void action.run(() => employees.update(record.id, payload), saved)
  }}>
    <EmployeeFields record={record} errors={action.error?.fields} />
    <ActionError error={action.error} />
    <div><Submit action={action}>Save employee</Submit></div>
  </form>
}

function RoleForm({ record, confirm }) {
  const { t } = useLocale()
  const roleOptions = useResource(roles.list)
  const [role, setRole] = useState(record.role)
  return <ResourceState resource={roleOptions} compact>{options => <form className="company-search" onSubmit={event => {
    event.preventDefault()
    if (role === record.role) return
    confirm({
      title: 'Change employee role', label: 'Change role',
      description: 'Changing the role may remove incompatible permission overrides.',
      subject: t(role), run: () => employees.changeRole(record.id, role), success: 'Employee role updated.',
    })
  }}>
    <SelectField label="Employee role" name="role" value={role} onChange={event => setRole(event.target.value)}>
      {options.map(item => <option key={item.key} value={item.key}>{t(item.key)}</option>)}
    </SelectField>
    <Button type="submit" variant="secondary" disabled={role === record.role}>{t('Change role')}</Button>
  </form>}</ResourceState>
}

function ResetPassword({ id, close, saved }) {
  const { t } = useLocale()
  const action = useAction()
  function submit(event) {
    event.preventDefault()
    const form = event.currentTarget
    const payload = Object.fromEntries(new FormData(form))
    void action.run(async () => {
      try {
        await employees.resetPassword(id, payload)
      } finally {
        form.reset()
      }
    }, saved)
  }
  return <Dialog title="Reset temporary password" onClose={close} busy={action.busy}>
    <form className="stack dialog-body" onSubmit={submit}>
      <p className="muted">{t('Existing sessions will end. The employee must change the temporary password after signing in.')}</p>
      <TemporaryPasswordFields errors={action.error?.fields} />
      <ActionError error={action.error} />
      <div className="dialog-actions">
        <Button variant="secondary" onClick={close} disabled={action.busy}>{t('Cancel')}</Button>
        <Submit action={action}>Reset password</Submit>
      </div>
    </form>
  </Dialog>
}

export function EmployeeDetails() {
  const { id } = useParams()
  const { state } = useLocation()
  const { t, date } = useLocale()
  const resource = useResource(employees.get, id)
  const [confirm, setConfirm] = useState(null)
  const [reset, setReset] = useState(false)
  const [feedback, setFeedback] = useState(state?.created ? 'Employee created.' : '')

  function changed(message) {
    setFeedback(message)
    resource.refresh()
  }

  function toggle(record) {
    const active = record.is_active
    const label = active ? 'Deactivate employee' : 'Activate employee'
    setConfirm({
      title: label, label, subject: record.name, danger: active,
      description: active ? 'Deactivation ends employee sessions and preserves account history.'
        : 'Activation requires available employee capacity.',
      run: () => active ? employees.deactivate(record.id) : employees.activate(record.id),
      success: active ? 'Employee deactivated.' : 'Employee activated.',
    })
  }

  return <div className="stack page-stack employee-details-page">
    <Feedback message={feedback} />
    <ResourceState resource={resource}>{record => <>
      <PageHeader title={record.name} back="/company/employees" actions={<>
        <Button variant="secondary" onClick={() => toggle(record)}>
          {t(record.is_active ? 'Deactivate employee' : 'Activate employee')}
        </Button>
        {record.is_active && <Button variant="secondary" onClick={() => setReset(true)}>{t('Reset temporary password')}</Button>}
      </>} />
      <Card title="Employee details">
        <Details items={[
          ['Status', <Badge value={record.is_active ? 'active' : 'inactive'} />], ['Role', t(record.role)],
          ['Password change', t(record.must_change_password ? 'Required' : 'Up to date')],
          ['Created at', date(record.created_at, true)], ['Updated at', date(record.updated_at, true)],
        ]} />
        <div className="company-card-body">
          <RoleForm record={record} confirm={setConfirm} />
          <div className="page-actions company-jump-links">
            <a className="inline-link" href="#employee-permissions">{t('Roles and permissions')}</a>
            <a className="inline-link" href="#employee-warehouses">{t('Warehouse assignments')}</a>
          </div>
        </div>
      </Card>
      <Card title="Contact information"><ContactEditor key={record.updated_at} record={record} saved={() => changed('Employee updated.')} /></Card>
      <EmployeePermissions id={id} />
      <WarehouseAssignments id={id} />
    </>}</ResourceState>
    {confirm && <ConfirmAction config={confirm} onClose={() => setConfirm(null)}
      onSuccess={() => changed(confirm.success)} onConflict={resource.refresh} />}
    {reset && <ResetPassword id={id} close={() => setReset(false)} saved={() => {
      setReset(false)
      changed('Temporary password reset.')
    }} />}
  </div>
}
