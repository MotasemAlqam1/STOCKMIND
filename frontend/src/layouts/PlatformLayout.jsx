import { Bell, Building2, CreditCard, LayoutDashboard, ScrollText, Settings, Tag, Users } from 'lucide-react'
import { notifications } from '../services/platform'
import { WorkspaceLayout } from './WorkspaceLayout'

const sections = [
  ['dashboard', 'Dashboard', LayoutDashboard],
  ['companies', 'Companies', Building2],
  ['users', 'Users', Users],
  ['plans', 'Plans', Tag],
  ['subscriptions', 'Subscriptions', ScrollText],
  ['payments', 'Payments', CreditCard],
  ['notifications', 'Notifications', Bell],
  ['profile', 'Profile', Settings],
]

export function PlatformLayout() {
  return <WorkspaceLayout base="/platform" label="Platform administration" area="Platform" navLabel="Platform navigation"
    sections={sections} notifications={notifications} />
}
