import { useState } from 'react'
import { CheckCheck, Circle } from 'lucide-react'
import { Link, useOutletContext } from 'react-router'
import { useLocale } from '../context/contexts'
import { useAction } from '../hooks/useAction'
import { ConfirmAction } from './ConfirmAction'
import { ActionError, Badge, Button, Empty, Feedback } from './ui'
import { ListPage } from './ListPage'
import { intelligenceAlertType, intelligencePath } from '../services/intelligence'

export function NotificationInbox({ notifications, description, markAllDescription, intelligenceAlerts = false, toolbarFilter }) {
  const { t, date } = useLocale()
  const { refreshUnread } = useOutletContext()
  const [revision, setRevision] = useState(0)
  const [confirm, setConfirm] = useState(false)
  const [message, setMessage] = useState('')
  const action = useAction()

  function changed(text) {
    setRevision(value => value + 1)
    refreshUnread()
    setMessage(text)
  }

  function notificationList(rows) {
    if (!rows.length) return <Empty title="No notifications" />
    return <ul className="notification-list">{rows.map(row => {
      const smart = intelligenceAlerts && row.type === intelligenceAlertType
      const unread = !row.read && !(smart && row.resolved)
      return <li key={row.id} className={unread ? 'unread' : ''}>
        <span className="notification-mark"><Circle size={12} fill={unread ? 'currentColor' : 'none'} /></span>
        <div className="notification-copy">
          <div><strong>{smart ? t(row.title) : row.title}</strong><Badge value={smart && row.resolved ? 'Resolved' : row.read ? 'read' : 'unread'} /></div>
          <p>{smart ? t(row.message) : row.message}</p><small>{t(row.type)} · {date(row.created_at, true)}</small>
          {smart && <p><Link className="inline-link" to={intelligencePath}>{t('Open Inventory Intelligence')}</Link></p>}
        </div>
        {unread && <Button variant="secondary" disabled={action.busy} onClick={() =>
          void action.run(() => notifications.read(row.id), () => changed('Notification marked as read.'))}>{t('Mark as read')}</Button>}
      </li>
    })}</ul>
  }

  return <>
    <ListPage title="Notifications" description={description} toolbarFilter={toolbarFilter}
      loader={notifications.list} revision={revision} customTable={notificationList} sorts={[[ 'created_at', 'Created at' ], ['id', 'ID']]}
      filters={[{ key: 'read', label: 'Read status', options: [{ value: '0', label: 'unread' }, { value: '1', label: 'read' }] },
        { key: 'type', label: 'Notification type', type: 'text' }]}
      actions={<Button variant="secondary" onClick={() => setConfirm(true)}><CheckCheck size={18} />{t('Mark all as read')}</Button>}
      feedback={<><Feedback message={message} /><ActionError error={action.error} /></>} />
    {confirm && <ConfirmAction config={{ title: 'Mark all as read', label: 'Mark all as read',
      description: markAllDescription, run: notifications.readAll }}
      onClose={() => setConfirm(false)} onSuccess={() => changed('Notifications marked as read.')} />}
  </>
}
