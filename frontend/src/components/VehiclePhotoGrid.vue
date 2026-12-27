<template>
  <div ref="grid" class="photo-grid">
    <figure
      v-for="(photo, index) in photos"
      :key="photo.id ?? photo.url"
      :class="{ 'is-moving': drag?.from === index, 'is-target': drag?.from !== index && drag?.to === index }"
      :data-photo-index="index"
    >
      <slot :index="index" :photo="photo" />
      <v-btn
        v-if="sortable && photos.length > 1"
        :aria-disabled="disabled"
        :aria-label="t('vehiclePhotos.move', { current: index + 1, total: photos.length })"
        class="photo-grid__handle"
        icon="mdi-drag"
        size="small"
        type="button"
        variant="flat"
        @keydown="onKeydown($event, index)"
        @lostpointercapture="cancel"
        @pointercancel="cancel"
        @pointerdown="start($event, index)"
        @pointermove="move"
        @pointerup="finish"
      />
    </figure>
  </div>
</template>

<script setup>
  import { nextTick, onUnmounted, ref, watch } from 'vue'
  import { useLocale } from '@/stores/locale'

  const props = defineProps({
    photos: { type: Array, required: true },
    sortable: Boolean,
    disabled: Boolean,
  })
  const emit = defineEmits(['reorder'])
  const { t } = useLocale()
  const grid = ref(null)
  const drag = ref(null)
  let scrollFrame
  let keyboardPhoto = null

  watch([() => props.photos, () => props.disabled], async ([photos, disabled]) => {
    stopDrag()
    if (disabled || keyboardPhoto === null) return
    const index = photos.findIndex(photo => (photo.id ?? photo.url) === keyboardPhoto)
    keyboardPhoto = null
    await nextTick()
    grid.value?.querySelector(`[data-photo-index="${index}"] .photo-grid__handle`)?.focus({ preventScroll: true })
  })
  onUnmounted(stopDrag)

  function scrollContainer () {
    let element = grid.value.parentElement
    while (element) {
      if (element.scrollHeight > element.clientHeight && /^(auto|scroll)$/.test(getComputedStyle(element).overflowY)) return element
      element = element.parentElement
    }
    return document.scrollingElement
  }

  function start (event, from) {
    if (props.disabled || event.button !== 0 || drag.value) return
    event.currentTarget.setPointerCapture(event.pointerId)
    drag.value = { pointer: event.pointerId, from, to: from, x: event.clientX, y: event.clientY }
    const scroller = scrollContainer()
    if (scroller) scrollFrame = requestAnimationFrame(() => scrollWhileDragging(scroller))
  }

  function targetIndex (x, y) {
    const target = document.elementFromPoint(x, y)?.closest('[data-photo-index]')
    return target?.parentElement === grid.value ? Number(target.dataset.photoIndex) : null
  }

  function scrollWhileDragging (scroller) {
    if (!drag.value) return
    const { x, y } = drag.value
    const bounds = scroller === document.scrollingElement ? { top: 0, bottom: window.innerHeight } : scroller.getBoundingClientRect()
    const top = Math.max(0, bounds.top)
    const bottom = Math.min(window.innerHeight, bounds.bottom)
    const edge = Math.min(42, (bottom - top) / 3)
    const speed = y < top + edge ? -8 : (y > bottom - edge ? 8 : 0)
    if (speed) {
      scroller.scrollTop += speed
      drag.value.to = targetIndex(x, y)
    }
    scrollFrame = requestAnimationFrame(() => scrollWhileDragging(scroller))
  }

  function move (event) {
    if (drag.value?.pointer !== event.pointerId) return
    drag.value.x = event.clientX
    drag.value.y = event.clientY
    drag.value.to = targetIndex(event.clientX, event.clientY)
  }

  function finish (event) {
    if (drag.value?.pointer !== event.pointerId) return
    const { from } = drag.value
    const to = targetIndex(event.clientX, event.clientY)
    cancel(event)
    if (to !== null && to !== from) emit('reorder', from, to)
  }

  function cancel (event) {
    if (drag.value?.pointer === event.pointerId) stopDrag()
  }

  function stopDrag () {
    cancelAnimationFrame(scrollFrame)
    drag.value = null
  }

  function onKeydown (event, from) {
    const directions = { ArrowLeft: -1, ArrowUp: -1, ArrowRight: 1, ArrowDown: 1 }
    if (props.disabled || drag.value || !Object.hasOwn(directions, event.key)) return
    event.preventDefault()
    const to = from + directions[event.key]
    if (to >= 0 && to < props.photos.length) {
      keyboardPhoto = props.photos[from].id ?? props.photos[from].url
      emit('reorder', from, to)
    }
  }
</script>

<style scoped>
.photo-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; min-width: 0; }
figure { position: relative; min-width: 0; overflow: hidden; border: 1px solid var(--er-stroke); border-radius: 8px; }
figure.is-moving { opacity: .65; }
figure.is-target { outline: 2px solid var(--er-primary-strong); outline-offset: -2px; }
.photo-grid__handle { position: absolute; z-index: 2; top: 4px; inset-inline-end: 4px; width: 44px; height: 44px; background: var(--er-surface); color: var(--er-text); touch-action: none; user-select: none; cursor: grab; }
.photo-grid__handle:active { cursor: grabbing; }
.photo-grid__handle[aria-disabled="true"] { opacity: .6; cursor: default; }
</style>
