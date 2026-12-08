import axios from 'axios'

const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL,

  withCredentials: true,

  withXSRFToken: true,

  headers: {
    Accept: 'application/json',
  },
})

api.interceptors.response.use(response => response, async error => {
  const path = error.config?.url
  const status = error.response?.status
  const code = error.response?.data?.code
  if (axios.isCancel(error)) throw error
  if (status === 401 && path !== '/login' && path !== '/api/auth/me') {
    window.dispatchEvent(new Event('stockmind:unauthenticated'))
  }
  if (status === 419 && !['get', 'head', 'options'].includes(error.config?.method)) {
    // Refresh the token for the next explicit submission. The failed write is never replayed.
    await api.get('/sanctum/csrf-cookie').catch(() => {})
    window.dispatchEvent(new Event('stockmind:verify-session'))
  }
  if (status === 403 && path?.startsWith('/api/company/') && path !== '/api/company/account-status'
    && ['password_change_required', 'company_inactive', 'subscription_inactive'].includes(code)) {
    window.dispatchEvent(new CustomEvent('stockmind:company-restricted', { detail: code }))
  }
  throw error
})

export default api
