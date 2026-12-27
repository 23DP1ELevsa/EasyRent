import { apiFetch } from '@/services/auth'

export async function isRentalAssistantEnabled () {
  try {
    const response = await apiFetch('/api/rental-assistant/status', {
      auth: false,
      cache: 'no-store',
      credentials: 'omit',
      signal: AbortSignal.timeout(4000),
    })
    return response.ok && (await response.json())?.enabled === true
  } catch {
    return false
  }
}
