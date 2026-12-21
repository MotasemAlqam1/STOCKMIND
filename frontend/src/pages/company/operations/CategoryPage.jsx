import { useAuth } from '../../../context/contexts'
import { canOperate } from '../../../context/workspaceAccess.mjs'
import { categories } from '../../../services/catalog'
import { categoryFields } from './fields'
import { MetadataRecords } from './MetadataRecords'
import { statusColumn } from './listOptions'

const config = {
  ...categories, title: 'Categories', description: 'Organize auto parts into categories.',
  add: 'Add category', edit: 'Edit category', detail: 'Category details', createLabel: 'Create category', fields: categoryFields,
  reason: 'Deactivate the active parts in this category before deactivating the category.',
  sorts: [['name', 'Name'], ['id', 'ID'], ['created_at', 'Created at'], ['is_active', 'Status']],
  items: row => [['Description', row.description]],
  columns: open => [
    { label: 'Name', render: row => <button type="button" className="inline-link operation-inline" onClick={() => open(row.id)}><bdi>{row.name}</bdi></button> },
    { label: 'Description', render: row => row.description ?? '—' }, statusColumn,
  ],
}

export default function CategoryPage() {
  const { access } = useAuth()
  return <MetadataRecords config={{ ...config, readOnly: access.role !== 'company_admin' || !canOperate(access, 'company.categories.manage') }} embedded={false} />
}
