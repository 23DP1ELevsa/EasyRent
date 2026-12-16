<template>
  <v-dialog
    :aria-label="t('payment.title')"
    class="checkout"
    :fullscreen="xs"
    max-width="560"
    :model-value="true"
    :persistent="!!action"
    scrollable
    @update:model-value="close"
  >
    <v-card class="checkout-card">
      <header>
        <v-card-title>{{ t('payment.title') }}</v-card-title>
        <v-btn
          :aria-label="t('map.close')"
          :disabled="!!action"
          icon="mdi-close"
          variant="text"
          @click="close"
        />
      </header>
      <v-progress-linear v-if="!booking && syncing" color="primary" indeterminate />
      <v-card-text class="checkout-body">
        <template v-if="booking">
          <div class="vehicle">
            <VehiclePhoto :alt="name" eager :src="getVehicleImage(booking.transportlidzeklis)" />
            <div>
              <h3>{{ name }}</h3>
              <span>{{ provider }}</span>
            </div>
          </div>
          <v-alert v-if="!pending" :type="confirmed ? 'success' : 'info'" variant="tonal">
            {{ confirmed ? t('payment.confirmed') : t('payment.' + booking.reservation_status) }}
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
          <dl class="amount">
            <div><dt>{{ t('map.reservationAmount') }}</dt><dd>{{ formatPrice(booking.kopa_summa) }}</dd></div>
            <div><dt>{{ t('rental.balance') }}</dt><dd>{{ formatPrice(booking.wallet_balance) }}</dd></div>
            <div v-if="pending" :class="{ 'text-error': shortfall }">
              <dt>{{ t(shortfall ? 'payment.missing' : 'payment.after') }}</dt>
              <dd>{{ formatPrice(Math.abs(difference) / 100) }}</dd>
            </div>
          </dl>
          <div v-if="pending && shortfall" class="funds">
            <p>{{ t('payment.depositHint') }}</p>
            <v-btn :loading="syncing" variant="text" @click="sync">{{ t('payment.refresh') }}</v-btn>
          </div>
        </template>
        <v-alert
          v-if="problem"
          density="compact"
          role="alert"
          type="error"
          variant="tonal"
        >
          {{ problem }}
          <v-btn v-if="syncError" size="small" variant="text" @click="sync">{{ t('rental.retry') }}</v-btn>
        </v-alert>
      </v-card-text>
      <v-card-actions v-if="pending" class="checkout-actions">
        <v-btn
          v-if="shortfall"
          block
          color="primary"
          :disabled="elapsed"
          rel="noopener"
          target="_blank"
          :to="{ path: SUPPORT_ROUTE, query: { wallet: paymentId } }"
          variant="flat"
        >{{ t('payment.deposit') }} <v-icon end icon="mdi-open-in-new" /></v-btn>
        <v-btn
          v-else
          block
          class="pay"
          color="primary"
          :disabled="elapsed || !!action || !!syncError || syncing"
          :loading="action === 'pay'"
          variant="flat"
          @click="submit('pay')"
        >{{ t('payment.pay') }}</v-btn>
        <v-btn :disabled="!!action" variant="text" @click="close">{{ t('map.payLater') }}</v-btn>
        <v-btn color="error" :disabled="!!action || elapsed" variant="text" @click="cancelDialog = true">
          {{ t('map.cancelReservation') }}
        </v-btn>
      </v-card-actions>
      <v-card-actions v-else>
        <v-btn variant="text" @click="close">{{ t('map.close') }}</v-btn>
        <v-btn v-if="booking && !confirmed" color="primary" variant="flat" @click="emit('choose', booking)">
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
        <v-btn :disabled="!!action" variant="text" @click="cancelDialog = false">{{ t('map.no') }}</v-btn>
        <v-btn color="error" :disabled="elapsed || syncing" :loading="action === 'cancel'" @click="submit('cancel')">
          {{ t('map.yesCancel') }}
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
  import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
  import { useDisplay } from 'vuetify'
  import { SUPPORT_ROUTE } from '@/router/paths'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import { paymentDeadline } from '@/utils/paymentTime'
  import { cents } from '@/utils/rentalPricing'
  import { getVehicleImage } from '@/utils/vehicleVisuals'
  import PaymentTimer from './PaymentTimer.vue'
  import VehiclePhoto from './VehiclePhoto.vue'

  const props = defineProps({ paymentId: { type: Number, required: true }, cancelFirst: Boolean })
  const emit = defineEmits(['close', 'choose'])
  const { t, getIntlLocale, formatPrice } = useLocale()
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
  const confirmed = computed(() => booking.value?.reservation_status === 'confirmed')
  const pricing = computed(() => booking.value.pricing_snapshot)
  const rate = computed(() => {
    const { unit, settings } = pricing.value
    if (unit === 'hour') return t('rental.hour')
    return settings?.daily_pricing_type === 'fixed'
      ? t('rental.fixed') + ' · ' + settings.daily_return_time.slice(0, 5) + ' (Europe/Riga)'
      : t('rental.rolling')
  })
  const difference = computed(() => cents(booking.value.wallet_balance) - cents(booking.value.kopa_summa))
  const shortfall = computed(() => difference.value < 0)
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

  function date (value) {
    return new Date(value).toLocaleString(getIntlLocale(), {
      day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZoneName: 'shortOffset',
    })
  }

  const controller = new AbortController()
  async function sync () {
    if (syncing.value || action.value) return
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
      if (!pending.value) error.value = ''
    } catch {
      syncError.value = t('payment.syncError')
    } finally {
      syncing.value = false
    }
  }

  function close () {
    if (action.value) return
    if (pending.value && !elapsed.value) notifyInfo(t('payment.saved'))
    emit('close', booking.value)
  }

  async function submit (operation) {
    if (action.value || !pending.value || syncing.value) return
    if (performance.now() >= deadline.value) {
      elapsed.value = true
      await sync()
      return
    }
    const paying = operation === 'pay'
    if (paying && (shortfall.value || syncError.value)) return
    action.value = operation
    error.value = ''
    try {
      const response = await apiFetch(paying ? path + '/pay' : path, { method: paying ? 'POST' : 'DELETE' })
      const data = await response.json()
      if (response.ok) {
        notifySuccess(t(paying ? 'payment.confirmed' : 'map.messages.reservationCanceledAvailable'))
        emit('close', data.rezervacija || { ...booking.value, reservation_status: data.reservation_status })
        return
      }
      error.value = data.message || t(paying ? 'map.messages.paymentFailed' : 'map.messages.cancelReservationFailed')
    } catch {
      error.value = t('payment.unknown')
    }
    action.value = ''
    cancelDialog.value = false
    // A lost response or another tab may already have completed the transaction.
    await sync()
  }

  onMounted(sync)
  onBeforeUnmount(() => controller.abort())
</script>

<style scoped>
.checkout .checkout-card { overflow: hidden; overflow-wrap: anywhere; }
header { display: flex; flex: none; align-items: center; justify-content: space-between; padding: 14px 16px; border-bottom: 1px solid var(--er-stroke); }
header .v-card-title { white-space: normal; font-size: 1.28rem; font-weight: 800; padding: 0; }
.checkout .checkout-body { display: grid; align-content: start; gap: 16px; padding: 18px 22px; color: var(--er-text); }
.vehicle { display: grid; grid-template-columns: 96px 1fr; align-items: center; gap: 16px; }
.vehicle-photo { border-radius: 12px; }
.vehicle span, dt { color: var(--er-text-muted); }
.hold { background: var(--er-primary-soft); border-radius: 14px; padding: 12px 16px; }
.hold p, .funds p { font-size: .82rem; }
dl { display: grid; font-size: .9rem; gap: 8px; }
dl div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 2px 12px; }
dd { font-weight: 700; text-align: right; margin-inline-start: auto; }
.amount { border-top: 1px solid var(--er-stroke); padding-top: 12px; }
.amount div:first-child { font-size: 1.05rem; font-weight: 800; }
.amount div:first-child dt, .text-error dt { color: inherit; }
.funds { display: flex; flex-wrap: wrap; gap: 6px; }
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
