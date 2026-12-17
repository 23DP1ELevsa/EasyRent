<template>
  <v-dialog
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
        <v-btn
          class="mb-4 open-calendar"
          color="primary"
          :disabled="saving"
          prepend-icon="mdi-calendar-month-outline"
          variant="tonal"
          @click="calendar = true"
        >{{ t('calendar.public') }}</v-btn>
        <RentalPeriodFields v-model="fields" :disabled="saving" :min="today" />
        <div class="d-flex flex-wrap ga-2 my-3">
          <v-btn
            v-for="hours in options"
            :key="hours"
            color="primary"
            :disabled="saving || !start"
            rounded="pill"
            size="small"
            variant="tonal"
            @click="setDuration(hours)"
          >
            {{ hours < 24 ? hours + ' ' + t('rental.h') : hours / 24 + ' ' + t('rental.d') }}
          </v-btn>
        </div>
        <div aria-live="polite">
          <v-progress-linear v-if="loading" color="primary" indeterminate />
          <v-alert v-if="problem || (error && !quote)" density="compact" type="error" variant="tonal">
            {{ problem || error }}
            <v-btn v-if="error && !quote && !pendingId" size="small" variant="text" @click="retry++">{{ t('rental.retry') }}</v-btn>
          </v-alert>
          <div v-if="quote" class="summary mt-3">
            <div>{{ t('rental.duration') }} <b>{{ duration }}</b></div>
            <div>{{ t('rental.rate') }} <b>{{ t('rental.' + quote.unit) }}</b></div>
            <div>{{ t(quote.unit === 'hour' ? 'rental.hourPrice' : 'map.pricePerDay') }} <b>{{ quote.units }} × {{ formatPrice(quote.unit_price) }}</b></div>
            <div>{{ t('rental.until') }} <b>{{ formatDate(quote.paid_until) }}</b></div>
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
        <v-btn v-if="pendingId" color="primary" variant="flat" @click="emit('booked', pendingId)">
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
  <VehicleCalendar
    v-if="calendar"
    :initial="fields"
    :vehicle="vehicle"
    @apply="fields = $event; calendar = false"
    @close="calendar = false"
  />
  <DiscardChanges ref="discard" />
</template>

<script setup>
  import { computed, ref, watch } from 'vue'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { hour, instant, localFields, repeated, zone as timezone } from '@/utils/calendar'
  import DiscardChanges from './DiscardChanges.vue'

  import RentalPeriodFields from './RentalPeriodFields.vue'
  import RentalRates from './RentalRates.vue'
  import VehicleCalendar from './VehicleCalendar.vue'

  const props = defineProps({ vehicle: { type: Object, required: true }, initial: Array })
  const emit = defineEmits(['booked', 'close'])
  const { t, getIntlLocale, formatPrice } = useLocale()
  const calendar = ref(false)
  const quote = ref(null)
  const pendingId = ref(null)
  const loading = ref(false)
  const saving = ref(false)
  const error = ref('')
  const retry = ref(0)
  const discard = ref(null)

  const defaultStart = Math.ceil((Date.now() + hour / 2) / 900_000) * 900_000
  const today = localFields(Date.now()).date
  const fields = ref(props.initial || [localFields(defaultStart), localFields(defaultStart + 24 * hour)])
  const original = JSON.stringify(fields.value)

  const start = computed(() => instant(fields.value[0]))
  const end = computed(() => instant(fields.value[1]))
  const problem = computed(() => {
    if (!start.value || !end.value) return t('booking.invalidPeriod')
    if (start.value <= new Date()) return t('booking.startInFuture')
    return end.value <= start.value ? t('booking.endAfterStart') : ''
  })
  const options = computed(() => {
    const rates = quote.value?.settings || props.vehicle
    const hours = rates.hourly_rental_enabled ? [1, 2].filter(n => n <= rates.max_hourly_duration) : []
    return rates.daily_pricing_type === 'fixed' ? hours : [...hours, 24, 48, 168]
  })
  function setDuration (hours) {
    fields.value[1] = localFields(start.value.getTime() + hours * hour)
  }
  const duration = computed(() => {
    const minutes = quote.value.duration_seconds / 60
    return [minutes >= 60 && Math.floor(minutes / 60) + ' ' + t('rental.h'), minutes % 60 && minutes % 60 + ' ' + t('rental.min')].filter(Boolean).join(' ')
  })
  function formatDate (value) {
    const date = new Date(value)
    const formatted = new Intl.DateTimeFormat(getIntlLocale(), { timeZone: timezone, dateStyle: 'medium', timeStyle: 'short' }).format(date)
    if (!repeated(localFields(date.getTime()))) return formatted
    const offset = new Intl.DateTimeFormat(getIntlLocale(), { timeZone: timezone, timeZoneName: 'shortOffset' }).formatToParts(date)
    return formatted + ' ' + offset.find(part => part.type === 'timeZoneName').value
  }
  function close () {
    if (saving.value) return
    if (JSON.stringify(fields.value) === original) emit('close')
    else discard.value.request(() => emit('close'))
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

  watch([start, end, retry], (_, __, cleanup) => {
    quote.value = null
    pendingId.value = null
    error.value = ''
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
        else {
          pendingId.value = result.pending_id
          error.value = result.message || t('map.messages.createReservationFailed')
        }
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
      if (response.ok) emit('booked', result.rezervacija_id)
      else {
        pendingId.value = result.pending_id
        quote.value = response.status === 409 && result.quote_token ? result : null
        error.value = result.message || t('map.messages.createReservationFailed')
      }
    } catch {
      error.value = t('map.messages.createReservationError')
      quote.value = null
    } finally {
      saving.value = false
    }
  }
</script>

<style scoped>
.open-calendar { max-width: 100%; height: auto; min-height: 44px; }
.open-calendar :deep(.v-btn__content) { white-space: normal; }
.summary { display: grid; gap: 9px; padding: 16px; background: var(--er-primary-soft); border-radius: 16px; font-size: .88rem; }
.summary div { display: flex; justify-content: space-between; flex-wrap: wrap; gap: 4px 12px; }
.total { display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap; flex-shrink: 0; border-top: 1px solid var(--er-stroke); padding-top: 10px; font-size: 1.1rem; }
</style>
