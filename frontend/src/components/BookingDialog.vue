<template>
  <v-dialog
    v-if="!calendar"
    :aria-label="t('map.reservationTitle')"
    max-width="560"
    :model-value="true"
    :persistent="saving"
    scrollable
    @update:model-value="close"
  >
    <v-card class="rental-dialog__card">
      <v-card-title>{{ t('map.reservationTitle') }}</v-card-title>
      <v-card-text class="pa-4">
        <strong>{{ vehicle.marka }} {{ vehicle.modelis }}</strong>
        <RentalRates class="mb-3" details :vehicle="quote?.settings || vehicle" />
        <div class="text-caption mb-3">{{ t('map.timezone') }} · {{ timezone }}</div>
        <button class="open-calendar" :disabled="saving" type="button" @click="calendar = true">
          <span v-for="(value,i) in [start,end]" :key="i">
            <small>{{ t(i ? 'payment.return' : 'payment.pickup') }}</small>
            <strong>{{ formatDateTime(value) }}</strong>
          </span>
          <span><v-icon icon="mdi-calendar-edit-outline" size="18" /> {{ t('calendar.edit') }}</span>
        </button>
        <div aria-live="polite">
          <ContentSkeleton v-if="loading" :count="1" kind="card" />
          <v-alert v-if="problem || (error && !quote)" density="compact" type="error" variant="tonal">
            {{ problem || error }}
            <v-btn v-if="error && !quote && !pendingId" size="small" variant="text" @click="retry++">{{ t('rental.retry') }}</v-btn>
          </v-alert>
          <div v-if="quote" class="summary mt-3">
            <div>{{ t('rental.duration') }} <b>{{ duration }}</b></div>
            <div>{{ t('rental.rate') }} <b>{{ t('rental.' + quote.unit) }}</b></div>
            <div>{{ t(quote.unit === 'hour' ? 'rental.hourPrice' : 'map.pricePerDay') }} <b>{{ quote.units }} × {{ formatPrice(quote.unit_price) }}</b></div>
            <div>{{ t('rental.until') }} <b>{{ formatDateTime(quote.paid_until) }}</b></div>
            <DiscountBreakdown :pricing="quote" />
            <DepositSummary :key="quote.quote_token" :pricing="quote" />
            <small v-if="new Date(quote.paid_until) > end">{{ t('rental.cutoff') }}</small>
            <small v-if="quote.hold_minutes">{{ t('payment.window', { minutes: quote.hold_minutes }) }}</small>
          </div>
          <v-alert
            v-if="quote?.adjacent"
            class="mt-2"
            density="compact"
            type="info"
            variant="tonal"
          >{{ t('rental.adjacent') }}</v-alert>
        </div>
      </v-card-text>
      <p v-if="error && quote" class="text-warning px-4 pb-2 text-body-2" role="alert">{{ error }}</p>
      <div v-if="quote" aria-live="polite" class="total px-4">{{ t('map.total') }} <strong>{{ formatPrice(quote.total) }}</strong></div>
      <v-card-actions class="px-4 pb-4">
        <v-spacer />
        <v-btn :disabled="saving" @click="close">{{ t('map.cancel') }}</v-btn>
        <v-btn v-if="pendingId" color="primary" variant="flat" @click="openBooking(pendingId)">
          {{ t('payment.resume') }}
        </v-btn>
        <v-btn
          v-else
          color="primary"
          :disabled="!quote"
          :loading="saving"
          variant="flat"
          @click="reserve"
        >{{ t('map.reserve') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
  <IdentityDialog v-if="identityOpen" context="booking" @close="identityOpen = false; retry++" />
  <VehicleCalendar
    v-if="calendar"
    :conflict="conflict"
    :initial="fields"
    :vehicle="vehicle"
    @apply="fields = $event; conflict = false; calendar = false"
    @close="closeCalendar"
  />

</template>

<script setup>
  import { computed, ref, watch } from 'vue'
  import { useUnsavedChanges } from './useUnsavedChanges'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { durationLabel, formatDateTime, instant, zone as timezone } from '@/utils/calendar'
  import ContentSkeleton from './ContentSkeleton.vue'
  import DepositSummary from './DepositSummary.vue'
  import DiscountBreakdown from './DiscountBreakdown.vue'
  import IdentityDialog from './IdentityDialog.vue'
  import RentalRates from './RentalRates.vue'
  import VehicleCalendar from './VehicleCalendar.vue'

  const props = defineProps({ vehicle: { type: Object, required: true }, initial: { type: Array, required: true } })
  const emit = defineEmits(['booked', 'close'])
  const { t, formatPrice } = useLocale()
  const identityOpen = ref(false)
  const calendar = ref(false)
  const conflict = ref(false)
  const quote = ref(null)
  const pendingId = ref(null)
  const loading = ref(false)
  const saving = ref(false)
  const error = ref('')
  const retry = ref(0)
  const fields = ref(props.initial)
  const initialFields = ref(JSON.stringify(fields.value))
  const confirmDiscard = useUnsavedChanges(() => JSON.stringify(fields.value) !== initialFields.value)
  const start = computed(() => instant(fields.value[0]))
  const end = computed(() => instant(fields.value[1]))
  const problem = computed(() => {
    if (!start.value || !end.value) return t('booking.invalidPeriod')
    return end.value <= start.value ? t('booking.endAfterStart') : ''
  })
  const duration = computed(() => durationLabel(quote.value.duration_seconds, t))
  function openBooking (id) {
    initialFields.value = JSON.stringify(fields.value)
    emit('booked', id)
  }
  async function close () {
    if (!saving.value && await confirmDiscard()) emit('close')
  }

  function closeCalendar (discarded) {
    if (!conflict.value) calendar.value = false
    else if (discarded) emit('close')
    else void close()
  }

  function request (confirm, signal) {
    return apiFetch(confirm ? '/api/rezervacijas' : '/api/rezervacijas/quote', {
      method: 'POST', signal, headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        transportlidzeklis_id: props.vehicle.transportlidzeklis_id,
        sakuma_laiks: start.value.toISOString(), beigu_laiks: end.value.toISOString(),
        quote_token: confirm ? quote.value.quote_token : undefined,
      }),
    })
  }

  function handleFailure (response, result) {
    pendingId.value = result.pending_id
    quote.value = response.status === 409 && result.quote_token ? result : null
    error.value = result.message || t('map.messages.createReservationFailed')
    if (response.status === 409 && !pendingId.value && !quote.value) {
      conflict.value = true
      calendar.value = true
    }
  }

  watch([start, end, retry, calendar], (_, __, cleanup) => {
    quote.value = null
    pendingId.value = null
    error.value = ''
    if (calendar.value) return
    loading.value = !problem.value
    if (problem.value) return
    const controller = new AbortController()
    const { signal } = controller
    const timer = setTimeout(async () => {
      try {
        const response = await request(false, signal)
        const result = await response.json()
        if (signal.aborted) return
        if (response.ok && result.quote_token) quote.value = result
        else handleFailure(response, result)
      } catch {
        if (!signal.aborted) error.value = t('map.messages.createReservationError')
      } finally {
        if (!signal.aborted) loading.value = false
      }
    }, 300)
    cleanup(() => {
      clearTimeout(timer)
      controller.abort()
    })
  }, { immediate: true, flush: 'sync' })

  async function reserve () {
    if (!quote.value || saving.value) return
    saving.value = true
    try {
      const response = await request(true)
      const result = await response.json()
      if (response.ok) openBooking(result.rezervacija_id)
      else if (result.code === 'identity_required') identityOpen.value = true
      else handleFailure(response, result)
    } catch {
      error.value = t('map.messages.createReservationError')
      quote.value = null
    } finally {
      saving.value = false
    }
  }
</script>

<style scoped>
.open-calendar { width: 100%; display: flex; flex-wrap: wrap; align-items: center; gap: 12px; text-align: left; padding: 14px; border-radius: var(--er-radius-md); border: 1px solid var(--er-stroke); margin-bottom: 14px; font-size: .88rem; }
.open-calendar small { display: block; color: var(--er-text-muted); }
.open-calendar span:last-child { color: var(--er-primary-strong); font-weight: 750; margin-left: auto; }
.summary { display: grid; gap: 9px; padding: 16px; background: var(--er-primary-soft); border-radius: 16px; font-size: .88rem; }
.summary > div:not(.discount-breakdown) { display: flex; justify-content: space-between; flex-wrap: wrap; gap: 4px 12px; }
.total { display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap; flex-shrink: 0; border-top: 1px solid var(--er-stroke); padding-top: 10px; font-size: 1.1rem; }
</style>
