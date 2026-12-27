<template>
  <section class="deposit-summary" :class="{ compact }">
    <div v-if="!compact && pricing.rental_total">
      <span>{{ t(pricing.discount_percent ? 'deposit.discountedRental' : 'deposit.rental') }}</span><b>{{ formatPrice(pricing.rental_total) }}</b>
    </div>
    <div class="deposit-line">
      <span><v-icon icon="mdi-cash-refund" size="17" /> {{ t('deposit.title') }}</span>
      <b>{{ pricing.deposit_cents ? formatPrice(pricing.deposit_cents / 100) : t('deposit.not_required') }}</b>
    </div>
    <div v-if="total && pricing.deposit_cents"><strong>{{ t('payment.total') }}</strong><b>{{ formatPrice(pricing.total) }}</b></div>
    <template v-if="!compact && pricing.deposit_cents">
      <p v-if="!total">{{ t(pricing.rental_total ? 'deposit.charge' : 'deposit.fixed') }}</p>
      <details v-if="pricing.deposit_terms">
        <summary>{{ t('deposit.terms') }}</summary>
        <p>{{ pricing.deposit_terms }}</p>
      </details>
    </template>
    <div v-if="pricing.deductible_cents !== undefined" class="deductible">
      <span><v-icon icon="mdi-shield-outline" size="17" /> {{ t('deposit.deductible') }}</span>
      <b>{{ pricing.deductible_cents == null ? t('deposit.unset') : formatPrice(pricing.deductible_cents / 100) }}</b>
    </div>
    <p v-if="!compact && pricing.deductible_terms">{{ pricing.deductible_terms[locale] }}</p>
    <p v-else-if="pricing.deductible_cents != null">{{ t('deposit.deductibleInfo') }}</p>
    <p v-if="!compact && !hideNoShow && pricing.no_show">
      {{ t('claims.terms', { ...pricing.no_show, deadline: actTime(pricing.no_show.deadline), fee: formatPrice(pricing.no_show.fee_cents / 100) }) }}
    </p>
  </section>
</template>
<script setup>
  import { useLocale } from '@/stores/locale'
  import { actTime } from './handover/return'
  defineProps({ pricing: { type: Object, required: true }, compact: Boolean, total: Boolean, hideNoShow: Boolean })
  const { t, formatPrice, locale } = useLocale()
</script>
<style scoped>
.deposit-summary { min-width: 0; display: grid; gap: 6px; font-size: .88rem; line-height: 1.5; color: var(--er-text); overflow-wrap: anywhere; }
.deposit-summary > div { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 2px 10px; }
.deductible { border-top: 1px solid var(--er-stroke); padding-top: 6px; }
.deposit-line span, .deductible span { display: inline-flex; gap: 6px; align-items: center; }
.deposit-line b, summary { color: var(--er-primary-strong); font-weight: 750; }
summary { cursor: pointer; padding-block: 4px; }
.compact, p { font-size: .8rem; color: var(--er-text-muted); }
p { white-space: pre-line; }
</style>
