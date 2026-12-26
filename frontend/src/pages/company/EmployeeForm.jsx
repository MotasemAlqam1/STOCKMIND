import { useRef, useState } from 'react'
import { useNavigate } from 'react-router'
import { useLocale } from '../../context/contexts'
import { useAction } from '../../hooks/useAction'
import { useResource } from '../../hooks/useResource'
import { employees, roles, subscriptions, warehouses } from '../../services/company'
import { RecordPicker } from './operations/RecordPicker'
import { ActionError, Button, LinkButton, Card, InputField, PageHeader, PasswordField, ResourceState, SelectField, Submit } from '../../components/ui'
import { CapacityDetails } from './Usage'
import { employeeContact } from '../../utils/companyForms'

export function EmployeeFields({ record, errors, children }) {
  return <div className="form-grid">
    <InputField label="Full name" name="name" required maxLength={255} defaultValue={record?.name} error={errors?.name} />
    <InputField label="Email address" name="email" type="email" required maxLength={255} dir="ltr"
      defaultValue={record?.email} error={errors?.email} />
    <InputField label="Phone" name="phone" type="tel" maxLength={255} dir="ltr" defaultValue={record?.phone ?? ''} error={errors?.phone} />
    {children}
  </div>
}

export function TemporaryPasswordFields({ errors }) {
  return <div className="form-grid">
    <PasswordField label="Temporary password" name="password" required minLength={12} maxLength={72}
      autoComplete="new-password" error={errors?.password} />
    <PasswordField label="Confirm password" name="password_confirmation" required minLength={12} maxLength={72}
      autoComplete="new-password" error={errors?.password_confirmation} />
  </div>
}

export function EmployeeForm() {
  const { t } = useLocale()
  const navigate = useNavigate()
  const roleOptions = useResource(roles.list)
  const usage = useResource(subscriptions.usage)
  const action = useAction()
  const passwordFields = useRef(null)
  const [selected, setSelected] = useState([])
  const [created, setCreated] = useState(null)
  const done = employee => navigate('/company/employees/' + employee.id, { state: { created: true } })
  const assign = employee => warehouses.save(employee.id, selected.map(row => row.id))

  if (created) return <div className="stack page-stack">
    <PageHeader title="Warehouse assignments" back="/company/employees" />
    <p role="alert" className="notice notice-error">{t('Employee created. Warehouse assignments could not be confirmed. Retry assignments only.')}</p>
    <bdi>{created.name}</bdi>
    {selected.map(row => <bdi key={row.id}>{row.name} · {row.code}</bdi>)}
    <ActionError error={action.error} />
    <div className="page-actions">
      <Button busy={action.busy} onClick={() => void action.run(() => assign(created), () => done(created))}>{t('Retry assignments')}</Button>
      <LinkButton variant="secondary" to={'/company/employees/' + created.id}>{t('Employee details')}</LinkButton>
    </div>
  </div>

  function submit(event) {
    event.preventDefault()
    const form = event.currentTarget
    const fields = new FormData(form)
    const payload = {
      ...employeeContact(form), role: fields.get('role'),
      password: fields.get('password'), password_confirmation: fields.get('password_confirmation'),
    }
    void action.run(async () => {
      try {
        return await employees.create(payload)
      } finally {
        for (const field of passwordFields.current?.querySelectorAll('input') ?? []) field.value = ''
      }
    }, async employee => {
      if (selected.length) {
        try { await assign(employee) }
        catch (failure) {
          setCreated(employee)
          throw failure
        }
      }
      done(employee)
    }, usage.refresh)
  }

  return <div className="stack page-stack">
    <PageHeader title="Add employee" back="/company/employees" description="Create an employee and set a temporary password." />
    <Card title="Employee capacity">
      <ResourceState resource={usage} compact>{data => <CapacityDetails usage={data.employees} />}</ResourceState>
    </Card>
    <Card title="Employee details">
      <ResourceState resource={roleOptions}>{options => <form className="stack company-form card-form" onSubmit={submit}>
        <EmployeeFields errors={action.error?.fields}>
          <SelectField label="Role" name="role" defaultValue="" required error={action.error?.fields.role}>
            <option value="" disabled>{t('Select employee role')}</option>
            {options.map(role => <option key={role.key} value={role.key}>{t(role.key)}</option>)}
          </SelectField>
        </EmployeeFields>
        <fieldset className="operation-fieldset stack compact-gap" disabled={action.busy}>
          <legend>{t('Warehouse assignments')}</legend>
          {selected.map(row => <div key={row.id} className="page-actions"><bdi>{row.name} · {row.code}</bdi>
            <Button variant="ghost" onClick={() => setSelected(selected.filter(item => item.id !== row.id))}
              aria-label={t('Remove {warehouse}', { warehouse: row.name })}>{t('Remove')}</Button>
          </div>)}
          <RecordPicker loader={warehouses.options} disabledOption={row => !row.is_active || selected.some(item => item.id === row.id)} activeOnly={false} value="" label="Warehouse"
            getLabel={row => row.name + ' · ' + row.code}
            onChange={(_, row) => {
              if (row.is_active && !selected.some(item => item.id === row.id)) setSelected([...selected, row])
            }} />
        </fieldset>
        <div ref={passwordFields}><TemporaryPasswordFields errors={action.error?.fields} /></div>
        <p className="muted">{t('Share the temporary password privately. The employee must change it after signing in.')}</p>
        <ActionError error={action.error} />
        <div><Submit action={action}>Create employee</Submit></div>
      </form>}</ResourceState>
    </Card>
  </div>
}
