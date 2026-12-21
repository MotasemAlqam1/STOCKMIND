import { Fragment, useState } from 'react'
import { Bell, Building2, ChevronDown, ChevronLeft, LogOut, Menu, Settings, ShieldCheck } from 'lucide-react'
import { Link, matchPath, NavLink, Outlet, useLocation } from 'react-router'
import { useAuth, useLocale } from '../context/contexts'
import { useAction } from '../hooks/useAction'
import { useResource } from '../hooks/useResource'
import { intelligenceAlertType } from '../services/intelligence'
import { ActionError, Brand, Button, Dialog, Empty, IconButton, ResourceState } from '../components/ui'
import { RouteLoadBoundary } from '../components/RouteLoadBoundary'
import { PreferencesControls } from '../components/PreferencesControls'
import './workspace.css'
import './platform-management.css'
import './company-management.css'

function Navigation({ sections, base, label, onNavigate, compact }) {
  const { t } = useLocale()
  const { pathname } = useLocation()
  const destinations = sections.map(([path]) => path.startsWith('/') ? path : base + '/' + path)
  return <nav className="side-nav" aria-label={t(label)}>
    {sections.map(([path, label, Icon, group], index) => {
      const destination = destinations[index]
      const activeChild = destinations.some(child => child.startsWith(destination + '/') && matchPath({ path: child, end: false }, pathname))
      return <Fragment key={path}>
        {!compact && group && group !== sections[index - 1]?.[3] && <span className="side-nav-group">{t(group)}</span>}
        <NavLink to={destination} end={activeChild} onClick={onNavigate}
          title={compact ? t(label) : undefined} aria-label={t(label)}>
          <Icon size={19} aria-hidden="true" /><span>{t(label)}</span>
        </NavLink>
      </Fragment>
    })}
  </nav>
}

function NotificationPreview({ count, revision, notifications, base }) {
  const { t, number, date } = useLocale()
  const [opened, setOpened] = useState(false)
  const items = useResource(notifications.list, 'per_page=4', opened, revision)
  const unreadBadge = count > 99 ? '99+' : number(count)
  const label = count > 0 ? `${t('Notifications')}, ${t('{count} unread', { count: unreadBadge })}` : t('Notifications')
  return <details className="dropdown notification-menu" onToggle={event => setOpened(event.currentTarget.open)}>
    <summary className="icon-button notification-trigger" aria-label={label}>
      <Bell size={19} aria-hidden="true" />
      {count > 0 && <span className="unread-dot">{unreadBadge}</span>}
    </summary>
    <div className="dropdown-panel">
      <div className="dropdown-heading"><strong>{t('Notifications')}</strong>{count != null && <span>{t('{count} unread', { count: number(count) })}</span>}</div>
      <ResourceState resource={items} compact>{result => result.data.length
        ? <ul className="preview-list">{result.data.map(item => {
          const localized = base === '/company' && item.type === intelligenceAlertType
          return <li key={item.id}><strong>{localized ? t(item.title) : item.title}</strong>
            <p>{localized ? t(item.message) : item.message}</p><small>{date(item.created_at)}</small></li>
        })}</ul>
        : <Empty title="No notifications" />}</ResourceState>
      <Link to={base + '/notifications'} className="dropdown-link" onClick={event => { event.currentTarget.closest('details').open = false }}>{t('View all notifications')}</Link>
    </div>
  </details>
}

export function WorkspaceLayout({ base, label, navLabel, sections, notifications, home = base + '/dashboard',
  profilePath = base + '/profile', profileLabel = 'Profile' }) {
  const { user, logout } = useAuth()
  const { t } = useLocale()
  const action = useAction()
  const location = useLocation()
  const [collapsed, setCollapsed] = useState(false)
  const [drawerFor, setDrawerFor] = useState(null)
  const [revision, setRevision] = useState(0)
  const unread = useResource(notifications?.count, '', Boolean(notifications), revision)
  const refreshUnread = () => setRevision(value => value + 1)
  const initials = user?.name?.split(/\s+/).slice(0, 2).map(word => word[0]).join('').toUpperCase() ?? ''
  const platform = base === '/platform'
  const companyManagement = base === '/company' && !/^\/company\/dashboard\/?$/i.test(location.pathname)
  const workspaceName = platform ? t(label) : user?.company?.name ?? t(label)
  const IdentityIcon = platform ? ShieldCheck : Building2

  return <div className={'platform-shell' + (platform ? ' platform-admin-shell' : '') + (collapsed ? ' rail' : '')}>
    <a href="#workspace-content" className="skip-link">{t('Skip to content')}</a>
    <aside className="sidebar">
      <div className="sidebar-top"><Link to={home} aria-label="STOCKMIND"><Brand /></Link>
        <IconButton title={t(collapsed ? 'Expand sidebar' : 'Collapse sidebar')} aria-expanded={!collapsed} onClick={() => setCollapsed(value => !value)}>
          <ChevronLeft size={18} className="directional rail-arrow" />
        </IconButton></div>
      <div className="workspace-identity" title={workspaceName}>
        <span className="workspace-identity-icon"><IdentityIcon size={17} aria-hidden="true" /></span>
        <div><bdi>{workspaceName}</bdi>{!platform && <small>{t(label)}</small>}</div>
      </div>
      <Navigation sections={sections} base={base} label={navLabel} compact={collapsed} />
    </aside>
    {drawerFor === location.key && <Dialog title="Navigation" onClose={() => setDrawerFor(null)}>
      <div className="mobile-nav"><Navigation sections={sections} base={base} label={navLabel} onNavigate={() => setDrawerFor(null)} /></div>
    </Dialog>}
    <div className="workspace">
      <header className="topbar">
        <span className="mobile-menu">
          <IconButton title={t('Open navigation')} aria-haspopup="dialog" aria-expanded={drawerFor === location.key} onClick={() => setDrawerFor(location.key)}>
            <Menu size={22} />
          </IconButton>
        </span>
        <span className="workspace-context"><bdi>{workspaceName}</bdi></span>
        <div className="topbar-actions">
          <PreferencesControls />
          {notifications && <NotificationPreview key={location.key} count={unread.data} revision={revision} notifications={notifications} base={base} />}
          <details className="dropdown account-menu">
            <summary className="account-trigger">
              <span className="sr-only">{t('Account menu')}{' '}</span>
              <span className="avatar" aria-hidden="true">{initials}</span>
              <span className="account-name"><strong><bdi>{user?.name}</bdi></strong>{' '}<small>{t(user?.role)}</small></span>
              <ChevronDown size={15} aria-hidden="true" />
            </summary>
            <div className="dropdown-panel">
              <Link to={profilePath} className="dropdown-link" onClick={event => { event.currentTarget.closest('details').open = false }}><Settings size={17} />{t(profileLabel)}</Link>
              <Button variant="ghost" busy={action.busy} onClick={() => void action.run(logout)}><LogOut size={17} />{t('Sign out')}</Button>
            </div>
          </details>
        </div>
      </header>
      <main id="workspace-content" className={companyManagement ? 'workspace-content management-page company-management' : 'workspace-content'} tabIndex={-1}>
        <ActionError error={action.error} />
        <RouteLoadBoundary><Outlet context={{ refreshUnread }} /></RouteLoadBoundary>
      </main>
    </div>
  </div>
}
