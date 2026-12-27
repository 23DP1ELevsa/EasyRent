<template>
  <article class="rental-vehicle" :class="{ 'rental-vehicle--compact': compact, 'is-inactive': !published }">
    <div class="rental-vehicle__visual">
      <VehicleListingPhoto :preview-photos="previewPhotos" :vehicle="vehicle" />
      <FavoriteButton v-if="!preview && !ownerListing" :id="vehicle.transportlidzeklis_id" class="rental-vehicle__favorite" />
      <span v-if="!ownerListing || (published && !vehicle.moderation_hidden_at)" class="rental-vehicle__status" :class="{ 'is-available': available }">
        <span aria-hidden="true" />{{ !published ? t('availability.unpublished') : available ? t(dated ? 'availability.availableForPeriod' : 'map.available') : t('map.busy') }}
      </span>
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
          <h3>{{ [vehicle.marka, vehicle.modelis].filter(Boolean).join(' ') || t('listing.untitled') }}</h3>
        </div>
        <RentalRates v-if="showDetails && vehicle.dienas_nomas_cena" class="rental-vehicle__price" :vehicle="vehicle" />
      </div>
      <div v-if="ownerListing" class="listing-metadata">
        <v-chip :color="publicationStatus(vehicle) === 'pieejams' ? 'primary' : undefined" size="small" variant="tonal">{{ t('listing.states.' + publicationStatus(vehicle)) }}</v-chip>
        <v-chip v-if="vehicle.moderation_hidden_at" color="warning" size="small" variant="tonal">{{ t('listing.moderated') }}</v-chip>
        <span><v-icon icon="mdi-eye-outline" size="16" /> {{ t('listing.viewCount', { count: number(vehicle.views_count) }) }}</span>
        <span v-if="vehicle.updated_at">{{ t('listing.updatedOn', { date: date(vehicle.updated_at) }) }}</span>
      </div>
      <p v-if="(ownerListing || !showDetails) && vehicle.published_at" class="listing-metadata">
        {{ t('listing.publishedOn', { date: date(vehicle.published_at) }) }}
      </p>
      <div v-if="showLocation && provider" class="rental-vehicle__location">
        <button
          v-if="!providerTrust"
          class="rental-vehicle__provider"
          :disabled="preview"
          type="button"
          @click="$emit('select-provider')"
        >
          <v-icon icon="mdi-storefront-outline" size="17" />{{ provider.name }}
        </button>
        <span v-if="preview" class="rental-vehicle__address">{{ [provider.address, provider.city].filter(Boolean).join(', ') }}</span>
        <AddressNavigation v-else class="rental-vehicle__address" v-bind="provider.pickupLocation">{{ [provider.address, provider.city].filter(Boolean).join(', ') }}</AddressNavigation>
      </div>
      <div class="rental-vehicle__details">
        <span v-for="detail in visibleDetails" :key="detail.label"><v-icon size="17">{{ detail.isRegistration ? 'mdi-card-text-outline' : detail.label === t('map.vehicleFields.gearbox') ? 'mdi-car-shift-pattern' : 'mdi-gas-station-outline' }}</v-icon><span><small>{{ detail.label }}</small>{{ detail.value }}</span></span>
        <span class="rental-vehicle__licence"><v-icon size="17">mdi-card-account-details-outline</v-icon><span><small>{{ t('vehicleLicence.category') }}</small>{{ licenceLabel(vehicle.vaditaja_apliecibas_kategorija) }}</span></span>
      </div>
      <RentalRates v-if="!showDetails && vehicle.dienas_nomas_cena" details :vehicle="vehicle" />
      <DepositSummary :compact="showDetails" :pricing="vehicle" />
      <ProviderTrustCard v-if="providerTrust" :profile="providerTrust" @profile="$emit('profile')" />
      <v-btn v-else-if="!showDetails && publicListing && vehicle.sniedzejs_id && route.path !== profilePath" :to="profileLink" variant="tonal">
        {{ t('trust.profile') }}
      </v-btn>
      <v-btn
        v-if="(canEdit && vehicle.statuss !== 'draft') || (canReserve && !showDetails)"
        class="calendar-link"
        color="primary"
        :disabled="preview"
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
        <ChatStartButton v-if="!showDetails && publicListing && canReserve" :vehicle-id="Number(vehicle.transportlidzeklis_id)" />
        <CompareVehicleButton v-if="publicListing" class="rental-vehicle__compare" :id="vehicle.transportlidzeklis_id" />
        <v-btn
          v-if="canReserve"
          color="primary"
          :disabled="preview || !published"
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
      <div v-if="!showDetails && publicListing && canReport">
        <ReportButton target="vehicle" :target-id="vehicle.transportlidzeklis_id" />
      </div>
    </div>
  </article>
</template>

<script setup>
  import { computed, shallowRef, watch } from 'vue'
  import { useRoute } from 'vue-router'
  import AddressNavigation from '@/components/AddressNavigation.vue'
  import VehicleListingPhoto from '@/components/VehicleListingPhoto.vue'
  import { companyFromCatalog } from '@/router/catalogHistory'
  import { buildCompanyRoute, MAP_ROUTE } from '@/router/paths'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { recordVehicleView } from '@/stores/vehicleSelection'
  import { publicationStatus, useVehicleLabels } from '@/utils/vehicleLabels'
  import ChatStartButton from './ChatStartButton.vue'
  import CompareVehicleButton from './CompareVehicleButton.vue'
  import DepositSummary from './DepositSummary.vue'
  import FavoriteButton from './FavoriteButton.vue'
  import ProviderTrustCard from './ProviderTrustCard.vue'
  import RentalRates from './RentalRates.vue'
  import ReportButton from './ReportButton.vue'

  const props = defineProps({
    vehicle: { type: Object, required: true },
    provider: { type: Object, default: null },
    details: { type: Array, default: () => [] },
    available: Boolean,
    dated: Boolean,
    showNext: Boolean,
    canReserve: Boolean,
    canEdit: Boolean,
    canReport: Boolean,
    ownerListing: Boolean,
    preview: Boolean,
    previewPhotos: { type: Array, default: null },
    compact: Boolean,
    showDetails: { type: Boolean, default: true },
    showReviews: { type: Boolean, default: true },
    showLocation: { type: Boolean, default: true },
  })
  defineEmits(['calendar', 'details', 'reviews', 'reserve', 'edit', 'select-provider', 'next', 'profile'])
  const route = useRoute()
  const { t, getIntlLocale, formatRating } = useLocale()
  const { typeLabel, licenceLabel, listingNotice } = useVehicleLabels()
  const published = computed(() => props.vehicle.statuss === 'pieejams')
  const publicListing = computed(() => !props.preview && !props.ownerListing && published.value && !props.vehicle.moderation_hidden_at)
  const dateFormatter = computed(() => new Intl.DateTimeFormat(getIntlLocale(), { dateStyle: 'medium', timeZone: 'Europe/Riga' }))
  const numberFormatter = computed(() => new Intl.NumberFormat(getIntlLocale()))
  const date = value => dateFormatter.value.format(new Date(value))
  const number = value => numberFormatter.value.format(value ?? 0)
  const notice = computed(() => props.canEdit && props.vehicle.statuss !== 'draft' ? listingNotice(props.vehicle) : '')
  const visibleDetails = computed(() => props.showDetails ? props.details.filter(detail => !detail.isRegistration).slice(0, 2) : props.details)
  const providerTrust = shallowRef(null)
  const profilePath = computed(() => buildCompanyRoute(props.vehicle.sniedzejs_id))
  const profileLink = computed(() => route.path === MAP_ROUTE ? companyFromCatalog(props.vehicle.sniedzejs_id) : profilePath.value)

  watch(() => !props.showDetails && publicListing.value && props.vehicle.transportlidzeklis_id, async (id, _, onCleanup) => {
    providerTrust.value = null
    if (!id) return
    recordVehicleView(id)
    const request = new AbortController()
    onCleanup(() => request.abort())
    try {
      const response = await apiFetch('/api/transport/' + id, { cache: 'no-store', signal: request.signal })
      if (response.ok) {
        const data = await response.json()
        if (!request.signal.aborted) providerTrust.value = data.provider_trust ?? null
      }
    } catch {
      // The public profile link remains available when the summary cannot be loaded.
    }
  }, { immediate: true })
</script>

<style scoped>
.calendar-link { min-height: 44px; height: auto; padding-block: 8px; }
.calendar-link :deep(.v-btn__content) { white-space: normal; }
.rental-vehicle { display: flex; flex-direction: column; min-width: 0; overflow: hidden; border: 1px solid var(--er-stroke); border-radius: var(--er-radius-lg); background: var(--er-surface); color: var(--er-text); box-shadow: var(--er-shadow-sm); }
.rental-vehicle.is-inactive { border-style: dashed; }
.rental-vehicle__visual { --vehicle-photo-ratio: 16 / 10; position: relative; }
.rental-vehicle--compact .rental-vehicle__visual { --vehicle-photo-height: clamp(150px, 42vw, 190px); }
.rental-vehicle__notice { color: rgb(var(--v-theme-warning)); font-size: .75rem; }
.listing-metadata { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; color: var(--er-text-muted); font-size: .8rem; }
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
.rental-vehicle__actions .rental-vehicle__compare { flex: 0 0 46px; }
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
