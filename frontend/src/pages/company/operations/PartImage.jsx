import { useState } from 'react'
import { ImageIcon } from 'lucide-react'
import { ConfirmAction } from '../../../components/ConfirmAction'
import { ActionError, Button, Card, Feedback, Field } from '../../../components/ui'
import { useLocale } from '../../../context/contexts'
import { useAction } from '../../../hooks/useAction'
import { parts } from '../../../services/catalog'
import { partImageSelectionError } from '../../../utils/partPresentation.mjs'
import './part-image.css'

function Photo({ source, thumbnail }) {
  const { t } = useLocale()
  const [failed, setFailed] = useState(false)
  return <span className={'part-photo' + (thumbnail ? ' part-thumbnail' : '')}>
    {source && !failed
      ? <img src={source} alt={thumbnail ? '' : t('Product image')} crossOrigin="use-credentials"
        loading={thumbnail ? 'lazy' : undefined} decoding="async" onError={() => setFailed(true)} />
      : <ImageIcon aria-hidden="true" size={thumbnail ? 17 : 32} />}
  </span>
}

export function PartPhoto({ record, thumbnail = false }) {
  const source = parts.imageSource(record)
  return <Photo key={source} source={source} thumbnail={thumbnail} />
}

export function PartImageEditor({ record, draft, setDraft, setInvalid, afterCreate = false, done }) {
  const { t } = useLocale()
  const action = useAction()
  const [imageRecord, setImageRecord] = useState(null)
  const [selectionError, setSelectionError] = useState('')
  const [feedback, setFeedback] = useState('')
  const [removing, setRemoving] = useState(false)
  const current = imageRecord ?? record

  function choose(event) {
    const file = event.target.files[0]
    event.target.value = ''
    if (!file) return
    const error = partImageSelectionError(file)
    setSelectionError(error)
    setInvalid?.(Boolean(error))
    setFeedback('')
    setDraft(error ? null : { file, url: URL.createObjectURL(file) })
    if (!action.error?.retryAt) action.reset()
  }

  function save() {
    if (!current || !draft) return
    void action.run(() => parts.uploadImage(current.id, draft.file), saved => {
      setImageRecord(saved)
      setDraft(null)
      setFeedback('Product image saved.')
      if (afterCreate) done({ ...record, ...saved })
    })
  }

  return <Card title="Product image" className="operation-form part-image-editor">
    <div className="card-form stack">
      {afterCreate && <p role="alert" className="notice notice-error">{t('Part saved. Image upload failed. Retry the image only.')} <bdi>{record.sku}</bdi></p>}
      <div className="part-image-layout">
        {draft ? <span className="part-photo"><img src={draft.url} alt={t('Image preview')} /></span>
          : <PartPhoto record={current} />}
        <div className="stack compact-gap">
          <Field label={current?.image_url ? 'Choose a replacement image' : 'Choose an image'}
            hint="JPEG, PNG, or WebP. Up to 2 MB and 2048 × 2048 pixels."
            error={selectionError || action.error?.fields.image}>{attributes =>
              <input {...attributes} type="file" name="image" accept=".jpg,.jpeg,.png,.webp" disabled={action.busy} onChange={choose} />
            }</Field>
          {draft && <small className="part-image-filename"><bdi>{draft.file.name}</bdi></small>}
          <div className="page-actions">
            {afterCreate && draft && <Button busy={action.busy} onClick={save}>{t('Save image')}</Button>}
            {(draft || selectionError) && <Button variant="ghost" disabled={action.busy} onClick={() => {
              setSelectionError('')
              setInvalid?.(false)
              setDraft(null)
            }}>{t('Clear selection')}</Button>}
            {current?.image_url && !draft && <Button variant="secondary" onClick={() => setRemoving(true)}>{t('Remove image')}</Button>}

          </div>
        </div>
      </div>
      <Feedback message={feedback} />
      <ActionError error={action.error?.fields.image ? null : action.error} />
    </div>
    {removing && <ConfirmAction config={{
      title: 'Remove image', label: 'Remove image', danger: true, description: 'Remove the image from this part?',
      run: () => parts.removeImage(current.id).then(setImageRecord),
    }} onClose={() => setRemoving(false)} onSuccess={() => {
      setFeedback('Product image removed.')
      setSelectionError('')
      action.reset()
    }} />}
  </Card>
}
