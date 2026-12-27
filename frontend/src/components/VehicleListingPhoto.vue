<template>
  <button
    v-if="cover"
    ref="trigger"
    :aria-label="t('vehiclePhotos.open')"
    class="listing-photo"
    type="button"
    @click="openGallery"
  >
    <VehiclePhoto :alt="name" :src="cover" />
    <span aria-hidden="true" class="listing-photo__open">
      <v-icon size="17">mdi-image-multiple-outline</v-icon>{{ vehicle.photos_count > 1 ? vehicle.photos_count : '' }}
    </span>
  </button>
  <VehiclePhoto v-else />
  <VehiclePhotoGallery
    v-if="cover && galleryMounted"
    v-model="open"
    v-model:index="index"
    :alt="name"
    :error="error"
    :loading="loading"
    :photos="photos"
    @after-leave="closeGallery"
  />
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
  })
  const { t } = useLocale()
  const publicCover = computed(() => getVehicleImage(props.vehicle))
  const privatePath = computed(() => !props.previewPhotos && !publicCover.value ? props.vehicle.owner_photo_url : null)
  const privateCover = ref(null)
  const cover = computed(() => props.previewPhotos?.[0]?.url || publicCover.value || privateCover.value)
  const name = computed(() => `${props.vehicle.marka} ${props.vehicle.modelis}`)
  const trigger = ref(null)
  const galleryMounted = ref(false)
  const open = ref(false)
  const index = ref(0)
  const photos = ref([])
  const loading = ref(false)
  const error = ref('')

  watch(privatePath, async (path, _, onCleanup) => {
    privateCover.value = null
    if (!path) return
    const controller = new AbortController()
    let url
    onCleanup(() => {
      controller.abort()
      if (url) URL.revokeObjectURL(url)
    })
    try {
      const response = await apiFetch(path, { signal: controller.signal })
      if (!response.ok) return
      const blob = await response.blob()
      if (!controller.signal.aborted) {
        url = URL.createObjectURL(blob)
        privateCover.value = url
      }
    } catch {
      // The listing keeps its photo placeholder if the cover cannot be loaded.
    }
  }, { immediate: true })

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

  watch([open, cover, () => props.vehicle.photos_count, () => props.previewPhotos], async ([visible, url, count, preview], _, onCleanup) => {
    photos.value = preview?.length ? preview : (url ? [{ url }] : [])
    index.value = 0
    error.value = ''
    loading.value = false
    if (!visible || !url || count < 2 || preview) return
    const controller = new AbortController()
    const galleryUrls = []
    onCleanup(() => {
      controller.abort()
      for (const entry of galleryUrls) URL.revokeObjectURL(entry)
    })
    loading.value = true
    try {
      const owner = !!privatePath.value
      const path = `/api/transport/${props.vehicle.transportlidzeklis_id}/${owner ? 'photos' : 'public-photos'}`
      const response = await apiFetch(path, { auth: owner, signal: controller.signal })
      if (!response.ok) throw new Error('Failed to load the vehicle gallery')
      const list = await response.json()
      const gallery = owner
        ? await Promise.all(list.map(async ({ foto_id }, index) => {
          if (index === 0) return { url }
          const image = await apiFetch(path + '/' + foto_id, { signal: controller.signal })
          if (!image.ok) throw new Error('Failed to load a vehicle photo')
          const blob = await image.blob()
          if (controller.signal.aborted) return null
          const entry = URL.createObjectURL(blob)
          galleryUrls.push(entry)
          return { url: entry }
        }))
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
.listing-photo { display: block; position: relative; width: 100%; cursor: zoom-in; }
.listing-photo:focus-visible { outline: 2px solid var(--er-primary-strong); outline-offset: -2px; }
.listing-photo__open { position: absolute; bottom: 12px; left: 12px; display: flex; align-items: center; gap: 5px; padding: 5px 8px; border-radius: 8px; color: var(--er-text); background: var(--er-surface); font-size: .75rem; }
</style>
