<template>
  <section class="cancellation-terms">
    <h3>{{ t('cancellationTerms.title') }}</h3>
    <p>{{ holdMinutes ? t('cancellationTerms.hold', { minutes: holdMinutes }) : t('cancellationTerms.legacyHold') }}</p>
    <p>{{ t('cancellationTerms.paid') }}</p>
    <p v-if="pricing?.deposit_cents">{{ t('cancellationTerms.deposit') }}</p>
    <p v-if="pricing?.no_show">{{ t('claims.terms', {
      ...pricing.no_show,
      deadline: formatDateTime(pricing.no_show.deadline),
      fee: formatPrice(pricing.no_show.fee_cents / 100),
    }) }}</p>
    <p>{{ t('cancellationTerms.test') }}</p>
  </section>
</template>

<script setup>
  import { useLocale } from '@/stores/locale'
  import { formatDateTime } from '@/utils/calendar'

  defineProps({ holdMinutes: Number, pricing: Object })
  const { t, formatPrice } = useLocale()
</script>

<style scoped>
.cancellation-terms { display: grid; gap: 8px; margin-bottom: 16px; padding: 12px 14px; background: var(--er-bg-soft); border: 1px solid var(--er-stroke); border-radius: 12px; font-size: .85rem; line-height: 1.5; }
h3 { font-size: .95rem; font-weight: 800; }
</style>
