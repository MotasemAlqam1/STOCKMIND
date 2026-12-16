import { useState } from 'react'
import { useAuth, useLocale } from '../../context/contexts'
import { useAction } from '../../hooks/useAction'
import { useResource } from '../../hooks/useResource'
import { profile, settings } from '../../services/company'
import { ActionError, Card, Details, Feedback, InputField, LinkButton, PageHeader, ResourceState, Submit, TextareaField } from '../../components/ui'

function SettingsForm({ company, saved }) {
  const action = useAction()
  return <form className="stack company-form card-form" onSubmit={event => {
    event.preventDefault()
    const fields = new FormData(event.currentTarget)
    void action.run(() => settings.update({
      name: fields.get('name').trim(), email: fields.get('email').trim(),
      phone: fields.get('phone').trim(), address: fields.get('address').trim() || null,
    }), saved)
  }}>
    <div className="form-grid">
      <InputField label="Company name" name="name" required maxLength={255} defaultValue={company.name} error={action.error?.fields.name} />
      <InputField label="Company email" name="email" type="email" dir="ltr" required maxLength={255}
        defaultValue={company.email} error={action.error?.fields.email} />
      <InputField label="Company phone" name="phone" type="tel" dir="ltr" required maxLength={255}
        defaultValue={company.phone} error={action.error?.fields.phone} />
      <InputField label="Currency" value={company.currency} readOnly />
    </div>
    <TextareaField label="Address" name="address" rows={3} maxLength={255} defaultValue={company.address ?? ''} error={action.error?.fields.address} />
    <ActionError error={action.error} />
    <div><Submit action={action}>Save settings</Submit></div>
  </form>
}

export function CompanySettings() {
  const resource = useResource(settings.get)
  const { refreshUser } = useAuth()
  const [saved, setSaved] = useState(false)
  return <div className="stack page-stack">
    <PageHeader title="Company settings" description="Update how people contact your company." />
    <Feedback message={saved && 'Company settings saved.'} />
    <Card title="Company contact information">
      <ResourceState resource={resource}>{record => <SettingsForm company={record} saved={() => {
        setSaved(true)
        resource.refresh()
        return refreshUser()
      }} />}</ResourceState>
    </Card>
  </div>
}

function ProfileForm({ account, saved }) {
  const action = useAction()
  return <form className="stack company-form card-form" onSubmit={event => {
    event.preventDefault()
    const fields = new FormData(event.currentTarget)
    void action.run(() => profile.update({ name: fields.get('name').trim(), phone: fields.get('phone').trim() || null }), saved)
  }}>
    <div className="form-grid">
      <InputField label="Full name" name="name" required maxLength={255} defaultValue={account.name} error={action.error?.fields.name} />
      <InputField label="Phone" name="phone" type="tel" dir="ltr" maxLength={255} defaultValue={account.phone ?? ''} error={action.error?.fields.phone} />
    </div>
    <ActionError error={action.error} />
    <div><Submit action={action}>Save profile</Submit></div>
  </form>
}

export function CompanyProfile() {
  const { t } = useLocale()
  const { refreshUser } = useAuth()
  const resource = useResource(profile.get)
  const [saved, setSaved] = useState(false)
  return <div className="stack page-stack">
    <PageHeader title="Profile" actions={<LinkButton to="/change-password" variant="secondary">{t('Change password')}</LinkButton>} />
    <Feedback message={saved && 'Profile saved.'} />
    <ResourceState resource={resource}>{account => <div className="chart-row management-profile-grid">
      <Card title="Account information"><Details items={[
        ['Email address', <bdi>{account.email}</bdi>], ['Role', t(account.role)], ['Company', account.company?.name],
      ]} /></Card>
      <Card title="Contact information"><ProfileForm account={account} saved={() => {
        setSaved(true)
        resource.refresh()
        return refreshUser()
      }} /></Card>
    </div>}</ResourceState>
  </div>
}
