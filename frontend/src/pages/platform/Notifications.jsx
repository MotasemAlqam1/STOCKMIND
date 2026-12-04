import { useState } from 'react'
import { CheckCheck, Circle } from 'lucide-react'
import { useOutletContext } from 'react-router'
import { useLocale } from '../../context/contexts'
import { useAction } from '../../hooks/useAction'
import { notifications } from '../../services/platform'
import { ConfirmAction } from '../../components/ConfirmAction'
import { ActionError, Badge, Button, Empty, Feedback } from '../../components/ui'
import { ListPage } from '../../components/ListPage'

export default function NotificationsPage() {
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
    return <ul className="notification-list">{rows.map(row => <li key={row.id} className={row.read ? '' : 'unread'}>
      <span className="notification-mark"><Circle size={12} fill={row.read ? 'none' : 'currentColor'} /></span>
      <div className="notification-copy">
        <div><strong>{row.title}</strong><Badge value={row.read ? 'read' : 'unread'} /></div>
        <p>{row.message}</p><small>{t(row.type)} · {date(row.created_at, true)}</small>
      </div>
      {!row.read && <Button variant="secondary" disabled={action.busy} onClick={() =>
        void action.run(() => notifications.read(row.id), () => changed('Notification marked as read.'))}>{t('Mark as read')}</Button>}
    </li>)}</ul>
  }

  return <>
    <ListPage title="Notifications" description="Review messages addressed to your platform account."
      loader={notifications.list} revision={revision} customTable={notificationList} sorts={[[ 'created_at', 'Created at' ], ['id', 'ID']]}
      filters={[{ key: 'read', label: 'Read status', options: [{ value: '0', label: 'unread' }, { value: '1', label: 'read' }] },
        { key: 'type', label: 'Notification type', type: 'text' }]}
      actions={<Button variant="secondary" onClick={() => setConfirm(true)}><CheckCheck size={18} />{t('Mark all as read')}</Button>}
      feedback={<><Feedback message={message} /><ActionError error={action.error} /></>} />
    {confirm && <ConfirmAction config={{ title: 'Mark all as read', label: 'Mark all as read',
      description: 'This marks all notifications in your platform account as read.', run: notifications.readAll }}
      onClose={() => setConfirm(false)} onSuccess={() => changed('Notifications marked as read.')} />}
  </>
}
