<template>
  <div class="rates">
    <div><strong>{{ formatPrice(vehicle.dienas_nomas_cena) }}</strong> / {{ t('map.perDay') }}</div>
    <div v-if="vehicle.hourly_rental_enabled"><strong>{{ formatPrice(vehicle.hourly_price) }}</strong> / {{ t('rental.perHour') }}</div>
    <template v-if="details">
      <small v-if="vehicle.hourly_rental_enabled">{{ t('rental.upTo', { n: vehicle.max_hourly_duration }) }}. {{ t('rental.round') }}</small>
      <small>{{ vehicle.daily_pricing_type === 'fixed' ? t('rental.fixedHint', { time: vehicle.daily_return_time?.slice(0, 5) }) : t('rental.rolling') }}</small>
    </template>
  </div>
</template>
<script setup>
  import { useLocale } from '@/stores/locale'
  defineProps({ vehicle: { type: Object, required: true }, details: Boolean })
  const { t, formatPrice } = useLocale()
</script>
<style scoped>
.rates { font-size: .85rem; line-height: 1.5; overflow-wrap: anywhere; }
.rates small { display: block; font-size: .8rem; font-weight: 500; white-space: normal; color: var(--er-text-muted); }
</style>
