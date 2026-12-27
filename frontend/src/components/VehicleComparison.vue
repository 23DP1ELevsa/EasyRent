<template>
  <RentalDialog
    v-model="open"
    :is-mobile="mobile"
    :return-focus="returnFocus"
    :title="t('selection.comparison')"
    width="1080"
  >
    <v-alert v-if="failed" type="error" variant="tonal">
      {{ t('selection.loadError') }}
      <v-btn variant="text" @click="retry">{{ t('map.retry') }}</v-btn>
    </v-alert>
    <v-progress-linear v-if="loading && vehicles.length" :aria-label="t('app.loading')" color="primary" indeterminate />
    <EmptyState v-if="!loading && !failed && vehicles.length === 0" icon="mdi-compare-horizontal" :title="t('selection.emptyComparison')" />
    <template v-if="!failed && (vehicles.length > 0 || loading)">
      <div class="comparison-period">
        <RentalSearchPeriod v-model="comparisonPeriod" />
        <span>{{ comparisonPeriod ? comparisonPeriod.map(formatDateTime).join(' – ') : t('selection.selectPeriod') }}</span>
      </div>
      <ContentSkeleton
        v-if="loading && !vehicles.length"
        kind="vehicle"
        :count="comparedVehicleIds.length"
        :style="{ '--er-skeleton-columns': Math.min(comparedVehicleIds.length, mobile ? 2 : 3) }"
      />
      <template v-else-if="vehicles.length > 0">
        <p v-if="hasDifferences" class="comparison-hint">{{ t('selection.differences') }}</p>
        <p v-if="vehicles.length > 2" class="comparison-hint comparison-hint--mobile">{{ t('selection.scroll') }}</p>
        <div :aria-label="t('selection.comparison')" class="comparison-scroll" role="region" tabindex="0">
          <table :aria-label="t('selection.comparison')" class="comparison-table" :style="{ '--vehicle-columns': vehicles.length }">
            <colgroup>
              <col class="comparison-label">
              <col :span="vehicles.length">
            </colgroup>
            <thead>
              <tr>
                <td />
                <th v-for="vehicle in vehicles" :key="vehicle.transportlidzeklis_id" scope="col">
                  <VehicleListingPhoto compact :vehicle="vehicle" />
                  <div class="comparison-heading">
                    <span>{{ name(vehicle) }}</span>
                    <v-btn
                      :aria-label="t('selection.removeComparison') + ' · ' + name(vehicle)"
                      icon="mdi-close"
                      size="44"
                      variant="text"
                      @click="removeComparedVehicle(vehicle.transportlidzeklis_id)"
                    />
                  </div>
                  <div class="comparison-actions">
                    <v-btn :to="actionRoute(vehicle, 'details')" variant="outlined" @click="open = false">{{ t('map.vehicleDetails') }}</v-btn>
                    <v-btn :to="actionRoute(vehicle, 'calendar')" variant="tonal" @click="open = false">{{ t('calendar.public') }}</v-btn>
                    <v-btn v-if="canReserve" color="primary" :to="actionRoute(vehicle, 'reserve')" @click="open = false">{{ t('map.reserve') }}</v-btn>
                  </div>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in rows" :key="row.label" :class="{ 'has-differences': row.different }">
                <th scope="row">{{ row.label }}</th>
                <td v-for="(value, index) in row.values" :key="vehicles[index].transportlidzeklis_id">{{ value }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>
    </template>
  </RentalDialog>
</template>

<script setup>
  import ContentSkeleton from './ContentSkeleton.vue'
  import EmptyState from './EmptyState.vue'
  import { computed } from 'vue'
  import { vehicleActionRoute } from '@/router/paths'
  import { useLocale } from '@/stores/locale'
  import { comparedVehicleIds, comparisonPeriod, pruneComparedVehicles, removeComparedVehicle } from '@/stores/vehicleSelection'
  import { formatDateTime } from '@/utils/calendar'
  import { rateKeys } from '@/utils/contractRates'
  import { discountThresholdLabel, isVehicleAvailable } from '@/utils/rentalPricing'
  import { normalizeVehicleField, useVehicleLabels } from '@/utils/vehicleLabels'
  import RentalDialog from './RentalDialog.vue'
  import RentalSearchPeriod from './RentalSearchPeriod.vue'
  import { useSelectedVehicles } from './useSelectedVehicles'
  import VehicleListingPhoto from './VehicleListingPhoto.vue'

  defineProps({
    mobile: Boolean,
    canReserve: Boolean,
    returnFocus: { type: String, default: '#vehicle-selection-menu' },
  })
  const open = defineModel({ type: Boolean, required: true })
  const { t, formatPrice, formatRating, getIntlLocale } = useLocale()
  const { typeLabel, licenceLabel, attributeLabel } = useVehicleLabels()
  const { vehicles, loading, failed, retry } = useSelectedVehicles(open, comparedVehicleIds, {
    period: comparisonPeriod,
    onLoaded: pruneComparedVehicles,
  })

  const missing = '—'
  const name = vehicle => [vehicle.marka, vehicle.modelis].filter(Boolean).join(' ') || t('listing.untitled')
  const actionRoute = (vehicle, action) => vehicleActionRoute(vehicle.transportlidzeklis_id, action, action === 'details' ? null : comparisonPeriod.value)

  function discounts (vehicle) {
    const rules = vehicle.discounts_enabled ? vehicle.discounts || [] : []
    return rules.map(rule => `${discountThresholdLabel(rule, t)} · ${rule.percent}%`).join('\n') || t('selection.noDiscounts')
  }

  function rentalTerms (vehicle) {
    const billing = vehicle.daily_pricing_type === 'fixed'
      ? t('rental.fixedHint', { time: vehicle.daily_return_time?.slice(0, 5) })
      : t('rental.rolling')
    return [
      billing,
      vehicle.hourly_rental_enabled && `${t('rental.upTo', { n: vehicle.max_hourly_duration })}. ${t('rental.round')}`,
      vehicle.deposit_cents > 0 && (vehicle.deposit_terms || t('deposit.fixed')),
      ...rateKeys.filter(key => vehicle.papildu_tarifi?.[key])
        .map(key => `${t('documents.' + key)} · ${formatPrice(vehicle.papildu_tarifi[key])}`),
    ].filter(Boolean).join('\n\n')
  }

  function estimate (vehicle) {
    const price = vehicle.comparison?.estimate
    if (!price) return t('selection.estimateError')
    return [
      `${t(price.discount_percent ? 'deposit.discountedRental' : 'deposit.rental')} · ${formatPrice(price.rental_total)}`,
      vehicle.deposit_cents > 0 && `${t('payment.total')} · ${formatPrice(price.total)}`,
    ].filter(Boolean).join('\n')
  }

  function availability (vehicle) {
    if (comparisonPeriod.value) {
      return t(vehicle.comparison?.available ? 'availability.availableForPeriod' : 'selection.unavailableForPeriod')
    }
    return t(isVehicleAvailable(vehicle) ? 'map.available' : 'map.busy')
  }

  const rows = computed(() => {
    const number = new Intl.NumberFormat(getIntlLocale())
    return [
      ['selection.type', v => typeLabel(v.veids?.nosaukums)],
      ['rental.day', v => v.dienas_nomas_cena == null ? missing : formatPrice(v.dienas_nomas_cena)],
      ['rental.hour', v => v.hourly_rental_enabled ? formatPrice(v.hourly_price) : t('selection.hourlyDisabled')],
      ['rental.discountTitle', discounts],
      ['selection.availability', availability],
      ...(comparisonPeriod.value ? [['rental.subtotal', estimate]] : []),
      ['deposit.title', v => v.deposit_cents ? formatPrice(v.deposit_cents / 100) : t('deposit.not_required')],
      ['deposit.deductible', v => v.deductible_cents == null ? t('deposit.unset') : formatPrice(v.deductible_cents / 100)],
      ['vehicleLicence.category', v => licenceLabel(v.vaditaja_apliecibas_kategorija)],
      ['map.vehicleFields.gearbox', v => attributeLabel(normalizeVehicleField(v.atrumkarba))],
      ['map.vehicleFields.fuel', v => attributeLabel(normalizeVehicleField(v.degvielas_veids))],
      ['selection.rating', v => Number(v.atsauksmju_skaits) > 0 ? `${formatRating(v.videjais_vertejums)} / 5 (${number.format(v.atsauksmju_skaits)})` : `${missing} (0)`],
      ['selection.location', v => [v.pickup_location?.address, v.pickup_location?.city].filter(Boolean).join(', ')],
      ['selection.provider', v => [v.sniedzejs?.persona?.vards, v.sniedzejs?.persona?.uzvards].filter(Boolean).join(' ')],
      ['rental.terms', rentalTerms],
    ].map(([label, format]) => {
      const values = vehicles.value.map(vehicle => format(vehicle) || missing)
      return { label: t(label), values, different: new Set(values).size > 1 }
    })
  })
  const hasDifferences = computed(() => rows.value.some(row => row.different))
</script>

<style scoped>
.comparison-period { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; margin-block: 12px; }
.comparison-hint, .comparison-period span { color: var(--er-text-muted); font-size: .85rem; }
.comparison-hint { margin-bottom: 6px; }
.comparison-hint--mobile { display: none; }
.comparison-scroll { overflow-x: auto; border: 1px solid var(--er-stroke); border-radius: var(--er-radius-md); }
.comparison-table { --label-width: 154px; width: 100%; min-width: calc(var(--label-width) + var(--vehicle-columns) * 142px); table-layout: fixed; border-spacing: 0; font-size: .9rem; }
.comparison-label { width: var(--label-width); }
.comparison-table th, .comparison-table td { padding: 10px; text-align: start; vertical-align: top; border-inline-end: 1px solid var(--er-stroke); border-bottom: 1px solid var(--er-stroke); overflow-wrap: anywhere; }
.comparison-table tr > :last-child { border-inline-end: 0; }
.comparison-table tbody tr:last-child > * { border-bottom: 0; }
.comparison-table tr > :first-child { position: sticky; inset-inline-start: 0; z-index: 1; background: var(--er-surface); }
.comparison-table tbody td { white-space: pre-line; }
.comparison-table .has-differences > * { background: var(--er-primary-soft); }
.comparison-table .has-differences > th { background: var(--er-surface); color: var(--er-primary-strong); box-shadow: inset 3px 0 var(--er-primary-strong); }
.comparison-heading { display: flex; justify-content: space-between; align-items: center; gap: 4px; }
.comparison-heading .v-btn { flex: none; }
.comparison-actions { display: flex; gap: 6px; flex-wrap: wrap; }
.comparison-actions .v-btn { width: fit-content; max-width: 100%; min-width: 0; min-height: 44px; height: auto; padding: 7px 8px; }
.comparison-actions :deep(.v-btn__content) { white-space: normal; text-align: center; overflow-wrap: anywhere; }
@media (max-width: 767px) {
  .comparison-hint--mobile { display: block; }
  .comparison-table { --label-width: 82px; min-width: calc(var(--label-width) + var(--vehicle-columns) * 100px); font-size: .8rem; }
  .comparison-table th, .comparison-table td { padding: 6px; }
  .comparison-heading { flex-wrap: wrap; justify-content: end; }
  .comparison-heading span, .comparison-actions .v-btn { width: 100%; }
}
</style>
