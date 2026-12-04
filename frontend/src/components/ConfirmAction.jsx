import { useState } from 'react'
import { useLocale } from '../context/contexts'
import { useAction } from '../hooks/useAction'
import { ActionError, Button, Dialog, Submit, TextareaField } from './ui'

export function ConfirmAction({ config, onClose, onSuccess, onConflict }) {
  const { t } = useLocale()
  const [reason, setReason] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const action = useAction()

  function submit(event) {
    event.preventDefault()
    if (config.payment && !confirmed) return
    void action.run(() => config.run(reason.trim()), () => { onClose(); onSuccess() }, onConflict)
  }

  return <Dialog title={config.title} onClose={onClose} busy={action.busy}>
    <form onSubmit={submit} className="stack dialog-body">
      <p className="muted">{t(config.description)}</p>
      {config.subject && <div className="dialog-subject">{config.subject}</div>}
      {config.reason && <TextareaField label={config.reason === 'required' ? 'Rejection reason' : 'Reason (optional)'}
        required={config.reason === 'required'} maxLength={2000} rows={3} value={reason} error={action.error?.fields.reason}
        onChange={event => setReason(event.target.value)} />}
      {config.payment && <label className="check">
        <input type="checkbox" checked={confirmed} onChange={event => setConfirmed(event.target.checked)} />
        {t('I confirm the manual payment was collected.')}
      </label>}
      <ActionError error={action.error} />
      <div className="dialog-actions"><Button variant="secondary" onClick={onClose} disabled={action.busy}>{t('Cancel')}</Button>
        <Submit action={action} variant={config.danger ? 'danger' : 'primary'}
          disabled={(config.payment && !confirmed) || (config.reason === 'required' && !reason.trim())}>{config.label}</Submit>
      </div>
    </form>
  </Dialog>
}
