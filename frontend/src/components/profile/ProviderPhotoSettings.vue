<template>
  <section class="surface account-panel provider-photo">
    <ProviderAvatar :size="64" :src="photoUrl" />
    <div>
      <h2>{{ t('trust.photo') }}</h2>
      <p class="text-body-2">{{ t('trust.photoHint') }}</p>
    </div>
    <v-file-input
      v-model="file"
      accept="image/jpeg,image/png,image/webp"
      :disabled="loading || saving"
      :label="t('trust.photo')"
      show-size
      variant="outlined"
    />
    <v-alert v-if="error" type="error" variant="tonal">
      {{ error }}
      <v-btn v-if="loadFailed" variant="text" @click="load">{{ t('map.retry') }}</v-btn>
    </v-alert>
    <div class="d-flex flex-wrap ga-2">
      <v-btn
        color="primary"
        :disabled="!file || loading"
        :loading="saving"
        variant="tonal"
        @click="save(false)"
      >
        {{ t('trust.savePhoto') }}
      </v-btn>
      <v-btn v-if="photoUrl" :disabled="saving || loading" variant="text" @click="save(true)">
        {{ t('trust.removePhoto') }}
      </v-btn>
      <v-btn :to="buildCompanyRoute(providerId)" variant="text">{{ t('trust.profile') }}</v-btn>
    </div>
  </section>
</template>

<script setup>
  import { onBeforeUnmount, onMounted, ref } from 'vue'
  import ProviderAvatar from '@/components/ProviderAvatar.vue'
  import { useUnsavedChanges } from '@/components/useUnsavedChanges'
  import { buildCompanyRoute } from '@/router/paths'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'

  const props = defineProps({ providerId: { type: Number, required: true } })
  const { t } = useLocale()
  const photoUrl = ref(null)
  const file = ref(null)
  const loading = ref(true)
  const saving = ref(false)
  const error = ref('')
  const loadFailed = ref(false)
  const controller = new AbortController()
  useUnsavedChanges(() => Boolean(file.value))

  async function load () {
    loading.value = true
    error.value = ''
    loadFailed.value = false
    try {
      const response = await apiFetch(`/api/providers/${props.providerId}`, { signal: controller.signal, cache: 'no-store' })
      if (!response.ok) throw new Error('Provider photo request failed')
      photoUrl.value = (await response.json()).photo_url
    } catch {
      if (!controller.signal.aborted) {
        loadFailed.value = true
        error.value = t('trust.profileError')
      }
    } finally {
      loading.value = false
    }
  }

  async function save (remove) {
    if (saving.value || (!remove && !file.value)) return
    saving.value = true
    error.value = ''
    try {
      const body = new FormData()
      if (!remove) body.append('photo', file.value)
      const response = await apiFetch('/api/profile/provider-photo', remove ? { method: 'DELETE' } : { method: 'POST', body })
      const result = response.status === 204 ? null : await response.json()
      if (!response.ok) {
        error.value = result?.errors?.photo?.[0] || result?.message || t('trust.photoError')
        return
      }
      photoUrl.value = remove ? null : `${result.photo_url}?v=${Date.now()}`
      file.value = null
      loadFailed.value = false
    } catch {
      error.value = t('trust.photoError')
    } finally {
      saving.value = false
    }
  }

  onMounted(load)
  onBeforeUnmount(() => controller.abort())
</script>

<style scoped>
.provider-photo { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: 12px; }
.provider-photo .v-input, .provider-photo .v-alert, .provider-photo > div:last-child { grid-column: 1 / -1; }
.provider-photo p { color: var(--er-text-muted); }
</style>
