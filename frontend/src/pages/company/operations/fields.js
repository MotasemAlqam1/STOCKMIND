const text = (name, label, maxLength = 255, required = false, options) => ({ name, label, maxLength, required, ...options })
const integer = (name, label, min, max, required = false, value) => ({ name, label, type: 'number', min, max, required, value })
const notes = (name = 'description', label = 'Description') => ({ name, label, type: 'textarea', maxLength: 5000 })
const name = text('name', 'Name', 255, true)
const code = text('code', 'Code', 64, true, { dir: 'ltr' })

export const warehouseFields = [name, code, text('address', 'Address', 255, true), notes()]
export const floorFields = [name, integer('floor_number', 'Floor number', -32768, 32767, true)]
export const shelfFields = [code, notes()]
export const categoryFields = [name, notes()]
export const partFields = [
  { name: 'category_id', label: 'Category', required: true, type: 'picker' },
  text('name', 'Primary name', 255, true, { dir: 'auto' }),
  text('name_ar', 'Arabic name (optional)', 255, false, { dir: 'rtl' }),
  text('oem_number', 'OEM number', 100, false, { dir: 'ltr' }),
  text('barcode', 'Barcode', 100, false, { dir: 'ltr' }), text('manufacturer', 'Manufacturer'),
  text('vehicle_make', 'Vehicle make'), text('vehicle_model', 'Vehicle model'),
  integer('year_from', 'From year', 1, 9999), integer('year_to', 'To year', 1, 9999), notes(),
]
export const supplierFields = [name, code, text('contact_person', 'Contact person'),
  text('phone', 'Phone', 255, true, { type: 'tel', dir: 'ltr' }), text('email', 'Email', 255, false, { type: 'email', dir: 'ltr' }),
  text('address', 'Address'), notes('notes', 'Notes')]
export const purchasingFields = [
  { name: 'unit_cost', label: 'Unit cost', required: true, dir: 'ltr', inputMode: 'decimal', maxLength: 13,
    hint: 'Enter a positive cost with up to three decimal places.', pattern: '[0-9]{1,9}([.][0-9]{1,3})?' },
  integer('lead_time_days', 'Lead time (days)', 0, 4294967295, true, 0),
  integer('minimum_order_quantity', 'Minimum order quantity', 1, 4294967295, true, 1),
]

export function fieldValues(fields, record) {
  return Object.fromEntries(fields.map(field => [field.name, String(record?.[field.name] ?? field.value ?? '')]))
}

export function changedValues(fields, values, baseline, creating) {
  return Object.fromEntries(fields.flatMap(field => {
    const value = values[field.name].trim()
    if (!creating && value === baseline[field.name].trim()) return []
    return [[field.name, value === '' ? null : ['number', 'picker'].includes(field.type) ? Number(value) : value]]
  }))
}
