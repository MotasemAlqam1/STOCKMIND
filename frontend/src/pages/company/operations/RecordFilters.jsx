import { useCallback, useState } from 'react'
import { useLocale } from '../../../context/contexts'
import { parts, suppliers } from '../../../services/catalog'
import { purchaseOrders } from '../../../services/procurement'
import { warehouses, floors, shelves } from '../../../services/warehouses'
import { Button } from '../../../components/ui'
import { useResource } from '../../../hooks/useResource'
import { inventory } from '../../../services/inventory'
import { floorLabel, shelfLabel } from '../../../utils/locationPresentation.mjs'
import { partName } from '../../../utils/partPresentation.mjs'
import { RecordPicker } from './RecordPicker'

const named = row => [row.name, row.code].filter(Boolean).join(' · ')
const sources = {
  warehouse_id: ['Warehouse', warehouses, named],
  part_id: ['Part', parts],
  supplier_id: ['Supplier', suppliers, named],
  purchase_order_id: ['Order number', purchaseOrders, row => row.order_number],
}

function ShelfSearch({ value, change }) {
  const { number, t } = useLocale()
  const current = useResource(inventory.list, new URLSearchParams({ shelf_id: value, include_zero: 1, per_page: 1 }).toString(), Boolean(value))
  const [warehouse, setWarehouse] = useState('')
  const [floor, setFloor] = useState('')
  const loadFloors = useCallback((q, s) => floors.list(warehouse, q, s), [warehouse])
  const loadShelves = useCallback((q, s) => shelves.list(warehouse, floor, q, s), [warehouse, floor])
  return <div className="stack compact-gap">
    {value && !floor && <div className="page-actions">
      <bdi>{current.data?.data[0]?.shelf ? shelfLabel(current.data.data[0].shelf, number) : t('Shelf filter applied')}</bdi>
      <Button variant="ghost" onClick={() => change('')}>{t('Clear selection')}</Button>
    </div>}
    <RecordPicker label="Shelf warehouse" loader={warehouses.list} value={warehouse} getLabel={named}
      activeOnly={false} onChange={id => { setWarehouse(id); setFloor(''); change('') }} />
    {warehouse && <RecordPicker key={warehouse} label="Floor" loader={loadFloors} activeOnly={false}
      searchable={false} value={floor} getLabel={row => floorLabel(row, number)} onChange={id => { setFloor(id); change('') }} />}
    {floor && <RecordPicker key={warehouse + '/' + floor} label="Shelf" loader={loadShelves}
      activeOnly={false} value={value} onChange={change} clearable />}
  </div>
}

function FilterPicker({ field, value, change }) {
  const { language } = useLocale()
  const [label, source, format] = sources[field]
  return <RecordPicker label={label} loader={source.list} get={source.get} value={value} clearable
    getLabel={format ?? (row => [partName(row, language), row.sku, row.oem_number].filter(Boolean).join(' · '))}
    activeOnly={false} onChange={id => change(id)} />
}

export function RecordFilter({ field, value, change }) {
  return field === 'shelf_id' ? <ShelfSearch value={value} change={change} />
    : <FilterPicker field={field} value={value} change={change} />
}
