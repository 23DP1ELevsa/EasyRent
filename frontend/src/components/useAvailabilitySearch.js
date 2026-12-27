import { onMounted, onUnmounted, ref, shallowRef, watch } from 'vue'
import { apiFetch } from '@/services/auth'
import { localFields } from '@/utils/calendar'
import { isVehicleAvailable } from '@/utils/rentalPricing'

export function useAvailabilitySearch (reloadCatalog, provider = ref(null)) {
  const period = ref(null)
  const eligible = shallowRef(null)
  const busy = ref(false)
  const failed = ref(false)
  let request

  async function refresh (reset = false) {
    request?.abort()
    if (reset) {
      eligible.value = null
      failed.value = false
    }
    if (!period.value) {
      busy.value = false
      return
    }
    const [start, end] = period.value
    const query = new URLSearchParams({ view: 'availability', start, end })
    if (provider.value) {
      query.set('sniedzejs_id', provider.value)
    }

    const controller = new AbortController()
    request = controller
    busy.value = !eligible.value || failed.value
    try {
      const response = await apiFetch('/api/transport?' + query, { signal: controller.signal, cache: 'no-store' })
      if (!response.ok) {
        throw new Error('Availability request failed')
      }
      const ids = await response.json()
      if (!controller.signal.aborted) {
        eligible.value = new Set(ids)
        failed.value = false
      }
    } catch {
      if (!controller.signal.aborted) {
        eligible.value = null
        failed.value = true
      }
    } finally {
      if (request === controller && !controller.signal.aborted) {
        request = null
        busy.value = false
      }
    }
  }

  function contains (vehicle) {
    return !period.value || eligible.value?.has(vehicle.transportlidzeklis_id) === true
  }

  function isAvailable (vehicle) {
    return period.value ? contains(vehicle) : isVehicleAvailable(vehicle)
  }

  function fields () {
    return period.value?.map(value => localFields(value))
  }

  function reload () {
    void reloadCatalog({ quiet: true })
    void refresh()
  }

  function refreshVisible () {
    if (!document.hidden) {
      reload()
    }
  }

  watch([period, provider], () => refresh(true), { flush: 'sync' })
  let timer
  onMounted(() => {
    timer = setInterval(refreshVisible, 30_000)
    document.addEventListener('visibilitychange', refreshVisible)
  })
  onUnmounted(() => {
    clearInterval(timer)
    request?.abort()
    document.removeEventListener('visibilitychange', refreshVisible)
  })

  return { period, eligible, busy, failed, refresh, contains, isAvailable, fields, reload }
}
