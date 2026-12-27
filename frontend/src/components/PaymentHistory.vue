<template>
  <section aria-labelledby="account-title" class="history">
    <EmptyState v-if="items.length === 0" icon="mdi-receipt-text-outline" :title="t('payment.empty')">
      <v-btn variant="text" :to="{ query: { section: 'reservations' } }">{{ t('profile.reservations.title') }}</v-btn>
    </EmptyState>
    <article v-for="{ payment, vehicle, booking } in pageItems" :key="payment.maksajums_id">
      <div class="summary">
        <strong>#{{ payment.rezervacija_id }} · {{ vehicle }}</strong>
        <p>{{ date(payment.paid_at || payment.created_at) }}</p>
      </div>
      <p>{{ method(payment) }}</p>
      <p>
        {{ status(payment) }}
        <span v-if="payment.is_test">{{ t('payment.testMode') }}</span>
      </p>
      <strong class="amount">{{ formatPrice(payment.summa) }}</strong>
      <div class="refund">
        <p v-if="booking.claim">{{ t('claims.' + booking.claim.kind) }} · {{ t('claims.' + claimStatus(booking)) }}</p>
        <DepositSummary v-if="booking.pricing_snapshot?.deposit_cents" :pricing="booking.pricing_snapshot || {}" total />
        <p>{{ t('deposit.title') }} · {{ t('deposit.' + (booking.deposit?.statuss || 'not_required')) }}</p>
        <p v-if="booking.deposit?.retained_cents">{{ t('deposit.kept') }} · {{ formatPrice(booking.deposit.retained_cents / 100) }}</p>
      </div>
      <div v-if="payment.refund_status || payment.refunds?.length" class="refund">
        <strong>{{ booking.deposit ? t('deposit.paymentRefund') : payment.refund_status === 'partial' ? t('payment.partial') : t('payment.refund') }}</strong>
        <span v-if="payment.refund_status && payment.refund_status !== 'partial'">{{ refundStatus(payment.refund_status) }}</span>
        <p v-for="(refund, index) in payment.refunds" :key="index">
          {{ date(refund.refunded_at || refund.requested_at) }} · {{ formatPrice(refund.amount_cents / 100) }} · {{ refundStatus(refund.status) }}
        </p>
      </div>
    </article>
    <v-pagination
      v-if="pages > 1"
      v-model="page"
      density="comfortable"
      :length="pages"
      :total-visible="3"
    />
  </section>
</template>

<script setup>
  import { computed, ref, watch } from 'vue'
  import EmptyState from './EmptyState.vue'
  import { useLocale } from '@/stores/locale'
  import { claimStatus } from './claims/claims'
  import DepositSummary from './DepositSummary.vue'
  import { actTime as date } from './handover/return'

  const props = defineProps({ bookings: { type: Array, required: true } })
  const { t, formatPrice } = useLocale()
  const items = computed(() => props.bookings.flatMap(booking => {
    const vehicle = booking.transporta_snapshot || booking.transportlidzeklis
    return (booking.maksajumi || []).map(payment => ({
      payment, booking, vehicle: [vehicle?.marka, vehicle?.modelis].filter(Boolean).join(' '),
    }))
  // eslint-disable-next-line unicorn/no-array-sort -- flatMap creates a new list, including on older mobile browsers
  }).sort((a, b) => Date.parse(b.payment.paid_at || b.payment.created_at) - Date.parse(a.payment.paid_at || a.payment.created_at)))
  const page = ref(1)
  const pages = computed(() => Math.ceil(items.value.length / 5))
  const pageItems = computed(() => items.value.slice((page.value - 1) * 5, page.value * 5))
  watch(pages, n => {
    page.value = Math.max(1, Math.min(n, page.value))
  })
  function method (payment) {
    if (payment.payment_method === 'card' && payment.card_brand && /^\d{4}$/.test(payment.card_last4)) {
      return payment.card_brand + ' •••• ' + payment.card_last4
    }
    return ['card', 'google_pay', 'legacy'].includes(payment.payment_method) ? t('payment.' + payment.payment_method) : '—'
  }

  function status (payment) {
    if (payment.stripe_status === 'canceled') return t('payment.canceled')
    if (['capturing', 'processing'].includes(payment.stripe_status)) return t('payment.processing')
    if (payment.statuss === 'apstiprinats') return t('payment.succeeded')
    return t(payment.statuss === 'atteikts' ? 'payment.failed' : 'payment.pending')
  }

  function refundStatus (value) {
    if (value === 'failed') return t('payment.refundFailed')
    return t('payment.' + (['pending', 'requires_action'].includes(value) ? 'pendingRefund' : value))
  }
</script>

<style scoped>
.history { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; }
article { display: grid; grid-template-columns: 2fr 1.15fr 1.25fr auto; align-items: center; gap: 16px; padding: 18px; border: 1px solid var(--er-stroke); border-radius: 16px; background: var(--er-surface); }
.refund { grid-column: 1 / -1; padding-top: 12px; border-top: 1px solid var(--er-stroke); }
p { font-size: .9rem; color: var(--er-text-muted); }
span { display: block; font-weight: 750; color: var(--er-primary-strong); }
.amount { font-size: 1.1rem; }
@media (max-width: 700px) {
  article { grid-template-columns: minmax(0, 1fr); gap: 6px; }
  .summary { border-bottom: 1px solid var(--er-stroke); padding-bottom: 10px; margin-bottom: 4px; }
}
</style>
