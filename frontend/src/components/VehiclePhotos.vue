<template>
  <section class="vehicle-photos">
    <h3>{{ t('vehiclePhotos.title') }}</h3>
    <v-progress-linear v-if="saving && uploadProgress === null" :aria-label="t('map.loading')" color="primary" indeterminate />
    <div v-if="uploadProgress !== null" role="status">
      <p class="photo-hint">{{ t(uploadProgress < 100 ? 'vehiclePhotos.uploading' : 'vehiclePhotos.savingUpload', { percent: uploadProgress }) }}</p>
      <v-progress-linear :aria-label="t('vehiclePhotos.uploadLabel')" color="primary" :indeterminate="uploadProgress === 100" :model-value="uploadProgress" />
    </div>
    <v-alert v-if="error" density="compact" type="error" variant="tonal">
      {{ error }}
      <v-btn v-if="loadFailed" :disabled="loading" variant="text" @click="load()">{{ t('map.retry') }}</v-btn>
    </v-alert>
    <ContentSkeleton v-if="loading && !photos.length && !saving" class="photos-skeleton" :count="2" kind="image" />
    <VehiclePhoto v-else-if="!loading && !loadFailed && photos.length === 0" class="vehicle-photos__empty" />
    <template v-else>
      <p v-if="!admin && photos.length > 1" class="photo-hint">{{ t('vehiclePhotos.reorderHint') }}</p>
      <VehiclePhotoGrid :disabled="busy" :photos="photos" :sortable="!admin" @reorder="reorder">
        <template #default="{ photo, index }">
          <v-chip
            v-if="index === 0"
            class="main-photo"
            :class="{ 'main-photo--sortable': !admin && photos.length > 1 }"
            color="primary"
            prepend-icon="mdi-star"
            size="small"
            :title="t('vehiclePhotos.main')"
            variant="tonal"
          ><span>{{ t('vehiclePhotos.main') }}</span></v-chip>
          <button :aria-label="t('vehiclePhotos.open')" class="photo-preview" type="button" @click="view(index)">
            <VehiclePhoto :src="photo.url" />
          </button>
          <div v-if="!admin" class="photo-actions">
            <v-btn
              v-if="index > 0"
              :aria-label="t('vehiclePhotos.setMain')"
              :disabled="busy"
              icon="mdi-star-outline"
              size="small"
              variant="text"
              @click="makePrimary(photo.id)"
            />
            <v-btn
              :aria-label="t('vehiclePhotos.replace')"
              :disabled="busy"
              icon="mdi-image-edit-outline"
              size="small"
              variant="text"
              @click="startReplacement(photo.id)"
            />
            <v-btn
              :aria-label="t('vehiclePhotos.remove')"
              :disabled="busy || (!draft && photos.length <= 1)"
              icon="mdi-delete-outline"
              size="small"
              variant="text"
              @click="pendingDelete = photo.id"
            />
          </div>
        </template>
      </VehiclePhotoGrid>
    </template>
    <p v-if="!admin && !draft && photos.length === 1" class="photo-hint">{{ t('vehiclePhotos.lastPhoto') }}</p>
    <div v-if="!admin && replacementId !== null" class="photo-form">
      <h4>{{ t('vehiclePhotos.replace') }}</h4>
      <VehiclePhotoPicker v-model="replacement" v-model:processing="processingReplacement" :disabled="saving" :limit="1" />
      <div class="photo-actions">
        <v-btn :disabled="saving || processingReplacement" size="small" variant="text" @click="cancelReplacement">{{ t('map.cancel') }}</v-btn>
        <v-btn
          color="primary"
          :disabled="busy || replacement.length === 0"
          :loading="saving"
          size="small"
          @click="replace"
        >{{ t('vehiclePhotos.replace') }}</v-btn>
      </div>
    </div>
    <div v-else-if="!admin && !loading && photos.length < MAX_VEHICLE_PHOTOS" class="photo-form">
      <VehiclePhotoPicker v-model="files" v-model:processing="processingFiles" :disabled="saving" :limit="MAX_VEHICLE_PHOTOS - photos.length" />
      <v-btn
        color="primary"
        :disabled="busy || files.length === 0"
        :loading="saving"
        size="small"
        @click="upload"
      >{{ t('vehiclePhotos.add') }}</v-btn>
    </div>
    <VehiclePhotoGallery v-model="galleryOpen" v-model:index="galleryIndex" :photos="photos" />
    <v-dialog max-width="380" :model-value="pendingDelete !== null" :persistent="saving" @update:model-value="value => { if (!value) pendingDelete = null }">
      <v-card :title="t('vehiclePhotos.remove')">
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="saving" variant="text" @click="pendingDelete = null">{{ t('map.cancel') }}</v-btn>
          <v-btn color="error" :loading="saving" @click="remove">{{ t('map.delete') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </section>
</template>

<script setup>
  import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
  import VehiclePhoto from '@/components/VehiclePhoto.vue'
  import VehiclePhotoGrid from '@/components/VehiclePhotoGrid.vue'
  import ContentSkeleton from './ContentSkeleton.vue'
  import { useUnsavedChanges } from './useUnsavedChanges'
  import VehiclePhotoPicker from '@/components/VehiclePhotoPicker.vue'
  import { loadComponent } from '@/pwa/state'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { MAX_VEHICLE_PHOTOS } from '@/utils/vehiclePhotoUpload'

  const props = defineProps({ vehicleId: { type: [Number, String], required: true }, admin: Boolean, draft: Boolean })
  const emit = defineEmits(['changed', 'loaded', 'busy'])
  const { t } = useLocale()
  const photos = ref([])
  const files = ref([])
  const replacement = ref([])
  const replacementId = ref(null)
  const loading = ref(true)
  const loadFailed = ref(false)
  const saving = ref(false)
  const uploadProgress = ref(null)
  const processingFiles = ref(false)
  const processingReplacement = ref(false)
  const error = ref('')
  const dirty = computed(() => Boolean(files.value.length || replacement.value.length))
  const confirmDiscard = useUnsavedChanges(() => dirty.value)
  defineExpose({ dirty, confirmDiscard })
  const pendingDelete = ref(null)
  const galleryOpen = ref(false)
  const galleryIndex = ref(0)
  const VehiclePhotoGallery = loadComponent(() => import('@/components/VehiclePhotoGallery.vue'), () => {
    galleryOpen.value = false
  })
  const busy = computed(() => loading.value || saving.value || processingFiles.value || processingReplacement.value)
  watch(busy, value => emit('busy', value))
  const endpoint = props.admin ? `/api/admin/vehicles/${props.vehicleId}/photos` : `/api/transport/${props.vehicleId}/photos`
  const controller = new AbortController()

  onMounted(load)
  onUnmounted(() => {
    controller.abort()
    releaseImages()
  })

  function releaseImages () {
    for (const { url } of photos.value) {
      if (url) URL.revokeObjectURL(url)
    }
  }

  async function checked (url, options, fallback) {
    const response = await apiFetch(url, { ...options, signal: controller.signal }).catch(() => {
      throw new Error(t(fallback))
    })
    if (!response.ok) {
      const result = await response.json().catch(() => null)
      throw new Error(response.status < 500 && result?.message ? result.message : t(fallback))
    }
    return response
  }

  async function load () {
    loading.value = true
    loadFailed.value = false
    error.value = ''
    try {
      const list = await (await checked(endpoint, {}, 'vehiclePhotos.loadFailed')).json()
      const images = await Promise.all(list.map(async ({ foto_id: id }) => {
        const blob = await checked(`${endpoint}/${id}`, {}, 'vehiclePhotos.loadFailed')
          .then(response => response.blob())
          .catch(() => null)
        return { id, blob }
      }))
      if (controller.signal.aborted) return
      releaseImages()
      photos.value = images.map(({ id, blob }) => ({ id, url: blob ? URL.createObjectURL(blob) : null }))
      emit('loaded', photos.value)
      if (images.some(image => !image.blob)) {
        loadFailed.value = true
        error.value = t('vehiclePhotos.loadFailed')
      }
    } catch (error_) {
      if (!controller.signal.aborted) {
        loadFailed.value = true
        error.value = error_ instanceof TypeError ? t('vehiclePhotos.loadFailed') : error_.message
      }
    } finally {
      loading.value = false
    }
  }

  function view (index) {
    galleryIndex.value = index
    galleryOpen.value = true
  }

  async function startReplacement (id) {
    if (replacementId.value === id || (replacement.value.length && !await confirmDiscard())) return
    replacement.value = []
    replacementId.value = id
  }

  async function cancelReplacement () {
    if (replacement.value.length && !await confirmDiscard()) return
    replacement.value = []
    replacementId.value = null
  }

  async function change (url, options, onSaved, reload = true) {
    if (busy.value) return
    saving.value = true
    error.value = ''
    if (options.body instanceof FormData) {
      uploadProgress.value = 0
      options = { ...options, onUploadProgress: percent => {
        uploadProgress.value = percent
      } }
    }
    try {
      await checked(url, options, 'vehiclePhotos.saveFailed')
      if (controller.signal.aborted) return
      onSaved?.()
      emit('changed')
      if (reload) await load()
    } catch (error_) {
      if (!controller.signal.aborted) error.value = error_ instanceof TypeError ? t('vehiclePhotos.saveFailed') : error_.message
    } finally {
      saving.value = false
      uploadProgress.value = null
    }
  }

  function upload () {
    if (files.value.length === 0) return
    const body = new FormData()
    for (const file of files.value) body.append('photos[]', file)
    return change(endpoint, { method: 'POST', body }, () => {
      files.value = []
    })
  }

  function replace () {
    if (replacement.value.length === 0 || replacementId.value === null) return
    const body = new FormData()
    body.append('photo', replacement.value[0])
    return change(`${endpoint}/${replacementId.value}`, { method: 'POST', body }, () => {
      replacement.value = []
      replacementId.value = null
    })
  }

  function makePrimary (id) {
    return change(`${endpoint}/${id}/primary`, { method: 'PATCH' })
  }

  function reorder (from, to) {
    const ordered = [...photos.value]
    ordered.splice(to, 0, ordered.splice(from, 1)[0])
    return change(`${endpoint}/order`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ photo_ids: ordered.map(photo => photo.id) }),
    }, () => {
      photos.value = ordered
      emit('loaded', photos.value)
    }, false)
  }

  async function remove () {
    if (pendingDelete.value === null) return
    await change(`${endpoint}/${pendingDelete.value}`, { method: 'DELETE' })
    pendingDelete.value = null
  }
</script>

<style scoped>
.photos-skeleton { --er-skeleton-tracks: repeat(2, minmax(0, 1fr)); --er-skeleton-gap: 8px; }
.vehicle-photos { margin-top: 16px; display: grid; gap: 10px; min-width: 0; }
.vehicle-photos h3 { font: 700 1rem/1.3 var(--er-display-font); }
.vehicle-photos__empty { --vehicle-photo-height: 100px; border-radius: 8px; }
.main-photo { position: absolute; left: 4px; top: 4px; z-index: 1; background: var(--er-surface); }
.main-photo--sortable { max-width: calc(100% - 56px); }
.main-photo span { overflow: hidden; text-overflow: ellipsis; }
.photo-preview { display: block; width: 100%; cursor: zoom-in; }
.photo-preview:focus-visible { outline: 2px solid var(--er-primary-strong); outline-offset: -2px; }
.photo-form { display: grid; grid-template-columns: minmax(0, 1fr); gap: 8px; justify-items: start; }
.photo-form > .photo-picker { width: 100%; }
.photo-hint { color: var(--er-text-muted); font-size: .78rem; }
.photo-actions { display: flex; flex-wrap: wrap; justify-content: center; }
@media (pointer: coarse) {
  .photo-actions :deep(.v-btn) { min-width: 44px; min-height: 44px; }
}
</style>
