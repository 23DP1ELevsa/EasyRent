<template>
  <div :aria-label="t('map.viewMode')" class="map-view-switch" :class="{ 'is-compact': compact }" role="group">
    <button
      v-for="view in compact ? views.filter(item => item.value !== modelValue) : views"
      :key="compact ? 'switch' : view.value"
      :aria-pressed="compact ? undefined : modelValue === view.value"
      :class="{ 'is-active': modelValue === view.value }"
      :data-view="view.value"
      type="button"
      @click="$emit('update:modelValue', view.value)"
    >
      <v-icon size="19">{{ view.icon }}</v-icon>{{ t(`map.${view.label}`) }}
    </button>
  </div>
</template>

<script setup>
  import { useLocale } from '@/stores/locale'

  defineProps({ modelValue: { type: String, required: true }, compact: Boolean })
  defineEmits(['update:modelValue'])
  const { t } = useLocale()
  const views = [
    { value: 'map', label: 'mapView', icon: 'mdi-map-outline' },
    { value: 'list', label: 'listView', icon: 'mdi-view-grid-outline' },
  ]
</script>

<style scoped>
.map-view-switch { display: flex; gap: 3px; padding: 3px; border-radius: 999px; background: var(--er-bg-soft); }
button { display: flex; flex: 1; align-items: center; justify-content: center; gap: 6px; min-width: 44px; min-height: 44px; padding: 0 14px; border-radius: 999px; color: var(--er-text-muted); font-size: .82rem; font-weight: 800; cursor: pointer; }
button:hover { color: var(--er-primary-strong); }
button.is-active { background: var(--er-surface); color: var(--er-primary-strong); box-shadow: var(--er-shadow-sm); }
button:focus-visible { outline-offset: -2px; }
.is-compact { padding: 0; background: var(--er-primary-soft); }
.is-compact button { min-height: 46px; color: var(--er-secondary); padding-inline: 12px; }
</style>
