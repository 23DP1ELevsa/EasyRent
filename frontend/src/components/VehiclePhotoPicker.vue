<template>
  <div class="photo-picker">
    <div
      class="photo-picker__drop"
      :class="{ 'is-dragging': dragging }"
      @dragenter.prevent
      @dragleave.self="dragging = false"
      @dragover.prevent="dragging = !unavailable"
      @drop.prevent="onDrop"
    >
      <div class="photo-picker__drop-hint">{{ t('vehiclePhotos.drop') }}</div>
      <div class="photo-picker__buttons">
        <v-btn
          :disabled="unavailable"
          prepend-icon="mdi-image-plus-outline"
          type="button"
          variant="tonal"
          @click="fileInput.click()"
        >
          {{ t(limit === 1 ? 'vehiclePhotos.chooseSingle' : 'vehiclePhotos.choose') }}
        </v-btn>
        <v-btn
          :aria-label="t('vehiclePhotos.camera')"
          class="photo-picker__camera"
          :disabled="unavailable"
          icon="mdi-camera-outline"
          type="button"
          variant="tonal"
          @click="cameraInput.click()"
        />
      </div>
      <input
        ref="fileInput"
        :accept="VEHICLE_PHOTO_ACCEPT"
        hidden
        :multiple="limit > 1"
        type="file"
        @change="onInput"
      >
      <input
        ref="cameraInput"
        accept="image/*"
        capture="environment"
        hidden
        type="file"
        @change="onInput"
      >
    </div>
    <div v-if="processing" role="status">
      <p class="photo-picker__hint">{{ t('vehiclePhotos.processingItem', progress) }}</p>
      <v-progress-linear :aria-label="t('vehiclePhotos.processing')" color="primary" indeterminate />
    </div>
    <p v-else-if="limit > 1" class="photo-picker__hint">{{ t('vehiclePhotos.selected', { current: files.length, total: limit }) }}</p>
    <v-alert v-if="error" density="compact" type="error" variant="tonal">{{ error }}</v-alert>
    <p v-if="previews.length > 1" class="photo-picker__hint">{{ t(selectPrimary ? 'vehiclePhotos.reorderHint' : 'vehiclePhotos.dragHint') }}</p>
    <VehiclePhotoGrid
      v-if="previews.length > 0"
      :disabled="disabled || processing"
      :photos="previews"
      sortable
      @reorder="reorder"
    >
      <template #default="{ photo, index }">
        <button :aria-label="t('vehiclePhotos.open')" class="photo-picker__preview" type="button" @click="view(index)">
          <VehiclePhoto :alt="photo.file.name" :src="photo.url" />
        </button>
        <div class="photo-picker__buttons">
          <v-btn
            v-if="selectPrimary"
            :aria-label="t(index === primary ? 'vehiclePhotos.main' : 'vehiclePhotos.setMain')"
            :aria-pressed="index === primary"
            :color="index === primary ? 'primary' : undefined"
            :disabled="disabled || processing"
            :icon="index === primary ? 'mdi-star' : 'mdi-star-outline'"
            size="small"
            type="button"
            variant="text"
            @click="reorder(index, 0)"
          />
          <v-btn
            :aria-label="t('vehiclePhotos.remove')"
            :disabled="disabled || processing"
            icon="mdi-close"
            size="small"
            type="button"
            variant="text"
            @click="remove(index)"
          />
        </div>
      </template>
    </VehiclePhotoGrid>
    <VehiclePhotoGallery v-if="previews.length > 0" v-model="galleryOpen" v-model:index="galleryIndex" :photos="previews" />
  </div>
</template>

<script setup>
  import { computed, onUnmounted, ref, watch } from 'vue'
  import VehiclePhoto from '@/components/VehiclePhoto.vue'
  import VehiclePhotoGrid from '@/components/VehiclePhotoGrid.vue'
  import { loadComponent } from '@/pwa/state'
  import { useLocale } from '@/stores/locale'
  import { MAX_VEHICLE_PHOTOS, prepareVehiclePhoto, VEHICLE_PHOTO_ACCEPT } from '@/utils/vehiclePhotoUpload'

  const props = defineProps({
    limit: { type: Number, default: MAX_VEHICLE_PHOTOS },
    selectPrimary: Boolean,
    disabled: Boolean,
  })
  const files = defineModel({ type: Array, required: true })
  const primary = defineModel('primary', { type: Number, default: 0 })
  const processing = defineModel('processing', { type: Boolean, default: false })
  const { t } = useLocale()
  const fileInput = ref(null)
  const cameraInput = ref(null)
  const dragging = ref(false)
  const error = ref('')
  const previews = ref([])
  const progress = ref({ current: 0, total: 0 })
  const galleryOpen = ref(false)
  const galleryIndex = ref(0)
  const VehiclePhotoGallery = loadComponent(() => import('@/components/VehiclePhotoGallery.vue'), () => {
    galleryOpen.value = false
  })
  const unavailable = computed(() => props.disabled || processing.value || files.value.length >= props.limit)
  let disposed = false

  watch(files, list => {
    const previous = new Map(previews.value.map(photo => [photo.file, photo]))
    previews.value = list.map(file => previous.get(file) || { file, url: URL.createObjectURL(file) })
    for (const { file, url } of previous.values()) {
      if (!list.includes(file)) URL.revokeObjectURL(url)
    }
    if (list.length === 0) error.value = ''
  }, { immediate: true })

  onUnmounted(() => {
    disposed = true
    processing.value = false
    for (const { url } of previews.value) URL.revokeObjectURL(url)
  })

  function onInput (event) {
    const list = Array.from(event.target.files)
    event.target.value = ''
    void add(list)
  }

  function onDrop (event) {
    dragging.value = false
    void add(Array.from(event.dataTransfer.files))
  }

  function view (index) {
    galleryIndex.value = index
    galleryOpen.value = true
  }

  function reorder (from, to) {
    if (from === to) return
    const ordered = [...files.value]
    ordered.splice(to, 0, ordered.splice(from, 1)[0])
    files.value = ordered
    primary.value = 0
  }

  async function add (list) {
    if (list.length === 0 || props.disabled || processing.value) return
    if (list.length + files.value.length > props.limit) {
      error.value = t(props.limit === 1 ? 'vehiclePhotos.chooseOne' : 'vehiclePhotos.limit')
      return
    }

    processing.value = true
    progress.value = { current: 0, total: list.length }
    error.value = ''
    const prepared = []
    let failure = ''
    try {
      for (const file of list) {
        progress.value.current += 1
        try {
          prepared.push(await prepareVehiclePhoto(file))
        } catch (error) {
          failure = t(error.message === 'tooLarge' ? 'vehiclePhotos.tooLarge' : 'vehiclePhotos.invalid')
        }
        if (disposed) return
      }
      if (prepared.length > 0) files.value = [...files.value, ...prepared]
      error.value = failure
    } finally {
      if (!disposed) processing.value = false
    }
  }

  function remove (index) {
    files.value = files.value.filter((_, position) => position !== index)
    if (index < primary.value) primary.value -= 1
    else if (index === primary.value) primary.value = 0
  }
</script>

<style scoped>
.photo-picker { display: grid; grid-template-columns: minmax(0, 1fr); gap: 8px; min-width: 0; }
.photo-picker__drop { display: grid; gap: 8px; justify-items: center; padding: 12px; border: 1px dashed var(--er-stroke); border-radius: 12px; color: var(--er-text-muted); text-align: center; font-size: .8rem; }
.photo-picker__drop.is-dragging { border-color: var(--er-primary-strong); background: var(--er-primary-soft); }
.photo-picker__buttons { display: flex; align-items: center; flex-wrap: wrap; justify-content: center; gap: 4px; }
.photo-picker__preview { display: block; width: 100%; cursor: zoom-in; }
.photo-picker__preview:focus-visible { outline: 2px solid var(--er-primary-strong); outline-offset: -2px; }
.photo-picker__hint { color: var(--er-text-muted); font-size: .78rem; }
.photo-picker__camera { display: none; }
@media (pointer: coarse) {
  .photo-picker__camera { display: inline-flex; }
  .photo-picker__drop-hint { display: none; }
  .photo-picker__buttons :deep(.v-btn) { min-width: 44px; min-height: 44px; }
  .photo-picker__buttons :deep(.v-btn__content) { white-space: normal; }
}
</style>
