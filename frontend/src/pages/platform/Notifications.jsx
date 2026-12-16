import { NotificationInbox } from '../../components/NotificationInbox'
import { notifications } from '../../services/platform'

export default function NotificationsPage() {
  return <NotificationInbox notifications={notifications} toolbarFilter="read"
    description="Review messages addressed to your platform account."
    markAllDescription="This marks all notifications in your platform account as read." />
}
