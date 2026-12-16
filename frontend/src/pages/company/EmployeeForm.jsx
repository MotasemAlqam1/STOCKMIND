import { useRef } from 'react'
import { useNavigate } from 'react-router'
import { useLocale } from '../../context/contexts'
import { useAction } from '../../hooks/useAction'
import { useResource } from '../../hooks/useResource'
import { employees, roles, subscriptions } from '../../services/company'
import { ActionError, Card, InputField, PageHeader, PasswordField, ResourceState, SelectField, Submit } from '../../components/ui'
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
    }, employee => navigate('/company/employees/' + employee.id, { state: { created: true } }), usage.refresh)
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
        <div ref={passwordFields}><TemporaryPasswordFields errors={action.error?.fields} /></div>
        <p className="muted">{t('Share the temporary password privately. The employee must change it after signing in.')}</p>
        <ActionError error={action.error} />
        <div><Submit action={action}>Create employee</Submit></div>
      </form>}</ResourceState>
    </Card>
  </div>
}
