import api from './api'

export async function initializeCsrf() {
  await api.get('/sanctum/csrf-cookie')
}