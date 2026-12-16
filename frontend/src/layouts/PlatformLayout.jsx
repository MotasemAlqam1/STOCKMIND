import { Bell, Building2, CreditCard, LayoutDashboard, ScrollText, Settings, Tag, Users } from 'lucide-react'
import { useAuth } from '../context/contexts'
import { notifications } from '../services/platform'
import { WorkspaceLayout } from './WorkspaceLayout'

const sections = [
  ['dashboard', 'Dashboard', LayoutDashboard, 'Overview'],
  ['companies', 'Companies', Building2, 'Management'],
  ['users', 'Users', Users, 'Management'],
  ['plans', 'Plans', Tag, 'Billing'],
  ['subscriptions', 'Subscriptions', ScrollText, 'Billing'],
  ['payments', 'Payments', CreditCard, 'Billing'],
  ['notifications', 'Notifications', Bell, 'Account'],
  ['profile', 'Profile', Settings, 'Account'],
]

export function PlatformLayout() {
  const { user } = useAuth()
  return <WorkspaceLayout key={user.id} base="/platform" label="Platform administration" navLabel="Platform navigation"
    sections={sections} notifications={notifications} />
}
