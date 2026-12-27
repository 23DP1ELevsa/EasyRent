<template>
  <div ref="frame" class="listing-photo">
    <button
      v-if="cover"
      ref="trigger"
      :aria-label="t('vehiclePhotos.open')"
      class="listing-photo__trigger"
      type="button"
      @click="openGallery"
    >
      <VehiclePhoto :alt="name" :eager="eager" :src="cover" />
      <span v-if="!compact" aria-hidden="true" class="listing-photo__open">
        <v-icon size="17">mdi-image-multiple-outline</v-icon>{{ vehicle.photos_count > 1 ? vehicle.photos_count : '' }}
      </span>
    </button>
    <VehiclePhoto v-else />
    <VehiclePhotoGallery
      v-if="cover && galleryMounted"
      v-model="open"
      v-model:index="index"
      :alt="name"
      :error="error || imageError"
      :loading="loading || imageLoading"
      :photos="displayPhotos"
      @after-leave="closeGallery"
    />
  </div>
</template>

<script setup>
  import { computed, ref, watch } from 'vue'
  import VehiclePhoto from '@/components/VehiclePhoto.vue'
  import { loadComponent } from '@/pwa/state'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { getVehicleImage } from '@/utils/vehicleVisuals'

  const VehiclePhotoGallery = loadComponent(() => import('@/components/VehiclePhotoGallery.vue'), () => {
    open.value = false
    closeGallery()
  })
  const props = defineProps({
    vehicle: { type: Object, required: true },
    previewPhotos: { type: Array, default: null },
    alt: { type: String, default: undefined },
    compact: Boolean,
    eager: Boolean,
  })
  const { t } = useLocale()
  const publicCover = computed(() => getVehicleImage(props.vehicle))
  const privatePath = computed(() => !props.previewPhotos && !publicCover.value ? props.vehicle.owner_photo_url : null)
  const privateCover = ref(null)
  const cover = computed(() => props.previewPhotos?.[0]?.url || publicCover.value || privateCover.value)
  const name = computed(() => props.alt ?? [props.vehicle.marka, props.vehicle.modelis].filter(Boolean).join(' '))
  const frame = ref(null)
  const nearViewport = ref(false)
  const trigger = ref(null)
  const galleryMounted = ref(false)
  const open = ref(false)
  const index = ref(0)
  const photos = ref([])
  const loading = ref(false)
  const error = ref('')
  const imageLoading = ref(false)
  const imageError = ref('')
  const privateImage = ref(null)
  const activePath = computed(() => open.value ? photos.value[index.value]?.path : null)
  const displayPhotos = computed(() => photos.value.map(photo => photo.path
    ? { ...photo, url: privateImage.value?.path === photo.path ? privateImage.value.url : null }
    : photo))

  watch([frame, privatePath], ([element, path], _, onCleanup) => {
    if (!element || !path || nearViewport.value) return
    const observer = new IntersectionObserver(entries => {
      if (entries.some(entry => entry.isIntersecting)) {
        nearViewport.value = true
        observer.disconnect()
      }
    }, { rootMargin: '200px' })
    observer.observe(element)
    onCleanup(() => observer.disconnect())
  })

  watch(() => (nearViewport.value || props.eager) && privatePath.value, (path, _, onCleanup) => {
    privateCover.value = null
    if (path) return loadPrivateImage(path, onCleanup, url => {
      privateCover.value = url
    })
  }, { immediate: true })

  watch(activePath, async (path, _, onCleanup) => {
    privateImage.value = null
    imageError.value = ''
    imageLoading.value = Boolean(path)
    if (!path) return
    await loadPrivateImage(path, onCleanup, url => {
      imageLoading.value = false
      privateImage.value = { path, url }
      if (!url) imageError.value = t('vehiclePhotos.loadFailed')
    })
  })

  async function loadPrivateImage (path, onCleanup, loaded) {
    const controller = new AbortController()
    let url = null
    onCleanup(() => {
      controller.abort()
      if (url) URL.revokeObjectURL(url)
    })
    try {
      const response = await apiFetch(path, { signal: controller.signal })
      if (response.ok) {
        const blob = await response.blob()
        if (!controller.signal.aborted) url = URL.createObjectURL(blob)
      }
    } catch {
      // The existing placeholder is shown if the image request fails.
    }
    if (!controller.signal.aborted) loaded(url)
  }

  function openGallery () {
    index.value = 0
    galleryMounted.value = true
    open.value = true
  }

  function closeGallery () {
    if (open.value) return
    galleryMounted.value = false
    trigger.value?.focus({ preventScroll: true })
  }

  watch([open, cover, () => props.vehicle.transportlidzeklis_id, () => props.vehicle.photos_count, () => props.previewPhotos], async ([visible, url, vehicleId, count, preview], _, onCleanup) => {
    photos.value = preview?.length ? preview : (url ? [{ url }] : [])
    index.value = 0
    error.value = ''
    loading.value = false
    if (!visible || !url || !vehicleId || count === 1 || preview) return
    const controller = new AbortController()
    onCleanup(() => controller.abort())
    loading.value = true
    try {
      const ownerPath = privatePath.value
      const owner = Boolean(ownerPath)
      const path = `/api/transport/${vehicleId}/${owner ? 'photos' : 'public-photos'}`
      const response = await apiFetch(path, { auth: owner, signal: controller.signal })
      if (!response.ok) throw new Error('Failed to load the vehicle gallery')
      const list = await response.json()
      const coverId = ownerPath?.split('?')[0].split('/').at(-1)
      const gallery = owner
        ? list.map(({ foto_id }) => String(foto_id) === coverId
          ? { url }
          : { path: path + '/' + foto_id })
        : list
      if (!controller.signal.aborted) photos.value = gallery
    } catch {
      if (!controller.signal.aborted) error.value = t('vehiclePhotos.loadFailed')
    } finally {
      if (!controller.signal.aborted) loading.value = false
    }
  })
</script>

<style scoped>
.listing-photo { display: block; width: 100%; min-width: 0; overflow: hidden; }
.listing-photo__trigger { display: block; position: relative; width: 100%; cursor: zoom-in; }
.listing-photo__trigger:focus-visible { outline: 2px solid var(--er-primary-strong); outline-offset: -2px; }
.listing-photo__open { position: absolute; bottom: 12px; left: 12px; display: flex; align-items: center; gap: 5px; padding: 5px 8px; border-radius: 8px; color: var(--er-text); background: var(--er-surface); font-size: .75rem; }
</style>
