<template>
  <v-dialog
    :aria-label="t('payment.title')"
    class="checkout"
    :fullscreen="xs"
    :max-width="pending ? 830 : 540"
    :model-value="true"
    :persistent="!!action || paying"
    :retain-focus="!paying"
    scrollable
    @update:model-value="close"
  >
    <v-card class="checkout-card">
      <header>
        <v-card-title>{{ t('payment.title') }}</v-card-title>
        <v-btn
          :aria-label="t('map.close')"
          :disabled="!!action || paying"
          icon="mdi-close"
          variant="text"
          @click="close"
        />
      </header>
      <v-progress-linear v-if="!booking && syncing" color="primary" indeterminate />
      <v-card-text class="checkout-body">
        <div v-if="booking" class="summary">
          <div class="vehicle">
            <VehicleListingPhoto :alt="name" compact eager :vehicle="booking.transportlidzeklis || {}" />
            <div>
              <h3>{{ name }}</h3>
              <span>{{ provider }}</span>
            </div>
          </div>
          <v-alert v-if="!pending" :type="confirmed ? 'success' : 'info'" variant="tonal">
            {{ booking.no_show_reported_at ? t('calendar.' + booking.reservation_status) : confirmed ? t('payment.confirmed') + ' · #' + paymentId : t('payment.' + booking.reservation_status) }}
          </v-alert>
          <div v-else class="hold">
            <PaymentTimer :deadline="deadline" @elapsed="elapsed = true" @sync="sync" />
            <p>{{ t('payment.held') }}</p>
          </div>
          <dl>
            <div><dt>{{ t('payment.pickup') }}</dt><dd>{{ date(booking.sakuma_laiks) }}</dd></div>
            <div><dt>{{ t('payment.return') }}</dt><dd>{{ date(booking.beigu_laiks) }}</dd></div>
            <div><dt>{{ t('rental.duration') }}</dt><dd>{{ duration }}</dd></div>
            <div v-if="pricing">
              <dt>{{ t('rental.rate') }}</dt>
              <dd>
                {{ rate }}<br>
                {{ pricing.units }} × {{ formatPrice(pricing.unit_price) }}
              </dd>
            </div>
          </dl>
          <DiscountBreakdown :pricing="pricing" />
          <DepositSummary :hide-no-show="pending" :pricing="pricing || {}" />
          <dl class="amount">
            <div><dt>{{ t('payment.total') }}</dt><dd>{{ formatPrice(booking.kopa_summa) }}</dd></div>
          </dl>
          <ReservationCalendarActions :booking="booking" />
          <ReservationDocuments :booking="booking" />
          <div v-if="pending || booking.maksajumi?.[0]?.is_test" class="sandbox">
            <v-icon icon="mdi-flask-outline" size="18" />{{ t('payment.test') }}
          </div>
        </div>
        <div v-if="pending" class="methods">
          <BookingCancellationTerms :hold-minutes="booking.hold_minutes" :pricing="pricing" />
          <div v-if="processing || paying" class="processing" role="status">
            <v-progress-circular color="primary" indeterminate size="22" width="2" />
            {{ t('payment.processing') }}
          </div>
          <StripePaymentForm
            v-if="intent && !processing && (!elapsed || paying)"
            :key="generation"
            :deadline="deadline"
            :disabled="elapsed || !!action || !!syncError"
            :intent="intent"
            :return-url="returnUrl"
            @busy="paying = $event"
            @retry="prepare"
            @verify="prepare"
          />
          <v-progress-linear v-else-if="preparing && !processing" color="primary" indeterminate />
          <v-alert
            v-if="setupError"
            density="compact"
            role="alert"
            type="error"
            variant="tonal"
          >
            {{ setupError }}
            <v-btn :loading="preparing" size="small" variant="text" @click="retry">{{ t('rental.retry') }}</v-btn>
          </v-alert>
        </div>
        <v-alert
          v-if="problem"
          density="compact"
          role="alert"
          type="error"
          variant="tonal"
        >
          {{ problem }}
          <v-btn v-if="syncError" size="small" variant="text" @click="retry">{{ t('rental.retry') }}</v-btn>
        </v-alert>
      </v-card-text>
      <v-card-actions v-if="pending" class="checkout-actions">
        <v-btn :disabled="!!action || paying" variant="text" @click="close">{{ t('map.payLater') }}</v-btn>
        <v-btn color="error" :disabled="!!action || elapsed || paying || processing" variant="text" @click="cancelDialog = true">
          {{ t('map.cancelReservation') }}
        </v-btn>
      </v-card-actions>
      <v-card-actions v-else>
        <v-btn variant="text" @click="close">{{ t('map.close') }}</v-btn>
        <v-btn v-if="confirmed" color="primary" variant="flat" @click="emit('bookings', booking)">
          {{ t('payment.bookings') }}
        </v-btn>
        <v-btn v-else-if="booking" color="primary" variant="flat" @click="emit('choose', booking)">
          {{ t('payment.choose') }}
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <v-dialog v-if="pending" v-model="cancelDialog" max-width="420" :persistent="!!action">
    <v-card>
      <v-card-title>{{ t('map.confirmTitle') }}</v-card-title>
      <v-card-text>{{ t('map.confirmCancelReservation') }}</v-card-text>
      <v-card-actions>
        <v-btn :disabled="!!action || paying" variant="text" @click="cancelDialog = false">{{ t('map.no') }}</v-btn>
        <v-btn color="error" :disabled="elapsed || syncing" :loading="action === 'cancel'" @click="cancel">
          {{ t('map.yesCancel') }}
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
  import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
  import { useDisplay } from 'vuetify'
  import { PROFILE_ROUTE } from '@/router/paths'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import { formatDateTime as date } from '@/utils/calendar'
  import { paymentDeadline } from '@/utils/paymentTime'
  import BookingCancellationTerms from './BookingCancellationTerms.vue'
  import DepositSummary from './DepositSummary.vue'
  import DiscountBreakdown from './DiscountBreakdown.vue'
  import PaymentTimer from './PaymentTimer.vue'
  import ReservationCalendarActions from './ReservationCalendarActions.vue'
  import ReservationDocuments from './ReservationDocuments.vue'
  import StripePaymentForm from './StripePaymentForm.vue'
  import VehicleListingPhoto from './VehicleListingPhoto.vue'

  const props = defineProps({ paymentId: { type: Number, required: true }, cancelFirst: Boolean })
  const emit = defineEmits(['close', 'choose', 'bookings'])
  const { t, formatPrice } = useLocale()
  const { notifyInfo, notifySuccess } = useNotifications()
  const { xs } = useDisplay()
  const path = '/api/rezervacijas/' + props.paymentId
  const booking = ref(null)
  const deadline = ref(0)
  const elapsed = ref(false)
  const cancelDialog = ref(props.cancelFirst)
  const action = ref('')
  const syncing = ref(false)
  const syncError = ref('')
  const error = ref('')
  const problem = computed(() => syncError.value || error.value)
  const pending = computed(() => booking.value?.reservation_status === 'pending_payment')
  const confirmed = computed(() => booking.value?.apmaksas_statuss === 'apmaksata' && !booking.value.cancelled_at)
  const pricing = computed(() => booking.value.pricing_snapshot)
  const rate = computed(() => {
    const { unit, settings } = pricing.value
    if (unit === 'hour') return t('rental.hour')
    return settings?.daily_pricing_type === 'fixed'
      ? t('rental.fixed') + ' · ' + settings.daily_return_time.slice(0, 5) + ' (Europe/Riga)'
      : t('rental.rolling')
  })
  const intent = ref(null)
  const preparing = ref(false)
  const processing = ref(false)
  const paying = ref(false)
  const generation = ref(0)
  const setupError = ref('')
  const returnUrl = window.location.origin + PROFILE_ROUTE + '?payment=' + props.paymentId
  let poll
  const name = computed(() => {
    const vehicle = booking.value.transporta_snapshot || booking.value.transportlidzeklis
    return [vehicle.marka, vehicle.modelis].filter(Boolean).join(' ')
  })
  const provider = computed(() => {
    const person = booking.value.transportlidzeklis.sniedzejs?.persona
    return [person?.vards, person?.uzvards].filter(Boolean).join(' ') || t('profile.roles.provider')
  })
  const duration = computed(() => {
    const seconds = pricing.value?.duration_seconds ?? (Date.parse(booking.value.beigu_laiks) - Date.parse(booking.value.sakuma_laiks)) / 1000
    const minutes = Math.ceil(seconds / 60)
    return [minutes >= 60 && Math.floor(minutes / 60) + ' ' + t('rental.h'), minutes % 60 && minutes % 60 + ' ' + t('rental.min')].filter(Boolean).join(' ')
  })

  const controller = new AbortController()
  async function sync () {
    if (syncing.value || action.value || paying.value) return
    syncing.value = true
    try {
      const response = await apiFetch(path, { cache: 'no-store', signal: controller.signal })
      const data = await response.json()
      if (!response.ok || !data.reservation_status) {
        syncError.value = data.message || t('payment.syncError')
        return
      }
      booking.value = data
      deadline.value = paymentDeadline(data)
      elapsed.value = deadline.value <= performance.now()
      syncError.value = ''
      if (!pending.value) {
        clearTimeout(poll)
        error.value = ''
        setupError.value = ''
        intent.value = null
      }
    } catch {
      syncError.value = t('payment.syncError')
    } finally {
      syncing.value = false
    }
  }

  function close () {
    if (action.value || paying.value) return
    if (pending.value && !elapsed.value) notifyInfo(t('payment.saved'))
    emit('close', booking.value)
  }

  async function prepare () {
    if (preparing.value || !pending.value || paying.value || action.value) return
    clearTimeout(poll)
    poll = null
    if (performance.now() >= deadline.value) return sync()
    processing.value = processing.value || !!intent.value
    intent.value = null
    preparing.value = true
    setupError.value = ''
    try {
      const response = await apiFetch(path + '/payment-intent', { method: 'POST', signal: controller.signal })
      const data = await response.json()
      if (controller.signal.aborted) return
      if (!response.ok) {
        setupError.value = data.message || t('payment.syncError')
        await sync()
      } else if (data.client_secret && data.publishable_key?.startsWith('pk_test_')) {
        intent.value = data
        generation.value++
      } else {
        await sync()
        if (pending.value && !elapsed.value && !controller.signal.aborted) {
          processing.value = true
          poll = setTimeout(prepare, 3500)
        }
      }
    } catch {
      setupError.value = t('payment.unknown')
    } finally {
      preparing.value = false
      if (!poll || setupError.value || !pending.value) processing.value = false
    }
  }

  async function retry () {
    await sync()
    if (!syncError.value && !cancelDialog.value) await prepare()
  }

  async function cancel () {
    if (action.value || paying.value || !pending.value || syncing.value || elapsed.value) return
    action.value = 'cancel'
    error.value = ''
    try {
      const response = await apiFetch(path, { method: 'DELETE' })
      const data = await response.json()
      if (response.ok) {
        notifySuccess(t('map.messages.reservationCanceledAvailable'))
        emit('close', data.rezervacija || { ...booking.value, reservation_status: data.reservation_status })
        return
      }
      error.value = data.message || t('map.messages.cancelReservationFailed')
    } catch {
      error.value = t('payment.unknown')
    }
    action.value = ''
    cancelDialog.value = false
    // A lost response or another tab may already have completed the transaction.
    await sync()
  }

  onMounted(retry)
  watch(cancelDialog, open => {
    if (!open && !intent.value && !processing.value) prepare()
  })
  onBeforeUnmount(() => {
    clearTimeout(poll)
    controller.abort()
  })
</script>

<style scoped>
.checkout .checkout-card { overflow: hidden; overflow-wrap: anywhere; }
header { display: flex; flex: none; align-items: center; justify-content: space-between; padding: 14px 16px; border-bottom: 1px solid var(--er-stroke); }
header .v-card-title { white-space: normal; font-size: 1.28rem; font-weight: 800; padding: 0; }
.checkout .checkout-body { display: grid; align-content: start; gap: 16px; padding: 18px 22px; color: var(--er-text); }
.vehicle { display: grid; grid-template-columns: 96px 1fr; align-items: center; gap: 16px; }
.listing-photo { border-radius: 12px; }
.vehicle span, dt { color: var(--er-text-muted); }
.hold { background: var(--er-primary-soft); border-radius: 14px; padding: 12px 16px; }
.hold p { font-size: .82rem; }
dl { display: grid; font-size: .9rem; gap: 8px; }
dl div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 2px 12px; }
dd { font-weight: 700; text-align: right; margin-inline-start: auto; }
.amount { border-top: 1px solid var(--er-stroke); padding-top: 12px; }
.amount div:first-child { font-size: 1.05rem; font-weight: 800; }
.amount div:first-child dt, .text-error dt { color: inherit; }
.summary { display: grid; min-width: 0; align-content: start; gap: 16px; }
.methods { min-width: 0; }
.processing, .sandbox { display: flex; align-items: center; gap: 10px; font-weight: 650; }
.processing { padding-block: 12px; }
.sandbox { padding: 10px 12px; border-radius: 10px; font-size: .82rem; background: rgba(var(--v-theme-warning), .12); }
@media (min-width: 760px) {
  .checkout .checkout-body:has(.methods) { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 24px; padding: 24px; }
  .methods { border-inline-start: 1px solid var(--er-stroke); padding-inline-start: 24px; }
  .checkout-body > .v-alert { grid-column: 1 / -1; }
}
.checkout .checkout-card .v-card-actions { justify-content: space-between; border-top: 1px solid var(--er-stroke); padding: 12px 18px max(12px, env(safe-area-inset-bottom)); gap: 4px; }
.checkout .v-btn:not(.v-btn--icon) { height: auto; min-height: 42px; padding: 8px 12px; max-width: 100%; }
.checkout :deep(.v-btn__content) { white-space: normal; }
@media (max-width: 599px) {
  .checkout.v-dialog--fullscreen :deep(.v-overlay__content) { margin: 0; max-width: 100% !important; max-height: 100dvh; }
  .checkout .checkout-card { border-radius: 0 !important; }
  .checkout .checkout-card .checkout-body { padding: 14px 16px; gap: 12px; }
  .checkout-actions .v-btn:not(.v-btn--block) { flex: 1; min-width: 0; }
  header { padding-block: max(8px, env(safe-area-inset-top)) 8px; }
}
</style>
