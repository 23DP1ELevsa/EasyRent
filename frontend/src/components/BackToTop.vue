<template>
  <v-btn
    v-if="visible && scrolled"
    :aria-label="t('ux.backToTop')"
    :class="['back-to-top', { 'back-to-top--page': !target }]"
    icon="mdi-arrow-up"
    size="44"
    :title="t('ux.backToTop')"
    variant="flat"
    @click="goToTop"
  />
</template>

<script setup>
  import { ref, watch } from 'vue'
  import { useLocale } from '@/stores/locale'

  const props = defineProps({
    target: { type: Object, default: null },
    visible: { type: Boolean, default: true },
  })
  const { t } = useLocale()
  const scrolled = ref(false)

  watch(() => props.target, (target, _, cleanup) => {
    const scroller = target ?? window
    const update = () => { scrolled.value = (target ? target.scrollTop : window.scrollY) > 480 }
    update()
    scroller.addEventListener('scroll', update, { passive: true })
    cleanup(() => scroller.removeEventListener('scroll', update))
  }, { immediate: true })

  function goToTop () {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    const start = props.target ?? document.querySelector('#page-start')
    const scroller = props.target ?? window
    start?.focus({ preventScroll: true })
    scroller.scrollTo({ top: 0, behavior: reduced ? 'instant' : 'smooth' })
  }
</script>

<style scoped>
.back-to-top { align-self: flex-end; width: 44px; height: 44px; flex: 0 0 44px; color: var(--er-text); background: var(--er-surface); border: 1px solid var(--er-stroke-strong); }
.back-to-top--page { position: fixed; z-index: 4; inset-inline-end: max(16px, env(safe-area-inset-right)); bottom: max(18px, calc(env(safe-area-inset-bottom) + 10px)); box-shadow: var(--er-shadow-md); }
:global(html:has(.v-snackbar--active) .back-to-top--page) { visibility: hidden; }
</style>
