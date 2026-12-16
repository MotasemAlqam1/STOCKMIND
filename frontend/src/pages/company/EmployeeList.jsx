import { Link } from 'react-router'
import { useLocale } from '../../context/contexts'
import { useResource } from '../../hooks/useResource'
import { employees, roles } from '../../services/company'
import { flags } from '../../utils/values'
import { ListPage } from '../../components/ListPage'
import { Badge, LinkButton } from '../../components/ui'

export function EmployeeList() {
  const { t, date } = useLocale()
  const roleOptions = useResource(roles.list)
  return <ListPage title="Employees" toolbarFilter="role" description="Manage employee accounts, permissions, and warehouse assignments."
    loader={employees.list} actions={<LinkButton to="/company/employees/new">{t('Add employee')}</LinkButton>}
    filters={[{ key: 'search' }, { key: 'role', label: 'Role', options: roleOptions.data?.map(role => role.key) ?? [] },
      { key: 'is_active', label: 'Status', options: flags }]}
    sorts={[[ 'created_at', 'Created at' ], ['name', 'Name'], ['email', 'Email address'], ['id', 'ID'], ['is_active', 'Status']]}
    columns={[
      { label: 'Name', wide: true, render: row => <Link className="row-link" to={'/company/employees/' + row.id}><bdi>{row.name}</bdi></Link> },
      { label: 'Email address', wide: true, render: row => <bdi>{row.email}</bdi> },
      { label: 'Phone', render: row => <bdi>{row.phone ?? '—'}</bdi> },
      { label: 'Role', render: row => t(row.role) },
      { label: 'Status', render: row => <Badge value={row.is_active ? 'active' : 'inactive'} /> },
      { label: 'Password change', render: row => row.must_change_password ? t('Required') : t('Up to date') },
      { label: 'Created at', render: row => date(row.created_at) },
    ]} />
}
