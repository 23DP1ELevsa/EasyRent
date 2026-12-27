import { onMounted, onUnmounted, ref } from 'vue'
import { apiFetch } from '@/services/auth'

export function useAdminContentList (resource, apply) {
  const loading = ref(true)
  const loadError = ref(false)
  let request

  async function load () {
    request?.abort()
    const controller = new AbortController()
    request = controller
    loading.value = true
    loadError.value = false
    try {
      const response = await apiFetch(`/api/admin/${resource}`, { cache: 'no-store', signal: controller.signal })
      if (!response.ok) {
        throw new Error('Content request failed')
      }
      const data = await response.json()
      if (!controller.signal.aborted) {
        apply(data)
      }
    } catch {
      if (!controller.signal.aborted) {
        loadError.value = true
      }
    } finally {
      if (!controller.signal.aborted) {
        loading.value = false
      }
    }
  }

  onMounted(load)
  onUnmounted(() => request?.abort())
  return { loading, loadError, load }
}
