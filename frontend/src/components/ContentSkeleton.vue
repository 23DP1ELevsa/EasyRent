<template>
  <div :aria-label="label || t('app.loading')" class="content-skeleton" :class="'content-skeleton--' + kind" role="status">
    <v-skeleton-loader
      v-for="index in count"
      :key="index"
      aria-hidden="true"
      class="content-skeleton__item"
      :type="types[kind]"
    />
  </div>
</template>

<script setup>
  import { useLocale } from '@/stores/locale'

  defineProps({
    kind: { type: String, default: 'row' },
    count: { type: Number, default: 3 },
    label: { type: String, default: '' },
  })
  const { t } = useLocale()
  const types = {
    image: 'image',
    vehicle: 'image, heading, text, text, actions',
    row: 'list-item-avatar-two-line',
    form: 'heading, text, text, actions',
    card: 'article',
  }
</script>

<style scoped>
.content-skeleton { display: grid; gap: var(--er-skeleton-gap, 10px); }
.content-skeleton--image, .content-skeleton--vehicle { grid-template-columns: var(--er-skeleton-tracks, repeat(var(--er-skeleton-columns, 1), minmax(0, 1fr))); }
.content-skeleton__item { min-width: 0; border: 1px solid var(--er-stroke); border-radius: var(--er-radius-md); background: var(--er-surface); }
.content-skeleton--vehicle .content-skeleton__item { border-radius: var(--er-radius-lg); overflow: hidden; }
.content-skeleton :deep(.v-skeleton-loader__image) { height: var(--er-skeleton-image-height, auto); aspect-ratio: var(--er-skeleton-image-ratio, 4 / 3); }
.content-skeleton--form :deep(.v-skeleton-loader__text) { height: 34px; }
@media (prefers-reduced-motion: reduce) { .content-skeleton :deep(.v-skeleton-loader__bone::after) { animation: none; } }
</style>
