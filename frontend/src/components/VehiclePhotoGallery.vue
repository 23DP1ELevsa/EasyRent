<template>
  <v-dialog
    v-model="open"
    :aria-labelledby="titleId"
    class="photo-gallery-dialog"
    fullscreen
    no-click-animation
    persistent
    scroll-strategy="block"
    @after-enter="focusClose"
    @after-leave="restoreFocus"
    @keydown="onKeydown"
  >
    <v-card class="photo-gallery">
      <header class="gallery-header">
        <h2 :id="titleId">{{ alt || t('vehiclePhotos.title') }}</h2>
        <v-btn
          ref="closeButton"
          :aria-label="t('map.close')"
          icon="mdi-close"
          variant="text"
          @click="open = false"
        />
      </header>
      <div
        ref="viewport"
        class="gallery-viewport"
        :class="{ 'is-zoomed': scale > 1, 'is-panning': panning }"
        @load.capture="onImageLoad"
        @lostpointercapture="cancelPointer"
        @pointercancel="cancelPointer"
        @pointerdown="startPointer"
        @pointermove="movePointer"
        @pointerup="endPointer"
        @wheel.prevent="onWheel"
      >
        <VehiclePhoto
          v-if="activePhoto?.url || !loading"
          :alt="alt"
          contain
          eager
          :src="activePhoto?.url"
          :style="imageStyle"
        />
      </div>
      <div v-if="loading || error" class="gallery-status">
        <v-progress-linear v-if="loading" :aria-label="t('map.loading')" color="primary" indeterminate />
        <v-alert v-else density="compact" type="error" variant="tonal">{{ error }}</v-alert>
      </div>
      <footer class="gallery-actions">
        <v-btn
          :aria-label="t('vehiclePhotos.previous')"
          :disabled="photos.length < 2"
          icon="mdi-chevron-left"
          variant="text"
          @click="step(-1)"
        />
        <span aria-live="polite">{{ t('vehiclePhotos.position', { current: photos.length > 0 ? index + 1 : 0, total: photos.length }) }}</span>
        <v-btn
          :aria-label="t('vehiclePhotos.next')"
          :disabled="photos.length < 2"
          icon="mdi-chevron-right"
          variant="text"
          @click="step(1)"
        />
        <v-btn
          :aria-label="t('vehiclePhotos.zoomOut')"
          :disabled="scale <= 1"
          icon="mdi-magnify-minus-outline"
          variant="text"
          @click="zoom(scale / 1.5)"
        />
        <v-btn
          :aria-label="t('vehiclePhotos.zoomIn')"
          :disabled="!imageSize || scale >= MAX_ZOOM"
          icon="mdi-magnify-plus-outline"
          variant="text"
          @click="zoom(scale * 1.5)"
        />
      </footer>
    </v-card>
  </v-dialog>
</template>

<script setup>
  import { computed, ref, useId, watch } from 'vue'
  import VehiclePhoto from '@/components/VehiclePhoto.vue'
  import { useLocale } from '@/stores/locale'

  const MAX_ZOOM = 4
  const props = defineProps({
    photos: { type: Array, required: true },
    alt: { type: String, default: '' },
    error: { type: String, default: '' },
    loading: Boolean,
  })
  const open = defineModel({ type: Boolean, required: true })
  const index = defineModel('index', { type: Number, default: 0 })
  const { t } = useLocale()
  const titleId = useId()
  const closeButton = ref(null)
  const viewport = ref(null)
  const activePhoto = computed(() => props.photos[index.value])
  const imageSize = ref(null)
  const scale = ref(1)
  const offset = ref({ x: 0, y: 0 })
  const panning = ref(false)
  const imageStyle = computed(() => ({
    '--gallery-transform': `translate(${offset.value.x}px, ${offset.value.y}px) scale(${scale.value})`,
  }))
  const pointers = new Map()
  let swipeStart = null
  let returnFocus = null

  watch(open, visible => {
    if (visible) returnFocus = document.activeElement
  }, { immediate: true })
  watch([open, index, () => activePhoto.value?.url], () => {
    scale.value = 1
    offset.value = { x: 0, y: 0 }
    imageSize.value = null
    pointers.clear()
    swipeStart = null
    panning.value = false
  })
  watch(() => props.photos.length, length => {
    index.value = Math.max(0, Math.min(index.value, length - 1))
  })
  watch(viewport, (element, _, onCleanup) => {
    if (!element) return
    const observer = new ResizeObserver(() => position(offset.value.x, offset.value.y))
    observer.observe(element)
    onCleanup(() => observer.disconnect())
  })

  function focusClose () {
    closeButton.value?.$el.focus({ preventScroll: true })
  }

  function restoreFocus () {
    if (returnFocus?.isConnected) returnFocus.focus({ preventScroll: true })
  }

  function step (direction) {
    const count = props.photos.length
    if (count > 1) index.value = (index.value + direction + count) % count
  }

  function onKeydown (event) {
    const actions = {
      Escape: () => {
        open.value = false
      },
      ArrowLeft: () => step(-1),
      ArrowRight: () => step(1),
    }
    const action = actions[event.key]
    if (!Object.hasOwn(actions, event.key)) return
    event.preventDefault()
    event.stopPropagation()
    action()
  }

  function onImageLoad ({ target }) {
    if (target instanceof HTMLImageElement) imageSize.value = { width: target.naturalWidth, height: target.naturalHeight }
  }

  function position (x, y) {
    if (!imageSize.value || !viewport.value || scale.value <= 1) return
    const { clientWidth, clientHeight } = viewport.value
    const { width, height } = imageSize.value
    const fit = Math.min(clientWidth / width, clientHeight / height)
    const limitX = Math.max(0, (width * fit * scale.value - clientWidth) / 2)
    const limitY = Math.max(0, (height * fit * scale.value - clientHeight) / 2)
    offset.value = {
      x: Math.max(-limitX, Math.min(limitX, x)),
      y: Math.max(-limitY, Math.min(limitY, y)),
    }
  }

  function zoom (value, from, to = from) {
    if (!imageSize.value) return
    const next = Math.max(1, Math.min(MAX_ZOOM, value))
    const ratio = next / scale.value
    scale.value = next
    if (next === 1) {
      offset.value = { x: 0, y: 0 }
      return
    }
    const bounds = viewport.value.getBoundingClientRect()
    const center = { x: bounds.left + bounds.width / 2, y: bounds.top + bounds.height / 2 }
    from ||= center
    to ||= center
    position(to.x - center.x - (from.x - center.x - offset.value.x) * ratio,
             to.y - center.y - (from.y - center.y - offset.value.y) * ratio)
  }

  const point = event => ({ x: event.clientX, y: event.clientY })
  const distance = (a, b) => Math.hypot(a.x - b.x, a.y - b.y)
  const midpoint = (a, b) => ({ x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 })

  function startPointer (event) {
    if (event.button !== 0 || pointers.size >= 2) return
    const start = point(event)
    swipeStart = pointers.size === 0 && scale.value === 1 && event.pointerType !== 'mouse' ? start : null
    pointers.set(event.pointerId, start)
    panning.value = true
    event.currentTarget.setPointerCapture(event.pointerId)
  }

  function movePointer (event) {
    const previous = pointers.get(event.pointerId)
    if (!previous) return
    const current = point(event)
    pointers.set(event.pointerId, current)
    if (pointers.size === 2) {
      const other = [...pointers.entries()].find(([id]) => id !== event.pointerId)[1]
      zoom(scale.value * distance(current, other) / Math.max(1, distance(previous, other)),
           midpoint(previous, other), midpoint(current, other))
    } else if (scale.value > 1) {
      position(offset.value.x + current.x - previous.x, offset.value.y + current.y - previous.y)
    }
  }

  function endPointer (event) {
    const start = swipeStart
    if (!pointers.has(event.pointerId)) return
    cancelPointer(event)
    if (!start || scale.value > 1) return
    const { x, y } = point(event)
    const delta = x - start.x
    if (Math.abs(delta) > 45 && Math.abs(delta) > Math.abs(y - start.y)) step(delta > 0 ? -1 : 1)
  }

  function cancelPointer (event) {
    if (!pointers.delete(event.pointerId)) return
    swipeStart = null
    panning.value = pointers.size > 0
  }

  function onWheel (event) {
    const delta = event.deltaMode === 0 ? event.deltaY : event.deltaY * 16
    zoom(scale.value * Math.exp(-delta * 0.003), point(event))
  }
</script>

<style scoped>
.photo-gallery-dialog :deep(.v-overlay__content) { height: 100dvh; overflow: hidden; }
.photo-gallery-dialog :deep(.photo-gallery) { display: flex; flex-direction: column; height: 100%; overflow: hidden; overscroll-behavior: contain; background: var(--er-surface); color: var(--er-text); }
.gallery-header, .gallery-actions { flex: 0 0 auto; display: flex; align-items: center; gap: 4px; padding-inline: max(8px, env(safe-area-inset-left)) max(8px, env(safe-area-inset-right)); }
.gallery-header { justify-content: space-between; padding-top: env(safe-area-inset-top); }
.gallery-header h2 { min-width: 0; padding-inline-start: 8px; overflow-wrap: anywhere; font: 700 1rem/1.3 var(--er-display-font); }
.gallery-actions { justify-content: center; flex-wrap: wrap; padding-bottom: max(8px, env(safe-area-inset-bottom)); }
.gallery-actions span { min-width: 4ch; text-align: center; }
.gallery-viewport { flex: 1 1 0; min-height: 0; position: relative; overflow: hidden; touch-action: none; user-select: none; background: var(--er-bg-soft); --vehicle-photo-height: 100%; }
.gallery-viewport :deep(img) { transform: var(--gallery-transform); pointer-events: none; }
.gallery-viewport.is-zoomed { cursor: grab; }
.gallery-viewport.is-zoomed.is-panning { cursor: grabbing; }
.gallery-status { flex: 0 0 auto; }
</style>
