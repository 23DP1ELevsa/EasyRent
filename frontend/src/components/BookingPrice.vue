<template>
  <div>
    {{ t('rental.' + pricing.unit) }} · {{ pricing.units }} × {{ formatPrice(pricing.unit_price) }}
    <br>{{ t('rental.until') }} · {{ paidUntil }}
    <DiscountBreakdown class="mt-1" :pricing="pricing" />
    <DepositSummary class="mt-2" :pricing="pricing" total />
    <details v-if="pricing.settings" class="mt-1">
      <summary>{{ t('rental.terms') }}</summary>
      <RentalRates details :vehicle="pricing.settings" />
    </details>
  </div>
</template>
<script setup>
  import { useLocale } from '@/stores/locale'
  import DepositSummary from './DepositSummary.vue'
  import DiscountBreakdown from './DiscountBreakdown.vue'
  import RentalRates from './RentalRates.vue'

  defineProps({
    pricing: { type: Object, required: true },
    paidUntil: { type: String, required: true },
  })
  const { t, formatPrice } = useLocale()
</script>
<style scoped>
summary { cursor: pointer; font-weight: 700; }
</style>
