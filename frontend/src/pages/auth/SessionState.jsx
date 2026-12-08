import { useAuth, useLocale } from '../../context/contexts'
import { ActionError, Button, Card, Loading } from '../../components/ui'

export function SessionState({ loading = false }) {
  const { phase, error, retry } = useAuth()
  const { t } = useLocale()
  if (loading || phase === 'loading') return <div className="screen-center"><Loading compact /></div>
  return <div className="screen-center"><Card title="Could not check your session">
    <ActionError error={{ message: error?.response ? 'The server could not complete the request.' : 'The server could not be reached.' }} />
    <Button onClick={retry}>{t('Retry')}</Button>
  </Card></div>
}
