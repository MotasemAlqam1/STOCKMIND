import { useState } from 'react'
import { useLocation, useNavigate, useParams } from 'react-router'
import { Card, Feedback, LinkButton, PageHeader, ResourceState } from '../../../components/ui'
import { useAuth, useLocale } from '../../../context/contexts'
import { canOperate } from '../../../context/workspaceAccess.mjs'
import { useResource } from '../../../hooks/useResource'
import { suppliers } from '../../../services/catalog'
import { supplierFields } from './fields'
import { AddRecord, Identifier, Lifecycle, OperationsList, RecordFacts, RecordLink } from './OperationsUI'
import { statusColumn } from './listOptions'
import { RecordForm } from './RecordForm'
import { SupplierPartManagement } from './SupplierTerms'

const base = '/company/suppliers'
const groups = [
  { title: 'Business information', fields: supplierFields.slice(0, 2) },
  { title: 'Contact information', fields: supplierFields.slice(2, 6) },
  { title: 'Additional details', fields: supplierFields.slice(6) },
]

export function SupplierList() {
  const { access } = useAuth()
  return <OperationsList className="operation-suppliers-list" title="Suppliers" description="Manage supplier contacts and supplier-specific purchasing terms." loader={suppliers.list}
    actions={canOperate(access, 'company.suppliers.manage') && <AddRecord to={`${base}/new`}>Add supplier</AddRecord>}
    columns={[
      { label: 'Name', wide: true, render: row => <RecordLink to={`${base}/${row.id}`} record={row} /> },
      { label: 'Code', render: row => <Identifier value={row.code} /> },
      { label: 'Contact person', render: row => <bdi>{row.contact_person ?? '—'}</bdi> },
      { label: 'Phone', render: row => <Identifier value={row.phone} /> }, statusColumn,
    ]} />
}

export function SupplierForm() {
  const { supplier: id } = useParams()
  const navigate = useNavigate()
  const resource = useResource(suppliers.get, id, Boolean(id))
  const back = id ? `${base}/${id}` : base
  const form = row => <RecordForm record={row} groups={groups} submitLabel={id ? 'Save changes' : 'Create supplier'}
    save={id ? payload => suppliers.update(id, payload) : suppliers.create} onCancel={() => navigate(back)}
    onSaved={saved => navigate(`${base}/${saved.id}`, { replace: true, state: { feedback: 'Supplier saved.' } })} />

  return <div className="stack page-stack">
    <PageHeader title={id ? 'Edit supplier' : 'Add supplier'} back={back} backLabel={id ? 'Back to supplier' : undefined} />
    {id ? <ResourceState resource={resource}>{form}</ResourceState> : form()}
  </div>
}

export function SupplierDetails() {
  const { supplier: id } = useParams()
  const { state } = useLocation()
  const { t } = useLocale()
  const { access } = useAuth()
  const writable = canOperate(access, 'company.suppliers.manage')
  const resource = useResource(suppliers.get, id)
  const [feedback, setFeedback] = useState(state?.feedback)
  return <div className="stack page-stack">
    {!resource.data && <PageHeader title="Supplier details" back={base} />}
    <ResourceState resource={resource}>{row => <>
      <PageHeader title={<bdi>{row.name}</bdi>} description="Supplier details" back={base}
        actions={writable && <><LinkButton to={`${base}/${id}/edit`} variant="secondary">{t('Edit supplier')}</LinkButton>
          <Lifecycle record={row} reason="Open purchase orders and draft shipments block supplier deactivation. Existing links are kept."
            run={() => row.is_active ? suppliers.deactivate(id) : suppliers.activate(id)}
            onSaved={() => { setFeedback('Supplier status updated.'); resource.refresh() }} /></>} />
      <Feedback message={feedback} />
      <Card title="Supplier information"><RecordFacts record={row} items={[
        ['Code', <Identifier value={row.code} />], ['Contact person', row.contact_person], ['Phone', <Identifier value={row.phone} />],
        ['Email', <Identifier value={row.email} />], ['Address', row.address], ['Notes', row.notes],
      ]} /></Card>
      {canOperate(access, 'company.parts.view') && <SupplierPartManagement supplier={row} readOnly={!writable} />}
    </>}</ResourceState>
  </div>
}
