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
      <v-btn :disabled="!online" variant="text" @click="refresh">
        {{ t(loadFailure ? 'pwa.reload' : 'pwa.update') }}
      </v-btn>
      <v-btn :aria-label="t('pwa.dismiss')" icon="mdi-close" variant="text" @click="dismissed = notice" />
    </template>
  </v-snackbar>
</template>

<script setup>
  import { computed, onMounted, onUnmounted, ref, shallowRef } from 'vue'
  import { loadFailure, waitingWorker } from '@/pwa/state'
  import { useLocale } from '@/stores/locale'

  const { t } = useLocale()
  const dismissed = shallowRef(null)
  const current = computed(() => loadFailure.value || waitingWorker.value)
  const notice = computed(() => current.value === dismissed.value ? null : current.value)
  const online = ref(navigator.onLine)
  const message = computed(() => {
    if (!online.value) return t('pwa.offline')
    return t(loadFailure.value ? 'pwa.loadFailed' : 'pwa.updateAvailable')
  })

  function syncOnline () {
    online.value = navigator.onLine
  }

  function refresh () {
    if (!navigator.onLine || !window.confirm(t('pwa.confirmReload'))) return
    waitingWorker.value?.postMessage({ type: 'SKIP_WAITING' })
    if (loadFailure.value?.path && loadFailure.value.path !== location.pathname + location.search + location.hash) {
      location.assign(loadFailure.value.path)
    } else {
      location.reload()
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
