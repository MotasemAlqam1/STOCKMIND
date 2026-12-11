import api from './api'
import { normalizeError } from '../utils/errors'

const checkoutPath = id => '/api/company/subscriptions/' + encodeURIComponent(id) + '/checkout'
const aiPath = '/api/company/ai/'
const getPage = (path, cursor, signal) => api.get(aiPath + path, { signal, params: cursor ? { cursor } : {} })
  .then(response => response.data)

export const checkout = {
  status: (id, signal) => api.get(checkoutPath(id), { signal, timeout: 12000 }).then(response => response.data.data),
  start: (id, signal) => api.post(checkoutPath(id), {}, { signal, timeout: 32000 }).then(response => response.data.data),
}

export const assistant = {
  list: (cursor, signal) => getPage('conversations', cursor, signal),
  history: ([key, cursor], signal) => getPage('conversations/' + encodeURIComponent(key), cursor, signal),
  send: (payload, signal) => api.post(aiPath + 'messages', payload, { signal, timeout: 28000 }).then(response => response.data.data),
}

const messages = {
  stripe_unavailable: 'Stripe Checkout is currently unavailable. Manual billing is still available.',
  checkout_reconciliation_required: 'This Checkout attempt needs review before a new payment can be started.',
  checkout_already_paid: 'A payment has already been recorded. Refresh payment status.',
  checkout_in_progress: 'Payment is awaiting verification. Refresh payment status.',
  checkout_subscription_ineligible: 'This subscription cannot use Stripe Checkout.',
  ai_unavailable: 'The assistant is currently unavailable. Check conversations before sending again.',
  ai_timeout: 'The assistant timed out. Check conversations before sending again.',
  ai_busy: 'An assistant request is already in progress. Wait before sending again.',
  ai_conversation_scope_conflict: 'Start a new conversation for a different topic or record.',
}

export function paymentAiError(error, area) {
  const result = normalizeError(error)
  const message = messages[result.code] ?? (area === 'ai' && ({
    feature_unavailable: 'The purchased plan or your permissions do not include this assistant request.',
  })[result.code])
  if (message && typeof message === 'string') return { ...result, message }
  if (area === 'ai' && (!result.status || result.status >= 500)) {
    return { ...result, message: 'The answer could not be confirmed. Check conversations before sending again.' }
  }
  if (area === 'checkout' && (!result.status || result.status >= 500)) {
    return { ...result, message: 'Checkout could not be confirmed. Check payment status before trying again.' }
  }
  return result
}

export function hostedSandboxCheckout(value) {
  try {
    const url = new URL(value)
    return url.origin === 'https://checkout.stripe.com' && !url.username && !url.password
      && /^\/(?:c|g)\/pay\/cs_test_[A-Za-z0-9]+$/.test(url.pathname) ? url.href : null
  } catch {
    return null
  }
}
