<template>
  <section class="booking-documents">
    <h3><v-icon icon="mdi-file-document-outline" size="20" /> {{ t('documents.title') }}</h3>
    <p v-if="!agreement">{{ t(waiting ? 'documents.waiting' : 'documents.missing') }}</p>
    <div v-else class="document-row">
      <div>
        <strong>{{ t('documents.contract') }}</strong>
        <p>{{ agreement.numurs }} · {{ actTime(agreement.izveides_datums || agreement.datums) }} · v{{ agreement.versija }}</p>
        <p class="document-state">
          <template v-if="!paid">{{ t(inactive ? 'documents.inactive' : 'documents.draft') }} · </template>
          {{ t(signing ? 'signing.original' : 'documents.unsigned') }}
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
          @click="download()"
        >
          {{ t('documents.download') }} · {{ language.toUpperCase() }}
        </v-btn>
      </div>
    </div>
    <DocumentSigning
      v-if="signing"
      :key="signingPath + inactive"
      ref="signatures"
      :agreement="agreement"
      :downloading="downloading"
      :path="signingPath"
      @available="canReview = $event"
      @download="download(true)"
      @review="openOriginal"
      @state="signed = Boolean($event.role && $event.status === 'completed')"
    />
    <template v-if="signing && signed && !inactive && !booking.no_show_reported_at">
      <HandoverPanel
        :key="booking.rezervacija_id"
        :booking="booking"
        :initial-open="target === 'handover'"
        @handed="handed = true"
        @sync="emit('sync')"
      />
      <HandoverPanel
        v-if="handed"
        :key="'return-' + booking.rezervacija_id"
        :booking="booking"
        :initial-open="target === 'return'"
        returning
        @sync="emit('sync')"
      />
    </template>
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
          <template v-else-if="content">
            <p v-if="signing && language !== 'lv'" class="translation">
              {{ t('signing.translation') }} · {{ agreement.numurs }} · v{{ agreement.versija }}
              <v-btn color="primary" variant="text" @click="openOriginal">{{ t('documents.original') }} · LV</v-btn>
            </p>
            <ContractPreview :content="content" />
            <div v-if="signing && review && canReview && language === 'lv'" class="consent">
              <small>{{ t('signing.original') }} · {{ agreement.numurs }} · v{{ agreement.versija }}</small>
              <code>SHA-256 · {{ review.sha256 }}</code>
              <v-checkbox v-model="agreed" color="primary" hide-details :label="t('signing.consent')" />
              <v-btn
                class="sign-document"
                color="primary"
                :disabled="!agreed"
                prepend-icon="mdi-draw-pen"
                @click="choose"
              >
                {{ t('signing.sign') }}
              </v-btn>
              <small>{{ t('signing.demo') }}</small>
            </div>
          </template>
        </v-card-text>
        <v-card-actions>
          <v-btn
            class="contract-pdf"
            color="primary"
            :disabled="!content"
            :loading="downloading"
            prepend-icon="mdi-file-pdf-box"
            variant="flat"
            @click="download()"
          >
            {{ t('documents.download') }} · {{ language.toUpperCase() }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </section>
</template>

<script setup>
  import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
  import { useDisplay } from 'vuetify'
  import { loadComponent } from '@/pwa/state'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import ContractPreview from './ContractPreview.vue'
  import DocumentSigning from './DocumentSigning.vue'
  import { actTime } from './handover/return'

  const HandoverPanel = loadComponent(() => import('./handover/HandoverPanel.vue'))

  const props = defineProps({ booking: { type: Object, required: true }, provider: Boolean, target: String })
  const { t, supportedLanguages } = useLocale()
  const { notifyError } = useNotifications()
  const { xs } = useDisplay()
  const agreement = computed(() => props.booking.ligums)
  const paid = computed(() => props.booking.apmaksas_statuss === 'apmaksata')
  const waiting = computed(() => props.provider && !paid.value)
  const inactive = computed(() => ['cancelled', 'expired'].includes(props.booking.reservation_status)
    || (props.booking.claim?.kind === 'cancellation' && props.booking.claim.statuss !== 'completed')
    || props.booking.cancelled_at || props.booking.expired_at)
  const language = ref('lv')
  const base = computed(() => '/api/rezervacijas/' + props.booking.rezervacija_id + '/ligums/')
  const path = computed(() => base.value + language.value)
  const signingPath = computed(() => base.value + 'paraksti')
  const signing = computed(() => paid.value && agreement.value?.signing)
  const signatures = ref(null)
  const emit = defineEmits(['sync'])
  const signed = ref(false)
  const handed = ref(false)
  const canReview = ref(false)
  const review = ref(null)
  const agreed = ref(false)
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

  function openOriginal () {
    language.value = 'lv'
    open.value = true
  }

  onMounted(() => {
    if (props.target === 'contract' && agreement.value) openOriginal()
  })

  function choose () {
    if (!agreed.value || !canReview.value || !review.value || language.value !== 'lv') return
    signatures.value.choose(review.value)
    open.value = false
  }

  watch([signingPath, signing, inactive], () => {
    handed.value = false
    signed.value = false
    canReview.value = false
    open.value = false
  })

  watch([open, path, retry], async ([active, url], _, cleanup) => {
    content.value = null
    review.value = null
    agreed.value = false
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
      if (!controller.signal.aborted) {
        content.value = data.document
        review.value = data.review
      }
    } catch {
      if (!controller.signal.aborted) error.value = failure(response)
    } finally {
      if (!controller.signal.aborted) loading.value = false
    }
  })

  async function download (final = false) {
    if (downloading.value) return
    downloading.value = true
    const filename = agreement.value.numurs + '-' + (final ? 'lv-demo' : language.value) + '.pdf'
    let response
    try {
      response = await apiFetch((final ? signingPath.value : path.value) + '/pdf', { cache: 'no-store', signal: downloads.signal })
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
.consent, .translation { display: grid; gap: .6rem; padding: 14px; background: var(--er-bg-soft); border-radius: var(--er-radius-md); overflow-wrap: anywhere; }
.consent { margin-top: 24px; }
.translation { margin-bottom: 20px; }
.consent code { font-size: .75rem; }
.consent :deep(.v-label) { font-size: .92rem; opacity: 1; }
.consent .v-btn, .translation .v-btn { min-height: 40px; height: auto; padding: 10px 12px; }
.consent :deep(.v-btn__content), .translation :deep(.v-btn__content) { white-space: normal; }
.document-dialog .v-card-actions { justify-content: center; border-top: 1px solid var(--er-stroke); padding-bottom: max(10px, env(safe-area-inset-bottom)); }
.document-row .v-btn, .document-dialog .contract-pdf { max-width: 100%; height: auto; min-height: 38px; padding: 8px 10px; }
.document-row :deep(.v-btn__content), .contract-pdf :deep(.v-btn__content) { white-space: normal; }
@media (max-width: 599px) {
  .document-tools { padding-top: max(10px, env(safe-area-inset-top)); }
  .document-buttons .contract-view, .document-buttons .contract-pdf { flex: 1 1 auto; }
}
</style>
