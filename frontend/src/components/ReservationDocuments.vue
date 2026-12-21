<template>
  <section class="booking-documents">
    <h3><v-icon icon="mdi-file-document-outline" size="20" /> {{ t('documents.title') }}</h3>
    <p v-if="!agreement">{{ t(waiting ? 'documents.waiting' : 'documents.missing') }}</p>
    <div v-else class="document-row">
      <div>
        <strong>{{ t('documents.contract') }}</strong>
        <p>{{ agreement.numurs }} · {{ agreement.datums }} · v{{ agreement.versija }}</p>
        <p class="document-state">
          <template v-if="!paid">{{ t(inactive ? 'documents.inactive' : 'documents.draft') }} · </template>
          {{ t('documents.unsigned') }}
        </p>
      </div>
      <div class="document-buttons">
        <v-btn
          class="contract-view"
          color="primary"
          prepend-icon="mdi-eye-outline"
          variant="tonal"
          @click="open = true"
        >
          {{ t('documents.view') }}
        </v-btn>
        <v-btn
          class="contract-pdf"
          color="primary"
          :loading="downloading"
          prepend-icon="mdi-file-pdf-box"
          variant="text"
          @click="download"
        >
          {{ t('documents.download') }} · {{ language.toUpperCase() }}
        </v-btn>
      </div>
    </div>
    <slot name="additional-documents" />
    <v-dialog
      v-if="agreement"
      v-model="open"
      :aria-label="t('documents.contract')"
      :fullscreen="xs"
      max-width="800"
      scrollable
    >
      <v-card class="document-dialog">
        <div class="document-tools">
          <div class="document-buttons">
            <v-btn-toggle
              v-model="language"
              :aria-label="t('documents.language')"
              color="primary"
              density="compact"
              mandatory
              variant="outlined"
            >
              <v-btn v-for="lang in supportedLanguages" :key="lang.code" :aria-label="lang.nativeName" :value="lang.code">{{ lang.code.toUpperCase() }}</v-btn>
            </v-btn-toggle>
            <small>{{ t(language === 'lv' ? 'documents.original' : 'documents.translation') }}</small>
          </div>
          <v-btn :aria-label="t('map.close')" icon="mdi-close" variant="text" @click="open = false" />
        </div>
        <v-card-text :key="language" class="document-body">
          <v-progress-linear v-if="loading" color="primary" indeterminate />
          <v-alert v-else-if="error" role="alert" type="error" variant="tonal">
            {{ t(error) }}
            <v-btn variant="text" @click="retry++">{{ t('rental.retry') }}</v-btn>
          </v-alert>
          <ContractPreview v-else-if="content" :content="content" />
        </v-card-text>
        <v-card-actions>
          <v-btn
            class="contract-pdf"
            color="primary"
            :disabled="!content"
            :loading="downloading"
            prepend-icon="mdi-file-pdf-box"
            variant="flat"
            @click="download"
          >
            {{ t('documents.download') }} · {{ language.toUpperCase() }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </section>
</template>

<script setup>
  import { computed, onBeforeUnmount, ref, watch } from 'vue'
  import { useDisplay } from 'vuetify'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import ContractPreview from './ContractPreview.vue'

  const props = defineProps({ booking: { type: Object, required: true }, provider: Boolean })
  const { t, supportedLanguages } = useLocale()
  const { notifyError } = useNotifications()
  const { xs } = useDisplay()
  const agreement = computed(() => props.booking.ligums)
  const paid = computed(() => props.booking.apmaksas_statuss === 'apmaksata')
  const waiting = computed(() => props.provider && !paid.value)
  const inactive = computed(() => ['cancelled', 'expired'].includes(props.booking.reservation_status)
    || props.booking.cancelled_at || props.booking.expired_at)
  const language = ref('lv')
  const path = computed(() => '/api/rezervacijas/' + props.booking.rezervacija_id + '/ligums/' + language.value)
  const open = ref(false)
  const content = ref(null)
  const loading = ref(false)
  const error = ref('')
  const retry = ref(0)
  const downloading = ref(false)
  const downloads = new AbortController()

  function failure (response) {
    return response?.status === 409 ? 'documents.integrity' : 'documents.unavailable'
  }

  watch([open, path, retry], async ([active, url], _, cleanup) => {
    content.value = null
    error.value = ''
    if (!active) return
    const controller = new AbortController()
    cleanup(() => controller.abort())
    loading.value = true
    let response
    try {
      response = await apiFetch(url, { cache: 'no-store', signal: controller.signal })
      if (!response.ok) throw new Error('Agreement unavailable')
      const data = await response.json()
      if (!data.document?.sections) throw new Error('Invalid agreement')
      if (!controller.signal.aborted) content.value = data.document
    } catch {
      if (!controller.signal.aborted) error.value = failure(response)
    } finally {
      if (!controller.signal.aborted) loading.value = false
    }
  })

  async function download () {
    if (downloading.value) return
    downloading.value = true
    const filename = agreement.value.numurs + '-' + language.value + '.pdf'
    let response
    try {
      response = await apiFetch(path.value + '/pdf', { cache: 'no-store', signal: downloads.signal })
      if (!response.ok || !response.headers.get('Content-Type')?.startsWith('application/pdf')) throw new Error('PDF unavailable')
      const url = URL.createObjectURL(await response.blob())
      const link = document.createElement('a')
      link.href = url
      link.download = filename
      link.click()
      setTimeout(() => URL.revokeObjectURL(url), 30_000)
    } catch {
      if (!downloads.signal.aborted) notifyError(t(failure(response)))
    } finally {
      downloading.value = false
    }
  }
  onBeforeUnmount(() => downloads.abort())
</script>

<style scoped>
.booking-documents { min-width: 0; overflow-wrap: anywhere; padding: 14px; border: 1px solid var(--er-stroke); border-radius: var(--er-radius-md); color: var(--er-text); }
h3 { display: flex; align-items: center; gap: 6px; margin-bottom: 8px; font-size: 1rem; }
h3 i, .document-state { color: var(--er-primary-strong); }
p, small { color: var(--er-text-muted); font-size: .82rem; }
.document-state { font-weight: 700; }
.document-row, .document-tools, .document-buttons { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.document-row, .document-tools { justify-content: space-between; }
.document-row { font-size: .9rem; }
.document-tools { flex-wrap: nowrap; padding: 10px 14px; border-bottom: 1px solid var(--er-stroke); }
.document-tools .v-btn { min-width: 46px; }
.document-dialog .document-body { padding: clamp(16px, 4vw, 36px); }
.document-dialog .v-card-actions { justify-content: center; border-top: 1px solid var(--er-stroke); padding-bottom: max(10px, env(safe-area-inset-bottom)); }
.document-row .v-btn, .document-dialog .contract-pdf { max-width: 100%; height: auto; min-height: 38px; padding: 8px 10px; }
.document-row :deep(.v-btn__content), .contract-pdf :deep(.v-btn__content) { white-space: normal; }
@media (max-width: 599px) {
  .document-tools { padding-top: max(10px, env(safe-area-inset-top)); }
  .document-buttons .contract-view, .document-buttons .contract-pdf { flex: 1 1 auto; }
}
</style>
