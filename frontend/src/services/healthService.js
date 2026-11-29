import api from './api'

export async function getHealthStatus() {
  const response = await api.get('/api/health')

  return response.data
}
