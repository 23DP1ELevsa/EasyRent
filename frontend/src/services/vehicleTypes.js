import { apiFetch } from './auth'

// These are category labels shared across the catalogue and listing forms.
// Availability, prices and bookings always use their own live endpoints.
let types
let expires = 0
let request

export async function fetchVehicleTypes () {
  if (Date.now() < expires) return types

  request ??= apiFetch('/api/transport/veidi')
    .then(async response => {
      if (!response.ok) throw new Error('Failed to load vehicle types')
      const data = await response.json()
      if (!Array.isArray(data)) throw new TypeError('Invalid vehicle types response')
      types = data
      expires = Date.now() + 60_000
      return types
    })
    .finally(() => {
      request = undefined
    })
  return request
}
