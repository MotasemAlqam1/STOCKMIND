import api from './api'

export async function initializeCsrf() {
  await api.get('/sanctum/csrf-cookie')
}

export async function currentUser(signal) {
  return (await api.get('/api/auth/me', { signal })).data.data
}

export async function loginAccount({ email, password }) {
  await initializeCsrf()
  await api.post('/login', { email, password })
  return currentUser()
}

export async function logoutAccount() {
  await api.post('/logout')
}

export async function registerCompany(payload) {
  await initializeCsrf()
  await api.post('/api/auth/register-company', payload)
}

export async function changeTenantPassword(payload) {
  await api.patch('/api/auth/password', payload)
}
