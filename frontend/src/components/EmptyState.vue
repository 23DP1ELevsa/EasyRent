<template>
  <div class="empty-state" role="status">
    <v-icon aria-hidden="true" color="primary" :icon="icon" size="32" />
    <p class="empty-state__title">{{ title }}</p>
    <p v-if="description" class="empty-state__description">{{ description }}</p>
    <div v-if="$slots.default" class="empty-state__actions"><slot /></div>
  </div>
</template>

<script setup>
  defineProps({
    title: { type: String, required: true },
    icon: { type: String, default: 'mdi-inbox-outline' },
    description: { type: String, default: '' },
  })
</script>

<style scoped>
.empty-state { display: grid; justify-items: center; gap: 8px; padding: clamp(20px, 4vw, 36px) 16px; text-align: center; background: var(--er-surface); border: 1px dashed var(--er-stroke-strong); border-radius: var(--er-radius-lg); }
.empty-state__title { font-weight: 750; color: var(--er-text); }
.empty-state__description { max-width: 48ch; font-size: .9rem; color: var(--er-text-muted); }
.empty-state__actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin-top: 6px; }
.empty-state__actions :deep(.v-btn) { height: auto; min-height: 44px; max-width: 100%; padding-block: 8px; }
.empty-state__actions :deep(.v-btn__content) { white-space: normal; }
</style>
