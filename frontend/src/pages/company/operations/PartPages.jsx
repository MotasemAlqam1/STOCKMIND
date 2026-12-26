import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate, useParams } from 'react-router'
import { Copy } from 'lucide-react'
import { ActionError, Button, Card, Feedback, LinkButton, PageHeader, ResourceState } from '../../../components/ui'
import { canOperate } from '../../../context/workspaceAccess.mjs'
import { useAuth, useLocale } from '../../../context/contexts'
import { useResource } from '../../../hooks/useResource'
import { categories, parts } from '../../../services/catalog'
import { partName } from '../../../utils/partPresentation.mjs'
import { partFields } from './fields'
import { AddRecord, Capacity, Identifier, Lifecycle, OperationsList, RecordFacts } from './OperationsUI'
import { standardFilters, statusColumn } from './listOptions'
import { RecordForm } from './RecordForm'
import { RecordPicker } from './RecordPicker'
import { PartSupplierLookup } from './SupplierTerms'
import { PartImageEditor, PartPhoto } from './PartImage'

const base = '/company/parts'
const primary = ['name', 'category_id', 'oem_number']
const groups = [
  { title: 'Basic information', fields: primary.map(name => partFields.find(field => field.name === name)) },
  { title: 'Additional details', optional: true, fields: partFields.filter(field => !primary.includes(field.name)) },
]
const categoryPicker = { loader: categories.list, get: categories.get }
const identifiers = [['sku', 'SKU'], ['barcode', 'Barcode'], ['oem_number', 'OEM number']]
  .map(([key, label]) => ({ key, label, type: 'text', maxLength: 100 }))
const categoryNameFilter = { key: 'category_id', render: (value, change) => <RecordPicker name="category_id" label="Category" {...categoryPicker}
  value={value} onChange={change} clearable activeOnly={false} /> }
const adminFilters = [...standardFilters, categoryNameFilter, ...identifiers]
const idFilters = [...standardFilters, ...identifiers]
const sorts = [['name', 'Name'], ['sku', 'SKU'], ['manufacturer', 'Manufacturer'], ['id', 'ID'], ['created_at', 'Created at'], ['is_active', 'Status']]

function Vehicle({ row }) {
  const { number } = useLocale()
  if (![row.vehicle_make, row.vehicle_model, row.year_from, row.year_to].some(Boolean)) return '—'
  return <div className="cell-stack">
    {(row.vehicle_make || row.vehicle_model) && <bdi>{[row.vehicle_make, row.vehicle_model].filter(Boolean).join(' ')}</bdi>}
    {(row.year_from || row.year_to) && <small><bdi dir="ltr">{[row.year_from, row.year_to].map(value => value ? number(value) : '…').join(' – ')}</bdi></small>}
  </div>
}

export function PartList() {
  const { language } = useLocale()
  const { access } = useAuth()
  const administersCatalog = access.role === 'company_admin' && canOperate(access, 'company.parts.manage')
  const addPart = administersCatalog && <AddRecord to={`${base}/new`}>Add part</AddRecord>
  return <OperationsList className="operation-parts-list" title="Auto parts" description="Manage part identification, vehicle compatibility, and catalog status." loader={parts.list}
    actions={addPart} filters={canOperate(access, 'company.categories.view') ? adminFilters : idFilters} sorts={sorts}
    feedback={administersCatalog && <Capacity kind="parts" compact />} emptyTitle="No parts yet" emptyAction={addPart}
    columns={[
      { label: 'Name', wide: true, render: row => <div className="part-catalog-name">
        <PartPhoto record={row} thumbnail />
        <Link to={`${base}/${row.id}`} className="inline-link operation-inline"><bdi>{partName(row, language)}</bdi></Link>
      </div> },
      { label: 'SKU', render: row => <Identifier value={row.sku} /> },
      { label: 'Category', render: row => row.category_name ? <bdi>{row.category_name}</bdi> : <Identifier value={`#${row.category_id}`} /> },
      { label: 'OEM number', render: row => <Identifier value={row.oem_number} /> },
      { label: 'Barcode', render: row => <Identifier value={row.barcode} /> },
      { label: 'Manufacturer', render: row => <bdi>{row.manufacturer ?? '—'}</bdi> },
      { label: 'Vehicle compatibility', render: row => <Vehicle row={row} /> }, statusColumn,
    ]} />
}

export function PartForm() {
  const { part: id } = useParams()
  const { t } = useLocale()
  const navigate = useNavigate()
  const record = useResource(parts.get, id, Boolean(id))
  const [revision, setRevision] = useState(0)
  const [invalidImage, setInvalidImage] = useState(false)
  const [draft, setDraft] = useState(null)
  useEffect(() => {
    if (draft) return () => URL.revokeObjectURL(draft.url)
  }, [draft])
  const [savedPart, setSavedPart] = useState(null)
  const back = id ? `${base}/${id}` : base
  const [next, setNext] = useState(null)
  const [repeatSave, setRepeatSave] = useState(false)
  function done(saved, repeat) {
    if (!repeat) return navigate(base + '/' + saved.id, { replace: true, state: { feedback: 'Part saved.' } })
    setSavedPart(null)
    setDraft(null)
    setRevision(value => value + 1)
    setNext(saved)
    requestAnimationFrame(() => document.querySelector('main input[name=name]')?.focus())
  }
  async function afterSave(saved, repeat) {
    if (draft) {
      try {
        await parts.uploadImage(saved.id, draft.file)
      } catch {
        setRepeatSave(repeat)
        setSavedPart(saved)
        return
      }
    }
    done(saved, repeat)
  }
  const form = row => savedPart
    ? <PartImageEditor record={savedPart} draft={draft} setDraft={setDraft} afterCreate done={result => done(result, repeatSave)} />
    : <RecordForm key={next?.id} record={row} groups={groups} submitLabel={id ? 'Save changes' : 'Create part'}
      initial={next ? { category_id: String(next.category_id) } : undefined} canRepeat={!id}
      pickers={{ category_id: { ...categoryPicker, activeOnly: !row || row.is_active } }}
      supplementary={<>{next && <Feedback message="Part saved." />}<small>{row ? <>{t('SKU is fixed')} <Identifier value={row.sku} /></> : t('SKU is generated automatically.')}</small></>}
      media={<PartImageEditor record={row} draft={draft} setDraft={setDraft} setInvalid={setInvalidImage} />} invalidMedia={invalidImage} imagePending={Boolean(draft)}
      save={id ? payload => parts.update(id, payload) : parts.create} onCancel={() => navigate(back)}
      onConflict={() => setRevision(value => value + 1)} onSaved={afterSave} />

  return <div className="stack page-stack operation-editor-page">
    <PageHeader title={savedPart ? 'Product image' : id ? 'Edit part' : 'Add part'} back={savedPart ? `${base}/${savedPart.id}` : back}
      backLabel={id || savedPart ? 'Back to part' : undefined} />
    {!id && !savedPart && <Capacity kind="parts" revision={revision} />}
    {id ? <ResourceState resource={record}>{form}</ResourceState> : form()}
  </div>
}

function PartRecord({ row, basePath, showSuppliers, refresh, revision, refreshUsage, feedback, setFeedback }) {
  const { t, language } = useLocale()
  const { access } = useAuth()
  const manage = access.role === 'company_admin' && canOperate(access, 'company.parts.manage')
  const category = useResource(categories.get, row.category_id, canOperate(access, 'company.categories.view'))
  const [copyError, setCopyError] = useState(false)

  async function copySku() {
    try {
      await navigator.clipboard.writeText(row.sku)
      setCopyError(false)
      setFeedback('SKU copied.')
    } catch {
      setCopyError(true)
    }
  }

  return <>
    <PageHeader title={<bdi>{partName(row, language)}</bdi>} description="Part details" back={base}
      actions={<>{canOperate(access, 'company.inventory.view') && <LinkButton to={`/company/inventory?part_id=${row.id}`} variant="secondary">{t('View stock')}</LinkButton>}
        {manage && <><LinkButton to={`${basePath}/edit`} variant="secondary">{t('Edit part')}</LinkButton>
        <Lifecycle record={row} reason="Positive stock, open purchase orders, and draft shipments can block deactivation."
          parentBlocked={category.data?.is_active === false} run={() => row.is_active ? parts.deactivate(row.id) : parts.activate(row.id)}
          onConflict={refreshUsage} onSaved={() => { setFeedback('Part status updated.'); refresh(); refreshUsage() }} /></>}</>} />
    <Feedback message={feedback} />
    <Card title="Part information" actions={<Button variant="secondary" onClick={() => void copySku()}><Copy size={16} aria-hidden="true" />{t('Copy SKU')}</Button>}>
      <ActionError error={copyError ? { message: 'Could not copy the SKU. Select and copy it manually.' } : null} />
      <div className="part-image-layout part-media-details card-form">
        <PartPhoto record={row} />
        <RecordFacts record={row} items={[
          ['Primary name', <bdi>{row.name}</bdi>], ['Arabic name (optional)', row.name_ar && <bdi>{row.name_ar}</bdi>],
          ['SKU', <Identifier value={row.sku} />], ['Category', <bdi>{category.data?.name ?? `#${row.category_id}`}</bdi>],
          ['OEM number', <Identifier value={row.oem_number} />], ['Barcode', <Identifier value={row.barcode} />],
          ['Manufacturer', row.manufacturer], ['Vehicle compatibility', <Vehicle row={row} />], ['Description', row.description],
        ]} />
      </div>
      {category.data?.is_active === false && <p className="notice operation-inset">{t('Activate the category before activating this part.')}</p>}
    </Card>
    {manage && <Capacity kind="parts" revision={revision} />}
    {canOperate(access, 'company.suppliers.view') && (showSuppliers ? <PartSupplierLookup part={row} /> : <Card title="Part suppliers" actions={
      <Link to={`${basePath}/suppliers`} className="inline-link">{t('View part suppliers')}</Link>} />)}
  </>
}

export function PartDetails({ showSuppliers = false }) {
  const { part: id } = useParams()
  const { state } = useLocation()
  const resource = useResource(parts.get, id)
  const [revision, setRevision] = useState(0)
  const [feedback, setFeedback] = useState(state?.feedback)
  return <div className="stack page-stack">
    {!resource.data && <PageHeader title="Part details" back={base} />}
    <ResourceState resource={resource}>{row => <PartRecord row={row} basePath={`${base}/${id}`} showSuppliers={showSuppliers}
      refresh={resource.refresh} revision={revision} refreshUsage={() => setRevision(value => value + 1)} feedback={feedback} setFeedback={setFeedback} />}</ResourceState>
  </div>
}
