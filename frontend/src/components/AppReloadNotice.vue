<template>
  <v-snackbar
    v-if="notice"
    location="bottom end"
    :model-value="true"
    :timeout="-1"
    @update:model-value="dismissed = notice"
  >
    <span role="status">{{ message }}</span>
    <template #actions>
      <v-btn :disabled="!online" :loading="refreshing" variant="text" @click="refresh">
        {{ t(loadFailure ? 'pwa.reload' : 'pwa.update') }}
      </v-btn>
      <v-btn :aria-label="t('pwa.dismiss')" icon="mdi-close" variant="text" @click="dismissed = notice" />
    </template>
  </v-snackbar>
</template>

<script setup>
  import { computed, onMounted, onUnmounted, ref, shallowRef } from 'vue'
  import { activateWaitingWorker } from '@/pwa/activate'
  import { loadFailure, waitingWorker } from '@/pwa/state'
  import { useLocale } from '@/stores/locale'

  const { t } = useLocale()
  const dismissed = shallowRef(null)
  const current = computed(() => loadFailure.value || waitingWorker.value)
  const notice = computed(() => current.value === dismissed.value ? null : current.value)
  const online = ref(navigator.onLine)
  const refreshing = ref(false)
  const failedWorker = shallowRef(null)
  const message = computed(() => {
    if (!online.value) return t('pwa.offline')
    if (waitingWorker.value && failedWorker.value === waitingWorker.value) return t('pwa.updateFailed')
    return t(loadFailure.value ? 'pwa.loadFailed' : 'pwa.updateAvailable')
  })

  function syncOnline () {
    online.value = navigator.onLine
  }

  async function refresh () {
    if (refreshing.value || !navigator.onLine || !window.confirm(t('pwa.confirmReload'))) return
    const worker = waitingWorker.value
    const path = loadFailure.value?.path
    refreshing.value = true
    failedWorker.value = null
    try {
      if (worker && !await activateWaitingWorker(worker)) {
        failedWorker.value = worker
        return
      }
      if (!navigator.onLine) return
      if (path && path !== location.pathname + location.search + location.hash) {
        location.assign(path)
      } else {
        location.reload()
      }
    } finally {
      refreshing.value = false
    }
  }

  onMounted(() => {
    window.addEventListener('online', syncOnline)
    window.addEventListener('offline', syncOnline)
  })
  onUnmounted(() => {
    window.removeEventListener('online', syncOnline)
    window.removeEventListener('offline', syncOnline)
  })
</script>
