<template>
  <v-dialog
    :aria-label="title"
    class="rental-dialog"
    :class="{ 'rental-dialog--fullscreen': isMobile }"
    :fullscreen="isMobile"
    :model-value="modelValue"
    scrollable
    transition="dialog-transition"
    :width="width"
    @after-leave="restoreFocus"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card class="rental-panel-card">
      <header class="rental-panel-header">
        <h2>{{ title }}</h2>
        <v-btn :aria-label="t('map.closePanel')" icon="mdi-close" variant="text" @click="$emit('update:modelValue', false)" />
      </header>
      <div class="rental-panel-body"><slot /></div>
      <footer v-if="$slots.footer" class="rental-panel-footer"><slot name="footer" /></footer>
    </v-card>
  </v-dialog>
</template>

<script setup>
  import { watch } from 'vue'
  import { useLocale } from '@/stores/locale'

  const props = defineProps({
    modelValue: Boolean,
    title: { type: String, required: true },
    isMobile: Boolean,
    width: { type: [String, Number], default: 420 },
    returnFocus: { type: String, default: '' },
  })
  defineEmits(['update:modelValue'])
  const { t } = useLocale()
  let previousFocus
  watch(() => props.modelValue, open => {
    if (open) previousFocus = document.activeElement
  })
  function restoreFocus () {
    const target = props.returnFocus ? document.querySelector(props.returnFocus) : previousFocus
    target?.focus({ preventScroll: true })
  }
</script>

<style scoped>
.rental-dialog--fullscreen :deep(.v-overlay__content) { position: absolute; inset: 0 0 0 auto; margin: 0 !important; max-height: 100% !important; max-width: 100% !important; height: 100%; }
.rental-dialog:not(.rental-dialog--fullscreen) :deep(.v-overlay__content) { max-height: min(880px, 92dvh); }
.rental-dialog:not(.rental-dialog--fullscreen) :deep(.v-overlay__scrim) { opacity: .48; }
.rental-dialog :deep(.rental-panel-card) { display: flex; flex-direction: column; max-height: 100%; overflow: hidden !important; }
.rental-dialog--fullscreen :deep(.rental-panel-card) { height: 100%;  }
.rental-panel-header { display: flex; align-items: center; justify-content: space-between; flex: 0 0 auto; gap: 12px; padding: 18px 20px; border-bottom: 1px solid var(--er-stroke); }
.rental-panel-header h2 { font-size: 1.45rem; line-height: 1.2; font-weight: 800; }
.rental-panel-header .v-btn { flex: none; width: 44px; height: 44px; }
.rental-panel-body { min-height: 0; flex: 1 1 auto; overflow-y: auto; overscroll-behavior: contain; padding: 24px 20px; scroll-padding-block: 24px; }
.rental-panel-footer { display: flex; flex-shrink: 0; gap: 12px; padding: 16px 20px calc(16px + env(safe-area-inset-bottom)); border-top: 1px solid var(--er-stroke); background: var(--er-surface); }
.rental-panel-footer :deep(.v-btn) { min-height: 46px; height: auto; min-width: 0; padding: 8px 12px; border-radius: 999px; line-height: 1.3; }
.rental-panel-footer :deep(.v-btn:first-child) { max-width: 45%; }
.rental-panel-footer :deep(.v-btn:last-child) { flex: 1; }
.rental-panel-footer :deep(.v-btn__content) { white-space: normal; }
.rental-dialog.rental-dialog--fullscreen :deep(.v-overlay__content) { inset: var(--rental-dialog-top, 0) 0 auto; height: var(--rental-dialog-height, 100dvh); }
.rental-dialog.rental-dialog--fullscreen :deep(.rental-panel-card) { border-radius: 0 !important; }
.rental-dialog--fullscreen .rental-panel-header { padding-block-start: max(8px, env(safe-area-inset-top)); padding-block-end: 8px; }
.rental-dialog--fullscreen .rental-panel-header,
.rental-dialog--fullscreen .rental-panel-body,
.rental-dialog--fullscreen .rental-panel-footer { padding-inline: max(16px, env(safe-area-inset-left)) max(16px, env(safe-area-inset-right)); }
.rental-dialog--fullscreen .rental-panel-footer { gap: 6px; padding-block: 10px max(10px, env(safe-area-inset-bottom)); }
@media (prefers-reduced-motion: reduce) { .rental-dialog :deep(*) { transition-duration: .01ms !important; animation-duration: .01ms !important; } }
</style>
