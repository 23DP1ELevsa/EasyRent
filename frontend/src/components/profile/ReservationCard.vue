<template>
  <article class="surface reservation-card" :class="{ 'reservation-card-unpaid': pending, 'reservation-card-history': history, archived: history && !paid }">
    <div class="summary">
      <VehicleListingPhoto
        v-if="photo"
        :alt="name"
        class="photo"
        compact
        :vehicle="item.transportlidzeklis"
      />
      <div v-else class="fallback"><v-icon icon="mdi-car-outline" size="32" /></div>
      <div>
        <small>#{{ item.rezervacija_id }} · {{ reservationCounterpartyName(item) }}</small>
        <h3>{{ name }}</h3>
        <span class="state" :class="{ paid, pending }">
          {{ status }}<template v-if="paid && item.maksajumi?.some(p => p.is_test)">{{ ' · ' + t('payment.testMode') }}</template>
        </span>
      </div>
      <strong class="amount">{{ formatPrice(item.kopa_summa) }}</strong>
    </div>
    <v-alert v-if="item.return_conflict" density="compact" type="warning" variant="tonal">
      {{ t('calendar.returnConflict') }}
    </v-alert>
    <dl>
      <div><dt>{{ t('payment.pickup') }}</dt><dd>{{ rigaDateTime(item.sakuma_laiks) }}</dd></div>
      <v-icon icon="mdi-arrow-right" size="18" />
      <div><dt>{{ t('payment.return') }}</dt><dd>{{ rigaDateTime(item.beigu_laiks) }}</dd></div>
    </dl>
    <template v-if="!compact">
      <div class="details">
        <p>{{ reservationVehicleDetails(item) }}</p>
        <p v-if="item.izveides_datums || item.rezervacijas_datums">{{ copy.reservations.bookedAt }} · {{ formatDateTime(item.izveides_datums || item.rezervacijas_datums) }}</p>
        <BookingPrice v-if="item.pricing_snapshot" :paid-until="formatDateTime(item.pricing_snapshot.paid_until)" :pricing="item.pricing_snapshot" />
      </div>
      <DepositPanel
        v-if="item.deposit"
        :read-only="Boolean(item.claim && !cancellationDeclined(item))"
        :record="item.deposit"
        :return-required="Boolean(item.return_required || item.faktiskais_sakums)"
        :role="provider ? 'provider' : 'client'"
        @changed="emit('sync')"
      />
      <p v-else-if="!item.pricing_snapshot" class="details">{{ t('deposit.title') }} · {{ t('deposit.not_required') }}</p>
      <AddressNavigation v-if="!provider && paid && item.pickup_location && !item.no_show_closed_at && !item.cancelled_at" v-bind="item.pickup_location" />
      <ReservationCalendarActions v-if="!provider" :booking="item" />
      <p v-if="paid && item.cancelled_at" class="details">
        {{ t('claims.booking_cancelled') }} · {{ formatDateTime(item.cancelled_at) }}
      </p>
      <ReservationDocuments :booking="item" :provider="provider" :target="target" @sync="emit('sync')">
        <template #additional-documents>
          <ClaimPanel
            v-if="paid && (item.can_cancel_paid || item.claim || (provider && (canReport || canClaim)))"
            :booking="item"
            :can-report="canReport"
            :initial-open="target === 'claim'"
            :role="provider ? 'provider' : 'client'"
            @changed="emit('sync')"
          />
        </template>
      </ReservationDocuments>
      <div class="d-flex align-center flex-wrap ga-2">
        <ChatStartButton :reservation-id="Number(item.rezervacija_id)" />
        <ReservationReview v-if="!provider && item.can_review" :booking="item" @changed="emit('sync')" />
        <v-btn
          v-if="item.invoice_available"
          color="primary"
          prepend-icon="mdi-download-outline"
          variant="tonal"
          @click="downloadInvoice(item.rezervacija_id)"
        >
          {{ copy.invoice.download }}
        </v-btn>
        <ReportButton target="user" :target-id="reservationCounterpartyId(item)" />
      </div>
    </template>
    <div v-if="pending" class="reservation-card-actions">
      <PaymentTimer :deadline="item.deadline" @sync="emit('sync')" />
      <template v-if="!provider">
        <v-btn color="primary" rounded="pill" variant="flat" @click="emit('resume', item.rezervacija_id)">{{ t('payment.resume') }}</v-btn>
        <v-btn v-if="!compact" color="error" variant="text" @click="emit('resume', item.rezervacija_id, true)">{{ copy.reservations.cancelReservation }}</v-btn>
      </template>
    </div>
  </article>
</template>
<script setup>
  import { computed } from 'vue'
  import { useRoute } from 'vue-router'
  import AddressNavigation from '@/components/AddressNavigation.vue'
  import BookingPrice from '@/components/BookingPrice.vue'
  import ChatStartButton from '@/components/ChatStartButton.vue'
  import ClaimPanel from '@/components/claims/ClaimPanel.vue'
  import { cancellationDeclined } from '@/components/claims/claims'
  import DepositPanel from '@/components/DepositPanel.vue'
  import { actTime as formatDateTime } from '@/components/handover/return'
  import PaymentTimer from '@/components/PaymentTimer.vue'
  import ReportButton from '@/components/ReportButton.vue'
  import ReservationCalendarActions from '@/components/ReservationCalendarActions.vue'
  import ReservationDocuments from '@/components/ReservationDocuments.vue'
  import VehicleListingPhoto from '@/components/VehicleListingPhoto.vue'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import { formatDateTime as rigaDateTime } from '@/utils/calendar'
  import { normalizeVehicleField, useVehicleLabels } from '@/utils/vehicleLabels'
  import { getVehicleImage } from '@/utils/vehicleVisuals'
  import { rentalState } from './bookings'
  import ReservationReview from './ReservationReview.vue'

  const props = defineProps({ item: { type: Object, required: true }, provider: Boolean, compact: Boolean, history: Boolean })
  const emit = defineEmits(['resume', 'sync'])
  const route = useRoute()
  const target = computed(() => route.query.booking === String(props.item.rezervacija_id) ? route.query.target : undefined)
  const { notifyError } = useNotifications()
  const { t, formatPrice } = useLocale()
  const { attributeLabel, typeLabel } = useVehicleLabels()
  const copy = computed(() => t('profile'))
  const photo = computed(() => getVehicleImage(props.item.transportlidzeklis))
  const name = computed(() => reservationVehicleName(props.item))
  const paid = computed(() => props.item.apmaksas_statuss === 'apmaksata')
  const canClaim = computed(() => props.item.return_signed_at && (!props.item.deposit || props.item.deposit.statuss === 'awaiting_return'))
  const canReport = computed(() => props.item.return_required && !props.item.cancelled_at && !props.item.faktiskais_sakums && !props.item.return_conflict
    && Date.parse(props.item.pricing_snapshot?.no_show?.deadline) <= Date.now())
  const pending = computed(() => !props.history && !paid.value)
  const status = computed(() => {
    if (pending.value) return copy.value.stats.awaitingPayment
    if (!paid.value) return t(props.item.reservation_status === 'cancelled' ? 'payment.cancelled' : 'payment.expiredLabel')
    if (props.item.cancelled_at) return t('calendar.cancelled')
    const state = rentalState(props.item, Date.now())
    if (state) return t('calendar.' + state) + ' · ' + copy.value.reservations.paid
    return props.history ? copy.value.reservations.historyDone + ' · ' + copy.value.reservations.paid : copy.value.reservations.paid
  })

  async function downloadInvoice (id) {
    try {
      const response = await apiFetch(`/api/rezervacijas/${id}/invoice`, { cache: 'no-store' })
      if (!response.ok) throw new Error(copy.value.invoice.error)
      const url = URL.createObjectURL(await response.blob())
      const link = document.createElement('a')
      link.href = url
      link.download = `EasyRent-${id}.html`
      link.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch {
      notifyError(copy.value.invoice.error)
    }
  }

  function reservationVehicleDetails (item) {
    const vehicle = item?.transportlidzeklis
    const snapshot = item?.transporta_snapshot
    if (!vehicle && !snapshot) return ''

    return [
      [copy.value.vehicleFields.type, typeLabel(snapshot ? snapshot.veids : vehicle?.veids?.nosaukums)],
      [copy.value.vehicleFields.gearbox, attributeLabel(normalizeVehicleField((snapshot || vehicle)?.atrumkarba))],
      [copy.value.vehicleFields.fuel, attributeLabel(normalizeVehicleField((snapshot || vehicle)?.degvielas_veids))],
      [copy.value.vehicleFields.registrationNumber, normalizeVehicleField(vehicle?.registracijas_numurs)],
    ].filter(([, value]) => value).map(([label, value]) => `${label}: ${value}`).join(' • ')
  }

  function reservationVehicleName (item) {
    const vehicle = item.transporta_snapshot || item.transportlidzeklis
    return [vehicle?.marka, vehicle?.modelis].filter(Boolean).join(' ') || t('vehicle.name')
  }

  function reservationCounterpartyId (item) {
    return props.provider ? item.klients?.persona?.persona_id : item.transportlidzeklis?.sniedzejs?.persona?.persona_id
  }

  function reservationCounterpartyName (item) {
    if (props.provider) {
      if (item?.klients?.persona_deleted) return copy.value.deletion.deletedClient
      const clientPersona = item?.klients?.persona
      const fullName = `${clientPersona?.vards || ''} ${clientPersona?.uzvards || ''}`.trim()
      return fullName || copy.value.roles.client
    }

    const provider = item?.transportlidzeklis?.sniedzejs
    if (provider?.persona_deleted) return copy.value.deletion.deletedProvider
    const providerPersona = provider?.persona
    const fullName = `${providerPersona?.vards || ''} ${providerPersona?.uzvards || ''}`.trim()
    return fullName || copy.value.roles.provider
  }
</script>
<style scoped>
.reservation-card { display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; padding: clamp(14px, 2vw, 22px); }
.reservation-card-unpaid { border-color: rgba(var(--v-theme-warning), .55) !important; }
.archived { border-style: dashed !important; background: var(--er-bg-soft) !important; }
.summary, dl, .reservation-card-actions { display: flex; align-items: center; gap: 14px; }
.summary { display: grid; grid-template-columns: auto 1fr auto; }
.photo, .fallback { width: clamp(88px, 10vw, 136px); aspect-ratio: 1.55; --vehicle-photo-ratio: 1.55; border-radius: 12px; }
.fallback { display: grid; place-items: center; background: var(--er-primary-soft); color: var(--er-primary-strong); }
h3, .amount { font-size: 1.2rem; font-weight: 800; }
small, dt, .details, .state { font-size: .85rem; color: var(--er-text-muted); }
.state { font-weight: 750; }
.paid { color: var(--er-primary-strong); }
.pending { color: rgb(var(--v-theme-warning)); }
dl { gap: clamp(10px, 2.5vw, 32px); }
dd { font-weight: 750; font-size: .95rem; }
.details { line-height: 1.6; }
.reservation-card-actions { flex-wrap: wrap; gap: 8px; border-top: 1px solid var(--er-stroke); padding-top: 12px; }
.payment-time { margin-right: auto; }
@media (max-width: 620px) {
  .summary { grid-template-columns: auto minmax(0, 1fr); gap: 4px 12px; }
  .photo, .fallback { width: 76px; aspect-ratio: 1; grid-row: span 2; }
  .amount, h3 { font-size: 1.05rem; }
  .amount { grid-column: 2; }
  dd { font-size: .88rem; }
  dl { justify-content: space-between; }
  .reservation-card-actions > * { width: 100%; }
}
</style>
