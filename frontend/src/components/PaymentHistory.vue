<template>
  <section aria-labelledby="payments-title" class="history">
    <h3 id="payments-title">{{ t('payment.history') }}</h3>
    <p v-if="items.length === 0">{{ t('payment.empty') }}</p>
    <article v-for="{ payment, vehicle } in pageItems" :key="payment.maksajums_id">
      <div class="summary">
        <strong>#{{ payment.rezervacija_id }} · {{ vehicle }}</strong>
        <strong>{{ formatPrice(payment.summa) }} {{ payment.currency.toUpperCase() }}</strong>
      </div>
      <p>{{ date(payment.paid_at || payment.created_at) }} · {{ method(payment) }}</p>
      <p>
        {{ status(payment) }}
        <span v-if="payment.is_test"> · {{ t('payment.testMode') }}</span>
      </p>
      <p v-if="payment.refund_status">{{ t('payment.refund') }} · {{ refundStatus(payment.refund_status) }}</p>
      <p v-for="(refund, index) in payment.refunds" :key="index">
        {{ date(refund.refunded_at || refund.requested_at) }} · {{ formatPrice(refund.amount_cents / 100) }} · {{ refundStatus(refund.status) }}
      </p>
    </article>
    <v-pagination
      v-if="pages > 1"
      v-model="page"
      density="comfortable"
      :length="pages"
      :total-visible="5"
    />
  </section>
</template>

<script setup>
  import { computed, ref } from 'vue'
  import { useLocale } from '@/stores/locale'

  const props = defineProps({ bookings: { type: Array, required: true } })
  const { t, formatPrice, getIntlLocale } = useLocale()
  const items = computed(() => props.bookings.flatMap(booking => {
    const vehicle = booking.transporta_snapshot || booking.transportlidzeklis
    return (booking.maksajumi || []).map(payment => ({
      payment, vehicle: [vehicle?.marka, vehicle?.modelis].filter(Boolean).join(' '),
    }))
  }))
  const page = ref(1)
  const pages = computed(() => Math.ceil(items.value.length / 5))
  const pageItems = computed(() => items.value.slice((page.value - 1) * 5, page.value * 5))
  const date = value => value ? new Date(value).toLocaleString(getIntlLocale()) : '—'
  const method = payment => payment.payment_method === 'unknown' ? '—' : t('payment.' + payment.payment_method)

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
.history { margin-top: 24px; display: grid; gap: 12px; }
article { border-top: 1px solid var(--er-stroke); padding-top: 12px; overflow-wrap: anywhere; }
.summary { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 6px; }
p { font-size: .88rem; color: var(--er-text-muted); margin-top: 4px; }
</style>
