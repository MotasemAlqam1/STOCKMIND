import { useState } from 'react'
import { ActionError, Button, Dialog, Submit, TextareaField } from '../../../components/ui'
import { useLocale } from '../../../context/contexts'
import { useAction } from '../../../hooks/useAction'

export function Money({ value, currency }) {
  const { language } = useLocale()
  if (value == null) return null
  const formatted = new Intl.NumberFormat(language, {
    style: currency ? 'currency' : 'decimal', currency, currencyDisplay: 'code',
    minimumFractionDigits: 3, maximumFractionDigits: 3,
  }).format(value)
  return <bdi>{formatted}</bdi>
}

export function Reference({ children }) {
  return <bdi dir="auto">{children}</bdi>
}

export function ReviewError({ error, reload }) {
  const { t } = useLocale()
  return <><ActionError error={error} />
    {reload && ['procurement_revision_conflict', 'purchase_order_status_conflict', 'shipment_status_conflict', 'shipment_confirmation_conflict', 'shipment_receiving_limit_exceeded'].includes(error?.code)
      && <Button variant="secondary" onClick={reload}>{t('Reload current record')}</Button>}</>
}

export function MutationDialog({ title, text, field, initial = '', required = false, execute, finish, close, reload }) {
  const { t } = useLocale()
  const [value, setValue] = useState(initial)
  const action = useAction()
  return <Dialog title={title} onClose={close} busy={action.busy}>
    <form className="dialog-body stack" onSubmit={event => {
      event.preventDefault()
      void action.run(() => execute(value.trim()), finish)
    }}>
      {text && <p className="muted">{t(text)}</p>}
      {field && <TextareaField label={field.label} name={field.name} rows={3} maxLength={2000} required={required}
        value={value} onChange={e => setValue(e.target.value)} error={action.error?.fields[field.name]} />}
      <ReviewError error={action.error} reload={reload} />
      <div className="dialog-actions">
        <Button variant="secondary" onClick={close} disabled={action.busy}>{t('Close')}</Button>
        <Submit action={action} disabled={required && !value.trim()}>{title}</Submit>
      </div>
    </form>
  </Dialog>
}
