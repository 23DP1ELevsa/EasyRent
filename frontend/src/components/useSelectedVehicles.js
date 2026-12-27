import { computed, ref, shallowRef, watch } from 'vue'
import { apiFetch } from '@/services/auth'

export function useSelectedVehicles (open, ids, { period = ref(null), onLoaded } = {}) {
  const result = shallowRef(new Map())
  const loading = ref(false)
  const failed = ref(false)
  const attempts = ref(0)
  const vehicles = computed(() => ids.value.map(id => result.value.get(id)).filter(Boolean))

  watch([open, ids, period, attempts], async ([visible, requested, dates], previous, cleanup) => {
    loading.value = false
    failed.value = false
    if (!visible || requested.length === 0 || dates !== previous?.[2]) {
      result.value = new Map()
    }
    if (!visible || requested.length === 0) {
      return
    }

    const controller = new AbortController()
    const { signal } = controller
    cleanup(() => controller.abort())
    const query = new URLSearchParams()
    for (const id of requested) {
      query.append('ids[]', id)
    }
    if (dates) {
      query.set('start', dates[0])
      query.set('end', dates[1])
    }

    loading.value = true
    try {
      const response = await apiFetch('/api/transport/selection?' + query, { signal, cache: 'no-store' })
      if (!response.ok) {
        throw new Error('Vehicle selection request failed')
      }
      const list = await response.json()
      if (signal.aborted) {
        return
      }
      result.value = new Map(list.map(vehicle => [vehicle.transportlidzeklis_id, vehicle]))
      onLoaded?.(requested, result.value)
    } catch {
      if (!signal.aborted) {
        result.value = new Map()
        failed.value = true
      }
    } finally {
      if (!signal.aborted) {
        loading.value = false
      }
    }
  }, { immediate: true })

  return { vehicles, loading, failed, retry: () => attempts.value++ }
}
