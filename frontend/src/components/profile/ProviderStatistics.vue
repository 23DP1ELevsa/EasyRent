<template>
  <section class="surface account-panel">
    <dl>
      <div v-for="[label, value] in rows" :key="label">
        <dt>{{ t(label) }}</dt><dd>{{ value }}</dd>
      </div>
    </dl>
    <p>{{ t('dashboard.testHint') }}</p>
  </section>
</template>
<script setup>
  import { computed } from 'vue'
  import { useLocale } from '@/stores/locale'
  import { isVehicleAvailable } from '@/utils/rentalPricing'

  const props = defineProps({ groups: { type: Object, required: true }, vehicles: { type: Array, required: true } })
  const { t, formatPrice } = useLocale()
  const rows = computed(() => [
    ['dashboard.vehicles', props.vehicles.length],
    ['dashboard.available', props.vehicles.filter(v => isVehicleAvailable(v)).length],
    ['dashboard.confirmed', props.groups.active.length + props.groups.completed],
    ['dashboard.completed', props.groups.completed],
    ['profile.stats.awaitingPayment', props.groups.pending.length],
    ['payment.testVolume', formatPrice(props.groups.testVolume)],
  ])
</script>
<style scoped>
dl > div { display: flex; justify-content: space-between; gap: 12px; align-items: center; padding-block: 14px; }
dl > div + div { border-top: 1px solid var(--er-stroke); }
dd { font-size: 1.25rem; font-weight: 800; white-space: nowrap; color: var(--er-secondary); }
p { color: var(--er-text-muted); font-size: .88rem; }
</style>
