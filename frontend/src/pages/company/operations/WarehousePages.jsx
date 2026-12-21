import { useCallback, useState } from 'react'
import { useLocation, useNavigate, useParams } from 'react-router'
import { Badge, Button, Card, Feedback, LinkButton, PageHeader, ResourceState } from '../../../components/ui'
import { canOperate } from '../../../context/workspaceAccess.mjs'
import { useAuth, useLocale } from '../../../context/contexts'
import { useResource } from '../../../hooks/useResource'
import { floors, shelves, warehouses } from '../../../services/warehouses'
import { floorFields, shelfFields, warehouseFields } from './fields'
import { MetadataRecords } from './MetadataRecords'
import { AddRecord, Capacity, Identifier, Lifecycle, OperationsList, RecordFacts, RecordLink } from './OperationsUI'
import { standardFilters, statusColumn } from './listOptions'
import { RecordForm } from './RecordForm'

const base = '/company/warehouses'
const floorReason = 'Deactivate shelves first. Stock and unfinished allocations also block floor deactivation.'
const warehouseReason = 'Deactivate floors and shelves first. Stock, open purchase orders, and draft shipments may block this change.'
const warehouseGroups = [{ title: 'Warehouse information', fields: warehouseFields }]

export function WarehouseList() {
  const { access } = useAuth()
  const admin = access.role === 'company_admin'
  const add = admin && canOperate(access, 'company.warehouses.manage') && <AddRecord to={`${base}/new`}>Add warehouse</AddRecord>
  return <OperationsList title="Warehouses" description="Manage warehouses and their storage locations." loader={warehouses.list}
    actions={add} feedback={admin && <Capacity kind="warehouses" compact />}
    emptyTitle={admin ? "No warehouses yet" : "No assigned warehouses"} emptyAction={add}
    columns={[
      { label: 'Name', render: row => <RecordLink to={`${base}/${row.id}`} record={row} /> },
      { label: 'Code', render: row => <Identifier value={row.code} /> },
      { label: 'Address', render: row => <bdi>{row.address}</bdi> }, statusColumn,
    ]} />
}

export function WarehouseForm() {
  const { warehouse: id } = useParams()
  const navigate = useNavigate()
  const record = useResource(warehouses.get, id, Boolean(id))
  const [revision, setRevision] = useState(0)
  const back = id ? `${base}/${id}` : base
  const form = row => <RecordForm record={row} groups={warehouseGroups} submitLabel={id ? 'Save changes' : 'Create warehouse'}
    save={id ? payload => warehouses.update(id, payload) : warehouses.create} onCancel={() => navigate(back)}
    onConflict={() => setRevision(value => value + 1)}
    onSaved={saved => navigate(`${base}/${saved.id}`, { replace: true, state: { feedback: 'Warehouse saved.' } })} />

  return <div className="stack page-stack operation-editor-page">
    <PageHeader title={id ? 'Edit warehouse' : 'Add warehouse'} back={back} backLabel={id ? 'Back to warehouse' : undefined} />
    {!id && <Capacity kind="warehouses" revision={revision} />}
    {id ? <ResourceState resource={record}>{form}</ResourceState> : form()}
  </div>
}

function FloorManagement({ warehouse, manage }) {
  const { t, number } = useLocale()
  const list = useCallback((query, signal) => floors.list(warehouse.id, query, signal), [warehouse.id])
  const [adding, setAdding] = useState(false)
  const [revision, setRevision] = useState(0)
  const [feedback, setFeedback] = useState('')

  return <>
    <OperationsList embedded title="Floors" loader={list} revision={revision} feedback={<Feedback message={feedback} />}
      actions={manage && warehouse.is_active && <AddRecord onClick={() => setAdding(true)}>Add floor</AddRecord>}
      filters={[...standardFilters, { key: 'floor_number', label: 'Floor number', min: -32768, max: 32767 }]}
      sorts={[[ 'floor_number', 'Floor number'], ['name', 'Name'], ['id', 'ID'], ['created_at', 'Created at'], ['is_active', 'Status']]}
      columns={[
        { label: 'Name', render: row => <RecordLink to={`${base}/${warehouse.id}/floors/${row.id}`} record={row} /> },
        { label: 'Floor number', render: row => <Identifier value={number(row.floor_number)} /> }, statusColumn,
      ]} />
    {!warehouse.is_active && <p className="muted">{t('Activate the warehouse before adding or activating floors.')}</p>}
    {manage && adding && <RecordForm dialogTitle="Add floor" fields={floorFields} submitLabel="Create floor"
      save={payload => floors.create(warehouse.id, payload)} onCancel={() => setAdding(false)} onSaved={() => {
        setAdding(false); setFeedback('Floor saved.'); setRevision(value => value + 1)
      }} />}
  </>
}

export function WarehouseDetails() {
  const { warehouse: id } = useParams()
  const { state } = useLocation()
  const { t } = useLocale()
  const { access } = useAuth()
  const admin = access.role === 'company_admin'
  const manage = canOperate(access, 'company.warehouses.manage')
  const resource = useResource(warehouses.get, id)
  const [revision, setRevision] = useState(0)
  const [feedback, setFeedback] = useState(state?.feedback)
  const refreshUsage = () => setRevision(value => value + 1)

  return <div className="stack page-stack">
    {!resource.data && <PageHeader title="Warehouse details" back={base} />}
    <ResourceState resource={resource}>{row => <>
      <PageHeader title={<bdi>{row.name}</bdi>} description="Warehouse details" back={base}
        actions={<>{canOperate(access, 'company.inventory.view') && <LinkButton to={`/company/inventory?warehouse_id=${id}`} variant="secondary">{t('View stock')}</LinkButton>}
          {manage && <LinkButton to={`${base}/${id}/edit`} variant="secondary">{t('Edit warehouse')}</LinkButton>}
          {admin && manage && <Lifecycle record={row} reason={warehouseReason} run={() => row.is_active ? warehouses.deactivate(id) : warehouses.activate(id)}
            onConflict={refreshUsage} onSaved={() => { setFeedback('Warehouse status updated.'); resource.refresh(); refreshUsage() }} />}</>} />
      <Feedback message={feedback} />
      <Card title="Warehouse information"><RecordFacts record={row} items={[
        ['Code', <Identifier value={row.code} />], ['Address', row.address], ['Description', row.description],
      ]} /></Card>
      {admin && <Capacity kind="warehouses" revision={revision} />}
      <FloorManagement warehouse={row} manage={manage} />
    </>}</ResourceState>
  </div>
}

function ShelfManagement({ warehouse, floor, manage, canViewStock }) {
  const { access } = useAuth()
  const { t } = useLocale()
  const list = useCallback((query, signal) => shelves.list(warehouse.id, floor.id, query, signal), [warehouse.id, floor.id])
  const get = useCallback((id, signal) => shelves.get(warehouse.id, floor.id, id, signal), [warehouse.id, floor.id])
  const ancestorsActive = warehouse.is_active && floor.is_active
  return <MetadataRecords config={{ title: 'Shelves', detail: 'Shelf details', add: 'Add shelf', edit: 'Edit shelf', createLabel: 'Create shelf',
    reason: 'Positive stock or unfinished allocations block shelf deactivation.', fields: shelfFields, list, get,
    create: payload => shelves.create(warehouse.id, floor.id, payload), update: (id, payload) => shelves.update(warehouse.id, floor.id, id, payload),
    activate: id => shelves.activate(warehouse.id, floor.id, id), deactivate: id => shelves.deactivate(warehouse.id, floor.id, id),
    readOnly: !manage, blockCreate: !ancestorsActive, parentBlocked: () => !ancestorsActive,
    notice: !ancestorsActive && 'Activate the warehouse and floor before adding or activating shelves.',
    sorts: [['code', 'Code'], ['id', 'ID'], ['created_at', 'Created at'], ['is_active', 'Status']],
    columns: open => [
      { label: 'Code', render: row => <button type="button" className="inline-link operation-inline" onClick={() => open(row.id)}><Identifier value={row.code} /></button> },
      { label: 'Description', render: row => row.description ?? '—' }, statusColumn,
      { label: 'Inventory', render: row => canViewStock && (access.role === 'company_admin' || row.is_active && ancestorsActive) && <LinkButton to={`/company/inventory?shelf_id=${row.id}`} variant="secondary">{t('View stock')}</LinkButton> },
    ],
    items: row => [['Warehouse', <bdi>{warehouse.name}</bdi>], ['Floor', <bdi>{floor.name}</bdi>],
      ['Code', <Identifier value={row.code} />], ['Description', row.description]],
    recordNotice: () => !ancestorsActive && 'Activate the warehouse and floor before adding or activating shelves.',
    subject: row => t('Shelf {code}', { code: row.code }),
  }} />
}

export function FloorDetails() {
  const { warehouse: warehouseId, floor: id } = useParams()
  const { access } = useAuth()
  const manage = canOperate(access, 'company.warehouses.manage')
  const { t, number } = useLocale()
  const get = useCallback((key, signal) => floors.get(warehouseId, key, signal), [warehouseId])
  const resource = useResource(get, id)
  const parent = useResource(warehouses.get, warehouseId)
  const [edit, setEdit] = useState(false)
  const [feedback, setFeedback] = useState('')
  const back = `${base}/${warehouseId}`
  const saved = message => { setEdit(false); setFeedback(message); resource.refresh() }

  return <div className="stack page-stack">
    {(!resource.data || !parent.data) && <PageHeader title="Floor details" back={back} backLabel="Back to warehouse" />}
    <ResourceState resource={parent}>{warehouse => <ResourceState resource={resource}>{row => <>
      <PageHeader title={<bdi>{row.name}</bdi>} description="Floor details" back={back} backLabel="Back to warehouse" actions={<>
        {manage && <><Button variant="secondary" onClick={() => setEdit(true)}>{t('Edit floor')}</Button>
        <Lifecycle record={row} reason={floorReason} parentBlocked={!warehouse.is_active}
          run={() => row.is_active ? floors.deactivate(warehouseId, id) : floors.activate(warehouseId, id)}
          onSaved={() => saved('Floor status updated.')} /></>}
      </>} />
      <Feedback message={feedback} />
      <Card title="Floor information"><RecordFacts record={row} items={[
        ['Warehouse', <bdi>{warehouse.name}</bdi>], ['Warehouse status', <Badge value={warehouse.is_active ? 'active' : 'inactive'} />],
        ['Floor number', <Identifier value={number(row.floor_number)} />],
      ]} /></Card>
      <ShelfManagement warehouse={warehouse} floor={row} manage={manage} canViewStock={canOperate(access, 'company.inventory.view')} />
      {manage && edit && <RecordForm fields={floorFields} record={row} dialogTitle="Edit floor" save={payload => floors.update(warehouseId, id, payload)}
        onCancel={() => setEdit(false)} onSaved={() => saved('Floor saved.')} />}
    </>}</ResourceState>}</ResourceState>
  </div>
}
