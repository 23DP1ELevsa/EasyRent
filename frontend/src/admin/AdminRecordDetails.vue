<template>
  <div v-if="row">
    <div v-if="links.length > 0" class="record-links">
      <v-btn
        v-for="link in links"
        :key="link.title"
        append-icon="mdi-arrow-top-right"
        size="small"
        :to="link.to"
        variant="tonal"
      >
        {{ link.title }}
      </v-btn>
    </div>
    <dl class="record-fields">
      <template v-for="field in fields" :key="field.key">
        <div>
          <dt>{{ label(field.label) }}</dt>
          <dd v-if="field.format === 'changes' && field.read(row)">
            <ul class="value-list">
              <li v-for="(value, key) in field.read(row)" :key="key">
                <strong>{{ label(changeLabels[key] || 'details') }}</strong> {{ changeValue(key, value) }}
              </li>
            </ul>
          </dd>
          <dd v-else-if="['state', 'lifecycle'].includes(field.format)">
            <v-chip :color="stateColor(field.read(row))" size="small" variant="tonal">{{ format(field.read(row), field.format) }}</v-chip>
          </dd>
          <dd v-else>{{ format(field.read(row), field.format) }}</dd>
        </div>
      </template>
    </dl>
    <ClaimPanel
      v-if="section === 'claims'"
      :key="row.rezervacija_id"
      :booking="row.rezervacija"
      role="admin"
      @changed="$emit('changed', $event)"
    />
    <template v-if="section === 'deposits'">
      <DepositSummary v-if="row.rezervacija?.pricing_snapshot" class="mb-3" :pricing="row.rezervacija.pricing_snapshot" total />
      <DepositPanel :read-only="Boolean(row.rezervacija?.claim && !cancellationDeclined(row.rezervacija))" :record="row" role="admin" @changed="$emit('changed', $event)" />
      <v-btn v-if="row.rezervacija?.claim" class="mt-2" :to="recordLink('claims', row.rezervacija_id)" variant="tonal">{{ label('claims') }}</v-btn>
      <p v-for="refund in row.rezervacija?.maksajumi?.[0]?.refunds" :key="refund.stripe_refund_id" class="mt-2 text-body-2">
        {{ date(refund.requested_at) }} · {{ format(refund.amount_cents / 100, 'money') }} · {{ format(refund.status, 'refund') }}
      </p>
    </template>
    <DepositSummary v-if="section === 'payments' && row.rezervacija?.pricing_snapshot" :pricing="row.rezervacija.pricing_snapshot" total />

    <template v-if="section === 'payments'">
      <p v-for="refund in row.refunds" :key="refund.stripe_refund_id" class="mt-2 text-body-2">
        {{ date(refund.refunded_at || refund.requested_at) }} · {{ format(refund.amount_cents / 100, 'money') }} · {{ format(refund.status, 'refund') }}
      </p>
    </template>

    <template v-if="section === 'bookings'">
      <p v-for="payment in row.maksajumi" :key="payment.maksajums_id" class="mb-2">
        {{ label('payments') }} #{{ payment.maksajums_id }} · {{ format(payment.statuss, 'state') }} ·
        {{ label(payment.is_test == null ? 'legacy' : payment.is_test ? 'test' : 'live') }} · {{ format(payment.summa, 'money') }}
        <template v-if="payment.refund_status"> · {{ label('payment.refund') }} · {{ format(payment.refund_status, 'refund') }}</template>
      </p>
      <p v-if="row.deposit?.error_code" class="text-error">{{ format(row.deposit.error_code, 'deposit') }}</p>
      <p v-if="row.claim" class="mb-2">{{ label('claims') }} · {{ format(claimStatus(row), 'claim') }}</p>
      <BookingPrice v-if="row.pricing_snapshot" :paid-until="date(row.pricing_snapshot.paid_until)" :pricing="row.pricing_snapshot" />
      <ReservationDocuments :key="row.rezervacija_id" :booking="row" class="mt-3" />
      <AdminBookingActivity :key="row.rezervacija_id" :booking="row" />
    </template>

    <template v-if="section === 'users' && details">
      <div class="record-links">
        <v-btn
          v-for="name in related"
          :key="name"
          size="small"
          :to="{ path: sectionPath(name), query: { persona_id: row.persona_id } }"
          variant="tonal"
        >
          {{ label(name) }} ({{ number(details[name]) }})
        </v-btn>
      </div>
      <h3>{{ label('restrictionHistory') }}</h3>
      <p v-if="details.restrictions.data.length === 0" class="text-medium-emphasis mb-3">{{ label('empty') }}</p>
      <div v-for="restriction in details.restrictions.data" :key="restriction.ierobezojums_id" class="restriction-item">
        <div class="d-flex align-center justify-space-between flex-wrap ga-2">
          <strong>{{ status(restriction.veids) }} · #{{ restriction.ierobezojums_id }}</strong>
          <v-chip :color="restriction.active ? 'warning' : undefined" size="small" variant="tonal">
            {{ status(restriction.active ? 'active' : restriction.atcelts_at ? 'revoked' : 'expired') }}
          </v-chip>
        </div>
        <p><strong v-if="restriction.iemesla_kods">{{ status(restriction.iemesla_kods) }} · </strong>{{ restriction.iemesls }}</p>
        <div class="text-caption">{{ date(restriction.sakuma_laiks) }} — {{ restriction.beigu_laiks ? date(restriction.beigu_laiks) : status('indefinite') }}</div>
        <div class="text-caption">{{ label('administratorId') }} #{{ restriction.administrators_id }}</div>
        <template v-if="restriction.atcelts_at">
          <div class="text-caption">{{ label('revokedAt') }} {{ date(restriction.atcelts_at) }} · #{{ restriction.atcela_persona_id }}</div>
          <div>{{ label('revokeReason') }} · {{ restriction.atcelsanas_iemesls }}</div>
        </template>
        <v-btn
          v-if="restriction.active"
          color="warning"
          size="small"
          variant="text"
          @click="$emit('revoke', restriction)"
        >{{ label('revoke') }}</v-btn>
      </div>
      <v-pagination
        v-if="details.restrictions.last_page > 1"
        density="compact"
        :length="details.restrictions.last_page"
        :model-value="details.restrictions.current_page"
        :total-visible="4"
        @update:model-value="$emit('restriction-page', $event)"
      />
    </template>

    <template v-if="section === 'vehicles' && details">
      <v-btn v-if="row.sniedzejs?.persona?.persona_id" size="small" :to="recordLink('users', row.sniedzejs.persona.persona_id)" variant="tonal">
        {{ label('owner') }} #{{ row.sniedzejs.persona.persona_id }}
      </v-btn>
      <RentalRates details :vehicle="row" />
      <VehiclePhotos :key="row.transportlidzeklis_id" admin :vehicle-id="row.transportlidzeklis_id" />
    </template>

    <template v-if="section === 'reports' && details">
      <h3 class="mt-3">{{ label('target') }}</h3>
      <p v-if="!details.target" class="text-medium-emphasis">{{ status('unavailable') }}</p>
      <template v-else-if="row.objekta_veids === 'message'">
        <dl class="record-fields mt-2">
          <div>
            <dt>{{ label('messageSender') }}</dt>
            <dd>
              <RouterLink v-if="details.target.sender" :to="recordLink('users', details.target.sender.persona_id)">
                {{ format(details.target.sender, 'person') }} · #{{ details.target.sender.persona_id }}
              </RouterLink>
              <template v-else>—</template>
            </dd>
          </div>
          <div><dt>{{ label('messageSentAt') }}</dt><dd>{{ date(details.target.sent_at) }}</dd></div>
          <div v-if="details.target.vehicle_name || details.target.vehicle_id">
            <dt>{{ label('vehicle') }}</dt>
            <dd>
              <RouterLink v-if="details.target.vehicle_id" :to="recordLink('vehicles', details.target.vehicle_id)">
                {{ details.target.vehicle_name || '#' + details.target.vehicle_id }}
              </RouterLink>
              <template v-else>{{ details.target.vehicle_name }}</template>
            </dd>
          </div>
          <div v-if="details.target.reservation_id">
            <dt>{{ label('bookingId') }}</dt>
            <dd><RouterLink :to="recordLink('bookings', details.target.reservation_id)">#{{ details.target.reservation_id }}</RouterLink></dd>
          </div>
          <div v-if="details.target.body" class="message-body">
            <dt>{{ status('message') }}</dt><dd>{{ details.target.body }}</dd>
          </div>
        </dl>
        <ChatPhoto v-if="details.target.photo_url" :key="details.target.photo_url" :url="details.target.photo_url" />
      </template>
      <template v-else>
        <p v-if="row.objekta_veids === 'user'">{{ format(details.target, 'person') }} · {{ details.target.epasts || '—' }}</p>
        <p v-if="row.objekta_veids === 'vehicle'">{{ format(details.target, 'vehicle') }} · {{ format(details.target.sniedzejs?.persona, 'person') }}</p>
        <p v-if="row.objekta_veids === 'review'">{{ format(details.target.vertejums, 'rating') }} · {{ details.target.komentars || '—' }}</p>
        <v-btn class="mt-2" size="small" :to="recordLink(targetSection, row.objekta_id)" variant="tonal">
          {{ label('openDetails') }} #{{ row.objekta_id }}
        </v-btn>
      </template>
    </template>
  </div>
</template>

<script setup>
  import { computed } from 'vue'
  import BookingPrice from '@/components/BookingPrice.vue'
  import ChatPhoto from '@/components/ChatPhoto.vue'
  import ClaimPanel from '@/components/claims/ClaimPanel.vue'
  import { cancellationDeclined, claimStatus } from '@/components/claims/claims'
  import DepositPanel from '@/components/DepositPanel.vue'
  import DepositSummary from '@/components/DepositSummary.vue'
  import RentalRates from '@/components/RentalRates.vue'
  import VehiclePhotos from '@/components/VehiclePhotos.vue'
  import AdminBookingActivity from './AdminBookingActivity.vue'
  import { stateColor, useAdminFormat } from './format'
  import { recordLink, sectionPath, sections } from './sections'

  const props = defineProps({
    section: { type: String, required: true },
    row: { type: Object, default: null },
    details: { type: Object, default: null },
  })
  defineEmits(['revoke', 'restriction-page', 'changed'])
  const { label, format, date, status, number } = useAdminFormat()
  const related = ['bookings', 'vehicles', 'reviews', 'reports', 'audit']
  const targetSection = computed(() => ({ user: 'users', vehicle: 'vehicles', review: 'reviews' })[props.row?.objekta_veids])
  const changeLabels = { nosaukums: 'categoryName', tips: 'slug', veids: 'restrictionType', ierobezojums_id: 'id', iemesla_kods: 'reason',
                         beigu_laiks: 'end', atcelts_at: 'revokedAt', moderation_hidden_at: 'visibility', deactivated_at: 'status', statuss: 'status' }

  const links = computed(() => {
    const { row, section } = props
    const result = []
    function add (name, id, key = name) {
      if (id) result.push({ title: label(key) + ' #' + id, to: recordLink(name, id) })
    }
    function list (name, query) {
      result.push({ title: label(name), to: { path: sectionPath(name), query } })
    }
    if (section === 'bookings') {
      for (const payment of row.maksajumi || []) add('payments', payment.maksajums_id)
      if (row.claim) add('claims', row.rezervacija_id)
      if (row.deposit) add('deposits', row.rezervacija_id)
      list('bookings', { vehicle_id: row.transportlidzeklis_id })
    }
    if (['claims', 'payments', 'deposits'].includes(section)) add('bookings', row.rezervacija_id)
    if (['bookings', 'claims', 'payments', 'deposits', 'reviews'].includes(section)) {
      const rental = row.rezervacija || row
      add('users', rental.klients?.persona?.persona_id, 'client')
      add('users', rental.transportlidzeklis?.sniedzejs?.persona?.persona_id, 'provider')
      add('vehicles', rental.transportlidzeklis_id || rental.transportlidzeklis?.transportlidzeklis_id)
    }
    if (section === 'categories') list('vehicles', { category: row.veids_id })
    if (section === 'vehicles') {
      add('categories', row.veids_id)
      for (const name of ['bookings', 'reviews']) list(name, { vehicle_id: row.transportlidzeklis_id })
    }
    if (section === 'reports') add('users', row.persona_id, 'reporter')
    if (section === 'audit') {
      add('users', row.administrators_id, 'administrator')
      const target = { user: 'users', vehicle: 'vehicles', review: 'reviews', report: 'reports', category: 'categories', claim: 'claims', deposit: 'deposits' }[row.objekta_veids]
      if (target) add(target, row.objekta_id)
    }
    return result
  })

  const fields = computed(() => {
    const record = sections[props.section]
    const result = [...record.columns, ...(record.details ?? [])]
    if (props.section === 'vehicles') {
      result.push(
        { key: 'adrese', label: 'address', read: row => row.adrese },
        { key: 'registracijas_numurs', label: 'plate', read: row => row.registracijas_numurs },
        { key: 'moderation_reason', label: 'reason', read: row => row.moderation_reason },
      )
    }
    return result
  })

  function changeValue (key, value) {
    if (['statuss', 'veids', 'iemesla_kods'].includes(key)) return value ? status(value) : '—'
    if (key === 'moderation_hidden_at') return value ? date(value) : status('visible')
    if (key === 'deactivated_at') return value ? date(value) : status('active')
    if (key === 'beigu_laiks') return value ? date(value) : status('indefinite')
    if (key === 'atcelts_at') return date(value)
    return format(value)
  }
</script>

<style scoped>
.record-fields { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 20px; margin: 0 0 16px; }
.record-fields > div { min-width: 0; padding-bottom: 9px; border-bottom: 1px solid var(--er-stroke); }
.message-body { grid-column: 1 / -1; }
dt { color: var(--er-text-muted); font-size: .75rem; font-weight: 750; margin-bottom: 3px; }
dd { margin: 0; overflow-wrap: anywhere; white-space: pre-wrap; }
h3 { font: 700 1rem/1.3 var(--er-display-font); margin-bottom: 12px; }
.record-links { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 20px; }
.record-links .v-btn { max-width: 100%; height: auto; min-height: 34px; padding-block: 6px; }
.record-links :deep(.v-btn__content) { white-space: normal; }
.restriction-item { display: grid; gap: 4px; border: 1px solid var(--er-stroke); border-radius: 12px; padding: 12px; margin-bottom: 8px; overflow-wrap: anywhere; }
.restriction-item .v-btn { justify-self: start; }
.value-list { list-style: none; padding: 0; }
.value-list strong { display: block; color: var(--er-text-muted); font-size: .72rem; }
@media (max-width: 480px) { .record-fields { grid-template-columns: 1fr; gap: 8px; } }
</style>
