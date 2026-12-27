<template>
  <article class="rental-vehicle" :class="{ 'rental-vehicle--compact': compact, 'is-inactive': vehicle.statuss === 'neaktivs' }">
    <div class="rental-vehicle__visual">
      <VehicleListingPhoto :vehicle="vehicle" />
      <FavoriteButton class="rental-vehicle__favorite" :id="vehicle.transportlidzeklis_id" />
      <span class="rental-vehicle__status" :class="{ 'is-available': available }"><span aria-hidden="true" />{{ available ? t(dated ? 'availability.availableForPeriod' : 'map.available') : vehicle.statuss === 'neaktivs' ? t('availability.unpublished') : t('map.busy') }}</span>
      <button
        v-if="showReviews && Number(vehicle.atsauksmju_skaits) > 0"
        :aria-label="t('map.reviews')"
        class="rental-vehicle__rating"
        type="button"
        @click="$emit('reviews')"
      >
        <v-icon color="amber-darken-2" size="17">mdi-star</v-icon>{{ formatRating(vehicle.videjais_vertejums) }} <span>({{ vehicle.atsauksmju_skaits }})</span>
      </button>
    </div>
    <div class="rental-vehicle__body">
      <div class="rental-vehicle__headline">
        <div>
          <div v-if="vehicle.veids?.nosaukums" class="rental-vehicle__type">{{ typeLabel(vehicle.veids.nosaukums) }}</div>
          <h3>{{ vehicle.marka }} {{ vehicle.modelis }}</h3>
        </div>
        <RentalRates v-if="showDetails" class="rental-vehicle__price" :vehicle="vehicle" />
      </div>
      <div v-if="showLocation && provider" class="rental-vehicle__location">
        <button class="rental-vehicle__provider" type="button" @click="$emit('select-provider')">
          <v-icon icon="mdi-storefront-outline" size="17" />{{ provider.name }}
        </button>
        <AddressNavigation class="rental-vehicle__address" v-bind="provider.pickupLocation">{{ [provider.address, provider.city].filter(Boolean).join(', ') }}</AddressNavigation>
      </div>
      <div class="rental-vehicle__details">
        <span v-for="detail in visibleDetails" :key="detail.label"><v-icon size="17">{{ detail.isRegistration ? 'mdi-card-text-outline' : detail.label === t('map.vehicleFields.gearbox') ? 'mdi-car-shift-pattern' : 'mdi-gas-station-outline' }}</v-icon><span><small>{{ detail.label }}</small>{{ detail.value }}</span></span>
        <span class="rental-vehicle__licence"><v-icon size="17">mdi-card-account-details-outline</v-icon><span><small>{{ t('vehicleLicence.category') }}</small>{{ licenceLabel(vehicle.vaditaja_apliecibas_kategorija) }}</span></span>
      </div>
      <RentalRates v-if="!showDetails" details :vehicle="vehicle" />
      <DepositSummary :compact="showDetails" :pricing="vehicle" />
      <v-btn
        v-if="canEdit || (canReserve && !showDetails)"
        class="calendar-link"
        color="primary"
        prepend-icon="mdi-calendar-month-outline"
        rounded="pill"
        variant="tonal"
        @click="$emit('calendar')"
      >{{ t(canEdit ? 'calendar.owner' : 'calendar.public') }}</v-btn>
      <v-btn
        v-if="showNext && !available && vehicle.statuss !== 'neaktivs'"
        class="calendar-link"
        rounded="pill"
        variant="text"
        @click="$emit('next')"
      >
        {{ t('availability.next') }}
      </v-btn>
      <p v-if="notice" class="rental-vehicle__notice">{{ notice }}</p>
      <div class="rental-vehicle__actions">
        <v-btn v-if="showDetails" rounded="pill" variant="outlined" @click="$emit('details')">{{ t('map.vehicleDetails') }}</v-btn>
        <v-btn
          v-if="canReserve"
          color="primary"
          :disabled="vehicle.statuss === 'neaktivs'"
          rounded="pill"
          @click="$emit('reserve')"
        >{{ t('map.reserve') }}</v-btn>
        <v-btn
          v-if="canEdit"
          color="primary"
          rounded="pill"
          variant="tonal"
          @click="$emit('edit')"
        >{{ t('map.edit') }}</v-btn>
      </div>
    </div>
  </article>
</template>

<script setup>
  import { computed } from 'vue'
  import FavoriteButton from './FavoriteButton.vue'
  import DepositSummary from './DepositSummary.vue'
  import AddressNavigation from '@/components/AddressNavigation.vue'
  import VehicleListingPhoto from '@/components/VehicleListingPhoto.vue'
  import { useLocale } from '@/stores/locale'
  import { useVehicleLabels } from '@/utils/vehicleLabels'
  import RentalRates from './RentalRates.vue'

  const props = defineProps({
    vehicle: { type: Object, required: true },
    provider: { type: Object, default: null },
    details: { type: Array, default: () => [] },
    available: Boolean,
    dated: Boolean,
    showNext: Boolean,
    canReserve: Boolean,
    canEdit: Boolean,
    compact: Boolean,
    showDetails: { type: Boolean, default: true },
    showReviews: { type: Boolean, default: true },
    showLocation: { type: Boolean, default: true },
  })
  defineEmits(['calendar', 'details', 'reviews', 'reserve', 'edit', 'select-provider', 'next'])
  const { t, formatRating } = useLocale()
  const { typeLabel, licenceLabel, listingNotice } = useVehicleLabels()
  const notice = computed(() => props.canEdit ? listingNotice(props.vehicle) : '')
  const visibleDetails = computed(() => props.showDetails ? props.details.filter(detail => !detail.isRegistration).slice(0, 2) : props.details)
</script>

<style scoped>
.calendar-link { min-height: 44px; height: auto; padding-block: 8px; }
.calendar-link :deep(.v-btn__content) { white-space: normal; }
.rental-vehicle { display: flex; flex-direction: column; min-width: 0; overflow: hidden; border: 1px solid var(--er-stroke); border-radius: var(--er-radius-lg); background: var(--er-surface); color: var(--er-text); box-shadow: var(--er-shadow-sm); }
.rental-vehicle.is-inactive { border-style: dashed; }
.rental-vehicle__visual { --vehicle-photo-ratio: 16 / 10; position: relative; }
.rental-vehicle--compact .rental-vehicle__visual { --vehicle-photo-height: clamp(150px, 42vw, 190px); }
.rental-vehicle__notice { color: rgb(var(--v-theme-warning)); font-size: .75rem; }
.rental-vehicle__favorite { position: absolute; right: 12px; top: 10px; }
.rental-vehicle__status { position: absolute; display: flex; align-items: center; gap: 6px; top: 14px; left: 14px; max-width: calc(100% - 78px); padding: 7px 10px; border: 1px solid var(--er-stroke); border-radius: 999px; background: var(--er-surface); color: var(--er-text-muted); font-size: .7rem; font-weight: 800; box-shadow: var(--er-shadow-sm); }
.rental-vehicle__status > span { width: 6px; height: 6px; border-radius: 50%; background: currentcolor; }
.rental-vehicle__status.is-available { color: var(--er-primary-strong); }
.rental-vehicle__body { display: flex; flex: 1; flex-direction: column; gap: 10px; padding: 16px; }
.rental-vehicle__headline { display: flex; flex-wrap: wrap; align-items: start; justify-content: space-between; gap: 4px 10px; }
.rental-vehicle__headline > div:first-child { flex: 1 1 115px; min-width: 0; }
.rental-vehicle__type { margin-bottom: 3px; color: var(--er-primary-strong); font-size: .75rem; font-weight: 800; overflow-wrap: anywhere; }
h3 { overflow-wrap: anywhere; font-size: 1.16rem; font-weight: 800; line-height: 1.25; }
.rental-vehicle__location { display: flex; flex-wrap: wrap; align-items: center; gap: 0 12px; }
.rental-vehicle__provider { max-width: 100%; display: inline-flex; align-items: center; gap: 6px; min-height: 44px; color: var(--er-primary-strong); font-size: .82rem; font-weight: 800; text-align: start; overflow-wrap: anywhere; cursor: pointer; }
.rental-vehicle__provider:hover { text-decoration: underline; text-underline-offset: 3px; }
.rental-vehicle__provider .v-icon { flex-shrink: 0; }
.rental-vehicle__address { color: var(--er-text-muted); font-size: .78rem; }
.rental-vehicle__details { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 9px; }
.rental-vehicle__details > span { display: flex; align-items: center; gap: 7px; color: var(--er-text); font-size: .8rem; overflow-wrap: anywhere; }
.rental-vehicle__details .v-icon { flex-shrink: 0; color: var(--er-text-muted); }
.rental-vehicle__details small { display: block; color: var(--er-text-muted); font-size: .69rem; }
.rental-vehicle__licence { grid-column: 1 / -1; }
.rental-vehicle__rating { position: absolute; right: 12px; bottom: 12px; display: flex; align-items: center; gap: 4px; min-height: 44px; padding-inline: 9px; border: 1px solid var(--er-stroke); border-radius: 999px; background: var(--er-surface); color: var(--er-text); font-size: .8rem; font-weight: 800; cursor: pointer; }
.rental-vehicle__rating span { color: var(--er-text-muted); font-weight: 500; }
.rental-vehicle__price { align-self: center; max-width: 100%; color: var(--er-text); line-height: 1.15; overflow-wrap: anywhere; }
.rental-vehicle__price strong { font-family: var(--er-display-font); font-size: 1.25rem; font-weight: 800; }
.rental-vehicle__price span { color: var(--er-text-muted); font-size: .72rem; white-space: nowrap; }
.rental-vehicle__actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: auto; padding-top: 4px; }
.rental-vehicle__actions .v-btn { flex: 1 1 110px; height: auto; min-height: 46px; padding: 8px 10px; line-height: 1.3; max-width: 100%; border-radius: 999px; }
.rental-vehicle__actions .v-btn--variant-outlined { border-color: var(--er-stroke-strong); }
.rental-vehicle__actions :deep(.v-btn__content) { white-space: normal; }
.rental-vehicle--compact .rental-vehicle__body { padding: 14px; gap: 8px; }
.rental-vehicle--compact h3 { font-size: 1.1rem; }
@media (max-width: 767px) {
  .rental-vehicle { border-radius: var(--er-radius-md); }
  .rental-vehicle__visual { --vehicle-photo-ratio: 16 / 9; }
  .rental-vehicle__body { padding: 14px; }
  .rental-vehicle__price { display: grid; justify-items: end; gap: 2px; color: var(--er-secondary); }
  .rental-vehicle__price strong { font-size: 1.32rem; }
  .rental-vehicle__details > span { font-size: .86rem; }
  .rental-vehicle__details small, .rental-vehicle__status, .rental-vehicle__price span { font-size: .76rem; }
  .rental-vehicle__provider, .rental-vehicle__address { font-size: .875rem; }
  .rental-vehicle__actions :deep(.v-btn__content) { overflow-wrap: anywhere; }
}
</style>
