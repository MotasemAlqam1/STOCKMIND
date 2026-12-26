import { useState } from 'react'
import { ActionError, Button, Card, Dialog, InputField, Submit, TextareaField } from '../../../components/ui'
import { useLocale } from '../../../context/contexts'
import { useAction } from '../../../hooks/useAction'
import { changedValues, fieldValues } from './fields'
import { RecordPicker } from './RecordPicker'

const conflictsByField = {
  warehouse_code_taken: 'code', floor_number_taken: 'floor_number', shelf_code_taken: 'code',
  category_name_taken: 'name', part_barcode_taken: 'barcode', supplier_code_taken: 'code',
}

function FormField({ field, value, change, error, picker }) {
  const { name, label, type } = field
  const attributes = { required: field.required, min: field.min, max: field.max, maxLength: field.maxLength,
    dir: field.dir, inputMode: field.inputMode, pattern: field.pattern }
  const props = { name, label, error, value, onChange: event => change(event.target.value) }
  if (type === 'textarea') return <div className="operation-field-wide"><TextareaField {...props} {...attributes} rows={3} /></div>
  if (type === 'picker') return <RecordPicker {...picker} name={name} label={label} error={error} value={value} onChange={change} />
  return <InputField {...props} {...attributes} hint={field.hint} type={type ?? 'text'} step={type === 'number' ? 1 : undefined} />
}

export function RecordForm({ groups, fields: ungrouped, record, save, onSaved, onCancel, dialogTitle, onConflict,
  submitLabel = 'Save changes', pickers = {}, supplementary, duplicate, media, invalidMedia, canRepeat, initial = {}, imagePending }) {
  const { t } = useLocale()
  const fields = ungrouped ?? groups.flatMap(group => group.fields)
  const baseline = fieldValues(fields, record)
  const [values, setValues] = useState({ ...baseline, ...initial })
  const [localErrors, setLocalErrors] = useState({})
  const action = useAction()
  const payload = changedValues(fields, values, baseline, !record)

  function submit(event) {
    event.preventDefault()
    const errors = Object.fromEntries(fields.filter(field => field.required && !values[field.name].trim())
      .map(field => [field.name, ['This field is required.']]))
    for (const field of fields) {
      const value = values[field.name].trim()
      if (!value) continue
      const control = event.currentTarget.elements.namedItem(field.name)
      if (control?.validity?.typeMismatch) errors[field.name] = ['Enter a valid email address.']
      if (field.type === 'number' && (!Number.isInteger(Number(value)) || Number(value) < field.min || Number(value) > field.max)) {
        errors[field.name] = ['Enter a whole number within the allowed range.']
      }
    }
    if (values.year_from && values.year_to && Number(values.year_from) > Number(values.year_to)) {
      errors.year_to = ['The end year must be at least the start year.']
    }
    if (values.unit_cost && (!/^[0-9]{1,9}(\.[0-9]{1,3})?$/.test(values.unit_cost) || !/[1-9]/.test(values.unit_cost))) {
      errors.unit_cost = ['Enter a positive cost with up to three decimal places.']
    }
    setLocalErrors(errors)
    if (Object.keys(errors).length) {
      const invalid = event.currentTarget.elements.namedItem(Object.keys(errors)[0])
      requestAnimationFrame(() => invalid?.focus())
      return
    }
    if (invalidMedia) {
      event.currentTarget.elements.namedItem('image')?.focus()
      return
    }
    if (!Object.keys(payload).length && !imagePending) return
    const repeat = event.nativeEvent.submitter?.value === 'repeat'
    void action.run(() => Object.keys(payload).length ? save(payload) : record,
      result => onSaved(result, repeat), onConflict)
  }

  function renderFields(section) {
    return <div className="form-grid">{section.map(field => <FormField key={field.name} field={field} value={values[field.name]}
      picker={pickers[field.name]} error={localErrors[field.name] ?? action.error?.fields[field.name]
        ?? (conflictsByField[action.error?.code] === field.name ? [action.error.message] : undefined)}
      change={value => {
        setValues(previous => ({ ...previous, [field.name]: value }))
        setLocalErrors({})
        if (action.error && !action.error.retryAt) action.reset()
      }} />)}</div>
  }

  const form = <form className={'stack ' + (dialogTitle ? 'dialog-body' : 'operation-form')} onSubmit={submit} noValidate>
    <fieldset disabled={action.busy} className="stack operation-fieldset">
      {supplementary}
      {groups ? groups.map(group => group.optional
        ? <details key={group.title} className="workflow-details"
          open={group.fields.some(({ name }) => localErrors[name] || action.error?.fields[name] || conflictsByField[action.error?.code] === name) || undefined}>
          <summary>{t(group.title)}</summary>{renderFields(group.fields)}
        </details>
        : <Card title={group.title} key={group.title} className="operation-form-card">
        {renderFields(group.fields)}
      </Card>) : renderFields(fields)}
      {media}
    </fieldset>
    <ActionError error={action.error} />
    {action.error?.code === 'supplier_part_exists' && duplicate?.(values.part_id)}
    <div className={dialogTitle ? 'dialog-actions' : 'page-actions'}>
      <Button variant="secondary" onClick={onCancel} disabled={action.busy}>{t('Cancel')}</Button>
      <Submit action={action} disabled={Boolean(record && !Object.keys(payload).length && !imagePending)}>{submitLabel}</Submit>
      {canRepeat && <Submit variant="secondary" value="repeat" action={action}>Save & add another</Submit>}
    </div>
  </form>

  return dialogTitle ? <Dialog title={dialogTitle} onClose={onCancel} busy={action.busy}>{form}</Dialog> : form
}
