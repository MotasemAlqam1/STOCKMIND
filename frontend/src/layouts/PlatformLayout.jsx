import { useState } from 'react'
import { Bell, Building2, ChevronDown, ChevronLeft, CreditCard, LayoutDashboard, LogOut, Menu, ScrollText, Settings, Tag, Users } from 'lucide-react'
import { Link, NavLink, Outlet, useLocation } from 'react-router'
import { useAuth, useLocale } from '../context/contexts'
import { useAction } from '../hooks/useAction'
import { useResource } from '../hooks/useResource'
import { notifications } from '../services/platform'
import { ActionError, Brand, Button, Dialog, Empty, IconButton, ResourceState } from '../components/ui'
import { PreferencesControls } from '../components/PreferencesControls'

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

function Navigation({ onNavigate, compact }) {
  const { t } = useLocale()
  return <nav className="side-nav" aria-label={t('Platform navigation')}>
    {sections.map(([path, label, Icon]) => <NavLink key={path} to={'/platform/' + path} onClick={onNavigate}
      title={compact ? t(label) : undefined} aria-label={t(label)}>
      <Icon size={19} aria-hidden="true" /><span>{t(label)}</span>
    </NavLink>)}
  </nav>
}

function NotificationPreview({ count, revision }) {
  const { t, number, date } = useLocale()
  const [opened, setOpened] = useState(false)
  const items = useResource(notifications.list, 'per_page=4', opened, revision)
  return <details className="dropdown notification-menu" onToggle={event => setOpened(event.currentTarget.open)}>
    <summary className="icon-button notification-trigger" aria-label={t('Notifications')}>
      <Bell size={19} aria-hidden="true" />
      {count > 0 && <span className="unread-dot">{count > 99 ? '99+' : number(count)}</span>}
    </summary>
    <div className="dropdown-panel">
      <div className="dropdown-heading"><strong>{t('Notifications')}</strong>{count != null && <span>{t('{count} unread', { count: number(count) })}</span>}</div>
      <ResourceState resource={items} compact>{result => result.data.length
        ? <ul className="preview-list">{result.data.map(item => <li key={item.id}><strong>{item.title}</strong><p>{item.message}</p><small>{date(item.created_at)}</small></li>)}</ul>
        : <Empty title="No notifications" />}</ResourceState>
      <Link to="/platform/notifications" className="dropdown-link" onClick={event => { event.currentTarget.closest('details').open = false }}>{t('View all notifications')}</Link>
    </div>
  </details>
}

export function PlatformLayout() {
  const { user, logout } = useAuth()
  const { t } = useLocale()
  const action = useAction()
  const location = useLocation()
  const [collapsed, setCollapsed] = useState(false)
  const [drawerFor, setDrawerFor] = useState(null)
  const [revision, setRevision] = useState(0)
  const unread = useResource(notifications.count, '', true, revision)
  const refreshUnread = () => setRevision(value => value + 1)
  const section = sections.find(([path]) => location.pathname.split('/')[2] === path)
  const initials = user?.name?.split(/\s+/).slice(0, 2).map(word => word[0]).join('').toUpperCase() ?? ''

  return <div className={'platform-shell' + (collapsed ? ' rail' : '')}>
    <a href="#platform-content" className="skip-link">{t('Skip to content')}</a>
    <aside className="sidebar">
      <div className="sidebar-top"><Link to="/platform/dashboard" aria-label="STOCKMIND"><Brand /></Link>
        <IconButton title={t(collapsed ? 'Expand sidebar' : 'Collapse sidebar')} onClick={() => setCollapsed(value => !value)}>
          <ChevronLeft size={18} className="directional rail-arrow" />
        </IconButton></div>
      <div className="sidebar-label">{t('Platform administration')}</div>
      <Navigation compact={collapsed} />
    </aside>
    {drawerFor === location.key && <Dialog title="Navigation" onClose={() => setDrawerFor(null)}>
      <div className="mobile-nav"><Navigation onNavigate={() => setDrawerFor(null)} /></div>
    </Dialog>}
    <div className="workspace">
      <header className="topbar">
        <div className="topbar-title"><span className="mobile-menu"><IconButton title={t('Open navigation')} onClick={() => setDrawerFor(location.key)}><Menu size={22} /></IconButton></span>
          <span className="topbar-section">{t('Platform')}</span><span aria-hidden="true" className="topbar-slash">/</span>
          <strong>{t(section?.[1] ?? 'Platform administration')}</strong>
        </div>
        <div className="topbar-actions">
          <PreferencesControls />
          <NotificationPreview key={location.key} count={unread.data} revision={revision} />
          <details className="dropdown account-menu">
            <summary className="account-trigger" aria-label={t('Account menu')}>
              <span className="avatar">{initials}</span><span className="account-name"><strong>{user?.name}</strong><small>{t('super_admin')}</small></span>
              <ChevronDown size={15} aria-hidden="true" />
            </summary>
            <div className="dropdown-panel">
              <Link to="/platform/profile" className="dropdown-link" onClick={event => { event.currentTarget.closest('details').open = false }}><Settings size={17} />{t('Profile')}</Link>
              <Button variant="ghost" busy={action.busy} onClick={() => void action.run(logout)}><LogOut size={17} />{t('Sign out')}</Button>
            </div>
          </details>
        </div>
      </header>
      <main id="platform-content" className="workspace-content">
        <ActionError error={action.error} />
        <Outlet context={{ refreshUnread }} />
      </main>
    </div>
  </div>
}
