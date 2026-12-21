<template>
  <div class="rates">
    <div><strong>{{ formatPrice(vehicle.dienas_nomas_cena) }}</strong> / {{ t('map.perDay') }}</div>
    <div v-if="vehicle.hourly_rental_enabled"><strong>{{ formatPrice(vehicle.hourly_price) }}</strong> / {{ t('rental.perHour') }}</div>
    <div v-if="rules.length > 0" class="discount-badge">{{ t('rental.discountUpTo', { n: maximum }) }}</div>
    <template v-if="details">
      <small v-if="vehicle.hourly_rental_enabled">{{ t('rental.upTo', { n: vehicle.max_hourly_duration }) }}. {{ t('rental.round') }}</small>
      <small>{{ vehicle.daily_pricing_type === 'fixed' ? t('rental.fixedHint', { time: vehicle.daily_return_time?.slice(0, 5) }) : t('rental.rolling') }}</small>
      <details v-if="rules.length > 0" class="discount-terms">
        <summary>{{ t('rental.discountTitle') }}</summary>
        <div v-for="rule in rules" :key="rule.minimum + rule.unit">
          {{ thresholdLabel(rule) }} — <b>{{ rule.percent }}%</b>
        </div>
        <small>{{ t('rental.discountHelp') }}</small>
      </details>
      <div v-if="limits.length > 0" class="mt-2">
        <b>{{ t('documents.rates') }}</b>
        <div v-for="key in limits" :key="key">{{ t('documents.' + key) }} · {{ formatPrice(vehicle.papildu_tarifi[key]) }}</div>
      </div>
    </template>
  </div>
</template>
<script setup>
  import { computed } from 'vue'
  import { useLocale } from '@/stores/locale'
  import { rateKeys } from '@/utils/contractRates'
  const props = defineProps({ vehicle: { type: Object, required: true }, details: Boolean })
  const { t, formatPrice } = useLocale()
  const rules = computed(() => props.vehicle.discounts_enabled ? props.vehicle.discounts || [] : [])
  const maximum = computed(() => Math.max(...rules.value.map(rule => rule.percent)))
  const limits = computed(() => rateKeys.filter(key => props.vehicle.papildu_tarifi?.[key]))

  function thresholdLabel ({ minimum, unit }) {
    const key = unit === 'hour' ? 'Hour' : 'Day'
    return t('rental.' + (minimum === 1 ? 'one' : 'from') + key, { n: minimum })
  }
</script>
<style scoped>
.rates { font-size: .85rem; line-height: 1.5; overflow-wrap: anywhere; }
.discount-badge { width: fit-content; max-width: 100%; background: var(--er-primary-soft); color: var(--er-primary-strong); padding: 3px 9px; border-radius: 999px; margin-block: 4px; font-size: .78rem; font-weight: 700; }
.discount-terms { margin-top: 5px; }
.discount-terms summary { cursor: pointer; color: var(--er-primary-strong); font-weight: 700; }
.rates small { display: block; font-size: .8rem; font-weight: 500; white-space: normal; color: var(--er-text-muted); }
</style>
