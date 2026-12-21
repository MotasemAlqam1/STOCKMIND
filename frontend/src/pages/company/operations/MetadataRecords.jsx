import { useState } from 'react'
import { Button, Dialog, Feedback, ResourceState } from '../../../components/ui'
import { useLocale } from '../../../context/contexts'
import { useResource } from '../../../hooks/useResource'
import { AddRecord, Lifecycle, OperationsList, RecordFacts } from './OperationsUI'
import { RecordForm } from './RecordForm'

// Short records keep their list filters and parent context while a record or its form is open.
export function MetadataRecords({ config, embedded = true }) {
  const { t } = useLocale()
  const [panel, setPanel] = useState(null)
  const [revision, setRevision] = useState(0)
  const [feedback, setFeedback] = useState('')
  const record = useResource(config.get, panel?.id ?? '', Boolean(panel?.id))
  const close = () => setPanel(null)
  const open = id => setPanel({ id, mode: 'view' })

  function saved(row) {
    setRevision(value => value + 1)
    setFeedback('Changes saved.')
    if (panel?.id) {
      if (row) setPanel({ id: panel.id, mode: 'view' })
      record.refresh()
    } else close()
  }

  function cancelEdit() {
    if (panel.id) setPanel({ id: panel.id, mode: 'view' })
    else close()
  }

  const duplicate = config.duplicate && (id => <Button variant="secondary" onClick={() => open(id)}>{t('Open existing relationship')}</Button>)
  const writable = !config.readOnly
  const add = writable && !config.blockCreate && <AddRecord onClick={() => setPanel({ mode: 'create' })}>{config.add}</AddRecord>

  return <>
    <OperationsList title={config.title} description={config.description} embedded={embedded} actions={add} loader={config.list}
      columns={config.columns(open)} sorts={config.sorts} filters={config.filters} revision={revision}
      feedback={<><Feedback message={feedback} />{config.notice && <p className="notice">{t(config.notice)}</p>}</>} />
    {writable && panel?.mode === 'create' && <RecordForm dialogTitle={config.add} fields={config.createFields ?? config.fields} save={config.create}
      submitLabel={config.createLabel ?? 'Create record'} onSaved={saved} onCancel={close} pickers={config.pickers} duplicate={duplicate} />}
    {writable && panel?.mode === 'edit' && record.data && <RecordForm dialogTitle={config.edit} fields={config.fields} record={record.data}
      save={payload => config.update(panel.id, payload)} onSaved={saved} onCancel={cancelEdit} />}
    {panel?.mode === 'view' && <Dialog title={config.detail} onClose={close} wide>
      <div className="dialog-body stack"><ResourceState resource={record} compact>{row => <>
        <strong><bdi>{config.subject?.(row) ?? row.name ?? row.code}</bdi></strong>
        <RecordFacts record={row} items={config.items(row)} />
        {config.recordNotice?.(row) && <p className="muted">{t(config.recordNotice(row))}</p>}
        {writable && <div className="page-actions">
          <Button variant="secondary" onClick={() => setPanel({ id: panel.id, mode: 'edit' })}>{t('Edit')}</Button>
          <Lifecycle record={row} subject={config.subject?.(row)} reason={config.reason} parentBlocked={config.parentBlocked?.(row)}
            run={() => row.is_active ? config.deactivate(panel.id) : config.activate(panel.id)} onSaved={() => saved()} />
        </div>}
      </>}</ResourceState></div>
    </Dialog>}
  </>
}
