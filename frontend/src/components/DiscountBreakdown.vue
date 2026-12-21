<template>
  <div v-if="pricing?.discount_percent > 0" class="discount-breakdown" :class="{ compact }">
    <span>{{ t('rental.subtotal') }} <b>{{ formatPrice(pricing.subtotal) }}</b></span>
    <span>{{ t('rental.discount') }} ({{ pricing.discount_percent }}%) <b>−{{ formatPrice(pricing.discount_amount) }}</b></span>
  </div>
</template>

<script setup>
  import { useLocale } from '@/stores/locale'
  defineProps({ pricing: Object, compact: Boolean })
  const { t, formatPrice } = useLocale()
</script>

<style scoped>
.discount-breakdown { display: grid; gap: 4px; font-size: .9em; }
.discount-breakdown span { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 2px 6px; }
.discount-breakdown span:last-child { color: var(--er-primary-strong); }
.discount-breakdown.compact { display: flex; flex-wrap: wrap; gap: 2px 12px; font-size: inherit; }
</style>
