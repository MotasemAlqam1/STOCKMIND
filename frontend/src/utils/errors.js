const conflicts = {
  company_transition_invalid: 'The company cannot make this status transition.',
  company_inactive: 'An active company is required.',
  subscription_pending_exists: 'The company already has a pending subscription.',
  subscription_activation_invalid: 'Only an unactivated manual subscription can be activated.',
  subscription_overlap: 'The company already has a current or scheduled active subscription.',
  subscription_snapshot_invalid: 'The subscription pricing snapshot requires review.',
  subscription_payment_conflict: 'Existing payment records require financial review.',
  subscription_cancellation_invalid: 'The subscription cannot be cancelled.',
  subscription_renewal_invalid: 'Only an expired subscription can be renewed.',
  employee_limit_reached: 'The purchased employee limit has been reached.',
  employee_limit_unavailable: 'The purchased employee limit requires review.',
  employee_inactive: 'Activate this employee before attempting this action.',
  warehouse_inactive: 'New assignments require an active warehouse.',
}

export function normalizeError(error) {
  if (error?.localMessage) return { message: error.localMessage, fields: {} }
  const status = error?.response?.status
  const body = error?.response?.data
  const retry = error?.response?.headers?.['retry-after']
  const seconds = /^\d+$/.test(retry ?? '') ? Number(retry) : Math.ceil((Date.parse(retry) - Date.now()) / 1000)
  const messages = {
    401: 'Your session has ended. Sign in again.',
    403: {
      password_change_required: 'Change your temporary password to continue.',
      company_inactive: 'An active company is required.',
      subscription_inactive: 'A valid active subscription is required.',
    }[body?.code] ?? 'You do not have access to this action.',
    404: 'The requested record was not found.',
    409: conflicts[body?.code] ?? 'The record has changed. Review it before trying again.',
    419: 'The security token expired. Review your session and submit the action again.',
    422: 'Check the highlighted fields.',
    429: 'Too many requests. Try again shortly.',
  }
  return {
    status, code: body?.code, message: messages[status] ?? (status ? 'The server could not complete the request.' : 'The server could not be reached.'),
    fields: status === 422 ? body?.errors ?? {} : {},
    retryAt: status === 429 && seconds > 0 ? Date.now() + seconds * 1000 : null,
  }
}
