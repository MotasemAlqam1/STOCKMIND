import { useState } from 'react'
import { useAuth, useLocale } from '../../context/contexts'
import { useAction } from '../../hooks/useAction'
import { useResource } from '../../hooks/useResource'
import { profile } from '../../services/platform'
import { ActionError, Badge, Card, Details, Feedback, InputField, PageHeader, PasswordField, ResourceState, Submit } from '../../components/ui'

function PersonalForm({ account, updated }) {
  const action = useAction()
  const { t } = useLocale()
  function submit(event) {
    event.preventDefault()
    const data = new FormData(event.currentTarget)
    void action.run(() => profile.update({ name: data.get('name').trim(), phone: data.get('phone').trim() || null }), updated)
  }
  return <Card title="Personal information"><form className="stack card-form" onSubmit={submit}>
    <div className="form-grid">
      <InputField label="Full name" name="name" required maxLength={255} defaultValue={account.name} error={action.error?.fields.name} />
      <InputField label="Phone" name="phone" type="tel" dir="ltr" maxLength={255} defaultValue={account.phone ?? ''} error={action.error?.fields.phone} />
      <InputField label="Email address" value={account.email} readOnly dir="ltr" />
      <InputField label="Role" value={t(account.role)} readOnly />
    </div>
    <ActionError error={action.error} />
    <div className="page-actions"><Submit action={action}>Save profile</Submit></div>
  </form></Card>
}

function ChangePassword() {
  const { t } = useLocale()
  const action = useAction()
  const [success, setSuccess] = useState('')
  const [version, setVersion] = useState(0)

  function submit(event) {
    event.preventDefault()
    const data = new FormData(event.currentTarget)
    const payload = {
      current_password: data.get('current_password'), password: data.get('password'),
      password_confirmation: data.get('password_confirmation'),
    }
    setSuccess('')
    const invalidLength = new TextEncoder().encode(payload.password).length > 72
    void action.run(() => {
      if (invalidLength) throw { localMessage: 'The new password must be at most 72 bytes.' }
      return profile.changePassword(payload)
    }, () => { setVersion(value => value + 1); setSuccess('Password changed. Your current session is still active.') })
  }

  return <Card title="Change password">
    <form key={version} className="stack card-form" onSubmit={submit}>
      <p className="muted">{t('Use at least 12 characters. Other sessions will be signed out.')}</p>
      <Feedback message={success} />
      <PasswordField label="Current password" name="current_password" autoComplete="current-password" required error={action.error?.fields.current_password} />
      <PasswordField label="New password" name="password" minLength={12} autoComplete="new-password" required error={action.error?.fields.password} />
      <PasswordField label="Confirm new password" name="password_confirmation" minLength={12} autoComplete="new-password" required
        error={action.error?.fields.password_confirmation} />
      <ActionError error={action.error} />
      <div className="page-actions"><Submit action={action}>Update password</Submit></div>
    </form>
  </Card>
}

export default function ProfilePage() {
  const { date } = useLocale()
  const { refreshUser } = useAuth()
  const [saved, setSaved] = useState('')
  const [updated, setUpdated] = useState(null)
  const resource = useResource(profile.get)

  return <div className="stack page-stack management-page">
    <PageHeader title="Profile" description="Manage your account details and password." />
    <Feedback message={saved} />
    <ResourceState resource={resource}>{initial => {
      const account = updated ?? initial
      return <div className="chart-row management-profile-grid">
        <div className="stack">
          <PersonalForm account={account} updated={value => { setUpdated(value); setSaved('Profile saved.'); void refreshUser() }} />
          <ChangePassword />
        </div>
        <Card title="Account information"><Details items={[
          ['Account status', <Badge value={account.is_active ? 'active' : 'inactive'} />],
          ['Email verified at', date(account.email_verified_at)],
        ]} /></Card>
      </div>
    }}</ResourceState>
  </div>
}
