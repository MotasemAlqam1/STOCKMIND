import { useEffect, useRef, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { ActionError, Badge, Button, Card, Details, Loading } from '../../components/ui'
import { useAuth, useLocale } from '../../context/contexts'
import { checkout, hostedSandboxCheckout, paymentAiError } from '../../services/paymentsAi'

const stateLabels = {
  none: 'No Stripe payment attempt',
  awaiting_payment: 'Awaiting payment',
  processing: 'Awaiting payment verification',
  paid: 'Payment verified',
  closed: 'Checkout closed or expired',
  needs_review: 'Payment needs review',
}

function supportedPrice(record) {
  if (record.currency !== 'USD' || !/^\d{1,6}\.\d{2}$/.test(record.price ?? '')) return false
  const minor = Number(record.price.replace('.', ''))
  return minor >= 50 && minor <= 99999999
}

export function SubscriptionCheckout({ record, refreshSubscription }) {
  const { t, currency, date } = useLocale()
  const { companyStatus } = useAuth()
  const refreshCompany = companyStatus.refresh
  const [params] = useSearchParams()
  const returned = ['returned', 'cancelled'].includes(params.get('checkout')) ? params.get('checkout') : null
  const [revision, setRevision] = useState(0)
  const [result, setResult] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const [clearedRetry, setClearedRetry] = useState(null)
  const operation = useRef(null)
  const paid = useRef(false)
  const id = record.id
  const refresh = () => setRevision(value => value + 1)
  const retryAt = error?.retryAt

  useEffect(() => {
    if (!retryAt) return
    const timer = setTimeout(() => setClearedRetry(retryAt), Math.max(0, retryAt - Date.now()))
    return () => clearTimeout(timer)
  }, [retryAt])

  useEffect(() => () => operation.current?.abort(), [])
  useEffect(() => {
    const controller = new AbortController()
    let timer
    let checks = 0
    async function load() {
      try {
        const data = await checkout.status(id, controller.signal)
        if (controller.signal.aborted) return
        setResult({ data, revision })
        if (data.checkout_state === 'paid' && !paid.current) {
          paid.current = true
          refreshCompany()
          refreshSubscription()
        } else if ((returned || revision > 0) && data.subscription_status === 'pending'
          && ['awaiting_payment', 'processing'].includes(data.checkout_state) && ++checks < 5) {
          timer = setTimeout(load, 2500)
        }
      } catch (failure) {
        if (!controller.signal.aborted) setResult({ error: paymentAiError(failure, 'checkout'), revision })
      }
    }
    void load()
    return () => {
      controller.abort()
      clearTimeout(timer)
    }
  }, [id, returned, revision, refreshCompany, refreshSubscription])

  async function start() {
    if (operation.current || !canStart) return
    const controller = new AbortController()
    operation.current = controller
    setError(null)
    setBusy(true)
    try {
      const session = await checkout.start(id, controller.signal)
      if (controller.signal.aborted) return
      const url = hostedSandboxCheckout(session?.checkout_url)
      if (!url || String(session?.subscription_id) !== String(id) || !Number.isSafeInteger(session?.payment_id) || session.payment_id <= 0) {
        throw { localMessage: 'Checkout returned an invalid sandbox link.' }
      }
      window.location.assign(url)
    } catch (failure) {
      if (!controller.signal.aborted) {
        setError(paymentAiError(failure, 'checkout'))
        refresh()
        operation.current = null
        setBusy(false)
      }
    }
  }

  const data = result?.data
  const checking = result?.revision !== revision
  const actionable = data?.subscription_status === 'pending' && record.status === 'pending'
    && companyStatus.data?.company_status === 'active' && !companyStatus.data?.operations_allowed && supportedPrice(record)
    && !['paid', 'refunded', 'partially_refunded'].includes(data.payment_status)
    && ['none', 'awaiting_payment', 'processing', 'closed', 'needs_review'].includes(data.checkout_state)
  const canStart = actionable && !checking && !busy && !(retryAt && clearedRetry !== retryAt)

  return <Card title="Stripe sandbox Checkout">
    <div className="company-card-body stack compact-gap">
      {returned && <p className="muted" role="status">{t(returned === 'cancelled'
        ? 'Checkout was closed. The status below comes from your account.'
        : 'You returned from Checkout. The status below comes from your account.')}</p>}
      {checking && <Loading compact />}
      <ActionError error={result?.error} />
      <ActionError error={error} />
      {data && <>
        <p role="status" className="checkout-state">{t(stateLabels[data.checkout_state] ?? 'Check payment status')}</p>
        <Details items={[
          ['Purchased price', <bdi>{currency(data.amount, data.currency)}</bdi>],
          ['Billing cycle', t(record.billing_cycle)],
          ['Payment status', data.payment_status && <Badge value={data.payment_status} />],
          ['Subscription status', <Badge value={data.subscription_status} />],
          ['Starts at', date(data.starts_at, true)], ['Expires at', date(data.expires_at, true)],
        ]} />
        {data.payment_id && <Link className="inline-link" to={'/company/payments/' + data.payment_id}>{t('View payment record')}</Link>}
      </>}
      {!supportedPrice(record) && <p className="muted">{t('Stripe Checkout is unavailable for these purchased terms. Contact your administrator about manual billing.')}</p>}
      <div className="page-actions">
        <Button variant="secondary" onClick={refresh} disabled={checking || busy}>{t('Refresh payment status')}</Button>
        {actionable && <Button busy={busy} disabled={!canStart} onClick={start}>{t(data.checkout_state === 'none' ? 'Open sandbox Checkout'
          : data.checkout_state === 'closed' ? 'Start a new Checkout attempt' : 'Resume or check Checkout')}</Button>}
      </div>
    </div>
  </Card>
}
