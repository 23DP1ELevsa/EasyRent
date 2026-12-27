<template>
  <div class="company-page">
    <section id="provider-profile" class="company-banner">
      <v-container>
        <v-btn class="company-back-btn" variant="text" @click="returnToCatalog(router)">
          <v-icon start>mdi-arrow-left</v-icon>{{ t('ux.backToCatalog') }}
        </v-btn>
        <template v-if="company && !loading && !errorText">
          <div class="company-hero">
            <div class="company-identity">
              <ProviderAvatar :name="company.name" :size="mobile ? 56 : 80" :src="company.photo_url" />
              <div>
                <h1>{{ company.name }}</h1>
                <div class="d-flex flex-wrap ga-2 align-center">
                  <ProviderVerificationBadge show-unverified :status="company.verification_status" />
                  <ReportButton v-if="user && Number(providerId) !== companyId" target="user" :provider-id="companyId" />
                </div>
                <AddressNavigation v-if="pickupLocation?.address" class="mt-2" v-bind="pickupLocation">
                  {{ [pickupLocation.address, pickupLocation.city].filter(Boolean).join(' · ') }}
                </AddressNavigation>
                <ChatStartButton v-if="(!user || isClient) && vehicles.some(vehicle => vehicle.statuss === 'pieejams')" class="mt-3" :vehicles="vehicles" />
              </div>
            </div>
            <dl class="company-hero__stats">
              <div v-for="[label, value] in trustMetrics" :key="label" class="metric-pill">
                <dt>{{ t('trust.' + label) }}</dt>
                <dd>{{ value }}</dd>
              </div>
            </dl>
          </div>

        </template>
        <ContentSkeleton v-else-if="loading" class="company-banner-skeleton" :count="1" kind="card" :label="copy.loadingCompany" />
        <h1 v-else class="company-banner__title">{{ t('trust.profile') }}</h1>
      </v-container>
    </section>
    <v-container class="company-content">
      <div v-if="loading" class="company-catalog">
        <ContentSkeleton :count="1" kind="form" />
        <ContentSkeleton class="company-card-skeleton" kind="vehicle" :label="copy.loadingCompany" />
      </div>
      <v-alert v-else-if="errorText" type="error" variant="tonal">
        {{ errorText }} <v-btn variant="text" v-if="Number.isFinite(companyId) && companyId > 0" @click="loadTransport()">{{ t('map.retry') }}</v-btn>
      </v-alert>
      <EmptyState v-else-if="!company" icon="mdi-car-outline" :title="copy.noVehicles">
        <v-btn variant="text" @click="returnToCatalog(router)">{{ t('ux.backToCatalog') }}</v-btn>
      </EmptyState>
      <div v-else class="company-catalog" :class="{ 'company-catalog--empty': !vehicles.length }">
        <aside v-if="vehicles.length" :aria-label="copy.filters" class="company-controls">
          <div class="company-toolbar d-flex justify-end flex-wrap ga-2 mb-3">
            <RentalSearchPeriod v-model="searchPeriod" />
            <v-btn color="primary" variant="tonal" @click="showFilters = !showFilters">
              <v-icon start>{{ showFilters ? 'mdi-filter-minus' : 'mdi-filter-plus' }}</v-icon>
              {{ showFilters ? copy.closeFilters : copy.filters }}
              <span v-if="activeVehicleFilterCount" class="company-filter-count">{{ activeVehicleFilterCount }}</span>
            </v-btn>
            <v-btn color="primary" variant="tonal" @click="showSorting = !showSorting">
              <v-icon start>{{ showSorting ? 'mdi-sort-variant-remove' : 'mdi-sort-variant' }}</v-icon>
              {{ showSorting ? copy.closeSorting : copy.sort }}
            </v-btn>
          </div>

          <v-expand-transition>
            <v-card v-if="showFilters" class="mb-4 company-panel-card">
              <v-card-text class="pb-2">
                <v-row dense>
                  <v-col cols="12">
                    <v-text-field
                      v-model="vehicleFilters.q"
                      clearable
                      density="compact"
                      :label="copy.filterLabels.search"
                      variant="outlined"
                    />
                  </v-col>
                  <v-col cols="12">
                    <v-select
                      v-model="vehicleFilters.typeId"
                      clearable
                      density="compact"
                      item-title="title"
                      item-value="value"
                      :items="vehicleTypeOptions"
                      :label="copy.filterLabels.type"
                      variant="outlined"
                    />
                  </v-col>
                  <v-col class="mb-4" cols="12">
                    <h3 class="text-subtitle-2 mb-2">{{ t('vehicleLicence.category') }}</h3>
                    <DrivingLicenceFilters v-model="vehicleFilters.licenceCategories" />
                  </v-col>
                  <v-col cols="12">
                    <v-select
                      v-model="vehicleFilters.gearbox"
                      clearable
                      density="compact"
                      item-title="title"
                      item-value="value"
                      :items="gearboxOptions"
                      :label="copy.filterLabels.gearbox"
                      variant="outlined"
                    />
                  </v-col>
                  <v-col cols="12">
                    <v-select
                      v-model="vehicleFilters.fuel"
                      clearable
                      density="compact"
                      item-title="title"
                      item-value="value"
                      :items="fuelOptions"
                      :label="copy.filterLabels.fuel"
                      variant="outlined"
                    />
                  </v-col>
                  <v-col cols="6">
                    <v-text-field
                      v-model.number="vehicleFilters.minPrice"
                      density="compact"
                      :label="copy.filterLabels.minPrice"
                      min="0"
                      type="number"
                      variant="outlined"
                    />
                  </v-col>
                  <v-col cols="6">
                    <v-text-field
                      v-model.number="vehicleFilters.maxPrice"
                      density="compact"
                      :label="copy.filterLabels.maxPrice"
                      min="0"
                      type="number"
                      variant="outlined"
                    />
                  </v-col>
                  <v-col class="d-flex align-center" cols="12">
                    <v-switch
                      v-model="vehicleFilters.onlyAvailable"
                      density="compact"
                      hide-details
                      inset
                      :label="copy.filterLabels.onlyAvailable"
                    />
                  </v-col>
                  <v-col class="d-flex justify-end" cols="12">
                    <v-btn class="toolbar-secondary-btn" size="default" variant="text" @click="resetVehicleFilters">{{ copy.clear }}</v-btn>
                  </v-col>
                </v-row>
              </v-card-text>
            </v-card>
          </v-expand-transition>

          <v-expand-transition>
            <v-card v-if="showSorting" class="mb-4 company-panel-card">
              <v-card-text class="pb-2">
                <v-row dense>
                  <v-col cols="12">
                    <v-select
                      v-model="vehicleSorting.sortBy"
                      density="compact"
                      item-title="title"
                      item-value="value"
                      :items="sortOptions"
                      :label="copy.sortBy"
                      variant="outlined"
                    />
                  </v-col>
                  <v-col class="d-flex align-center justify-end" cols="12">
                    <v-btn class="toolbar-secondary-btn" size="default" variant="text" @click="resetVehicleSorting">{{ copy.resetSorting }}</v-btn>
                  </v-col>
                </v-row>
              </v-card-text>
            </v-card>
          </v-expand-transition>

        </aside>
        <section :aria-label="copy.vehiclesTitle" class="company-results">
          <div class="company-results__heading">
            <h2>{{ copy.vehiclesTitle }}</h2>
            <v-chip color="primary" variant="tonal">{{ filteredSortedVehicles.length }}/{{ vehicles.length }}</v-chip>
          </div>
          <div v-if="searchPeriod" class="d-flex flex-wrap ga-2 align-center mb-3">
            <v-btn :aria-label="t('availability.clear')" class="calendar-link" prepend-icon="mdi-close" variant="tonal" @click="searchPeriod = null">
              {{ searchPeriod.map(formatDateTime).join(' – ') }}
            </v-btn>
            <v-btn
              v-if="alternativeVehicles.length > 0"
              class="calendar-link"
              color="primary"
              variant="text"
              @click="nextVehicles = alternativeVehicles"
            >
              {{ t('availability.otherPeriods') }}
            </v-btn>
          </div>
          <ContentSkeleton v-if="periodBusy" class="company-card-skeleton" kind="vehicle" />
          <v-alert v-else-if="periodFailed" type="error" variant="tonal">
            {{ t('availability.error') }} <v-btn variant="text" @click="refreshPeriod()">{{ t('map.retry') }}</v-btn>
          </v-alert>
          <EmptyState v-else-if="vehicles.length === 0" icon="mdi-car-outline" :title="copy.noVehicles">
            <v-btn variant="text" @click="returnToCatalog(router)">{{ t('ux.backToCatalog') }}</v-btn>
          </EmptyState>
          <EmptyState v-else-if="filteredSortedVehicles.length === 0" icon="mdi-magnify-close" :title="copy.noVehiclesByFilter" :description="t('ux.noMatchesHint')">
            <v-btn color="primary" variant="tonal" @click="resetVehicleFilters(); searchPeriod = null">{{ copy.clear }}</v-btn>
          </EmptyState>
          <div v-else class="vehicles-grid">
            <v-card
              v-for="vehicle in filteredSortedVehicles"
              :key="vehicle.transportlidzeklis_id"
              class="vehicle-card"
              variant="outlined"
            >
              <div class="vehicle-card__visual">
                <VehicleListingPhoto :vehicle="vehicle" />
                <v-chip class="vehicle-card__status" :color="isVehicleAvailable(vehicle) ? 'primary' : undefined" size="small" variant="flat">{{ availabilityLabel(vehicle) }}</v-chip>
              </div>
              <v-card-text>
                <div class="vehicle-card__name">
                  {{ vehicle.marka }} {{ vehicle.modelis }}
                </div>
                <div class="vehicle-card__type">
                  {{ typeLabel(vehicle.veids?.nosaukums) || copy.typeNotProvided }}
                </div>
                <div class="vehicle-card__details mb-2">
                  <div
                    v-for="detail in buildVehicleDetails(vehicle)"
                    :key="detail.label"
                    class="vehicle-detail-chip"
                  >
                    <span class="vehicle-detail-chip__label">{{ detail.label }}:</span>
                    <span class="vehicle-detail-chip__value">{{ detail.value }}</span>
                  </div>
                </div>
                <p v-if="isOwnVehicle(vehicle) && listingNotice(vehicle)" class="vehicle-notice mb-2">{{ listingNotice(vehicle) }}</p>
                <DepositSummary class="mb-2" :pricing="vehicle" />
                <div class="vehicle-card__price">
                  <RentalRates details :vehicle="vehicle" />
                </div>
                <div v-if="Number(vehicle.atsauksmju_skaits || 0) > 0" class="vehicle-rating mb-2">
                  <v-rating
                    active-color="amber"
                    empty-icon="mdi-star-outline"
                    full-icon="mdi-star"
                    half-increments
                    length="5"
                    :model-value="Number(vehicle.videjais_vertejums || 0)"
                    readonly
                    size="small"
                  />
                  <span class="text-caption opacity-80">
                    {{ formatRating(vehicle.videjais_vertejums) }} ({{ Number(vehicle.atsauksmju_skaits || 0) }})
                  </span>
                </div>
                <div class="vehicle-card__actions">
                  <FavoriteButton :id="vehicle.transportlidzeklis_id" />
                  <CompareVehicleButton v-if="vehicle.statuss === 'pieejams' && !vehicle.moderation_hidden_at" :id="vehicle.transportlidzeklis_id" />
                  <v-btn
                    v-if="vehicle.statuss === 'pieejams'"
                    size="small"
                    variant="outlined"
                    @click="detailVehicle = vehicle"
                  >{{ t('map.vehicleDetails') }}</v-btn>
                  <v-btn
                    v-if="!user || isClient || isOwnVehicle(vehicle)"
                    class="calendar-link"
                    color="primary"
                    prepend-icon="mdi-calendar-month-outline"
                    size="small"
                    variant="tonal"
                    @click="bookingFlow.openCalendar(vehicle, isOwnVehicle(vehicle) ? vehicles : [], isOwnVehicle(vehicle) ? null : searchFields())"
                  >{{ t(isOwnVehicle(vehicle) ? 'calendar.owner' : 'calendar.public') }}</v-btn>
                  <v-btn
                    v-if="!searchPeriod && !isVehicleAvailable(vehicle) && vehicle.statuss !== 'neaktivs'"
                    class="calendar-link"
                    size="small"
                    variant="text"
                    @click="nextVehicles = [vehicle]"
                  >{{ t('availability.next') }}</v-btn>
                  <v-btn size="small" variant="tonal" @click="openReviews(vehicle)">
                    {{ copy.reviews }}
                  </v-btn>
                  <v-btn
                    v-if="isClient"
                    color="primary"
                    :disabled="vehicle.statuss === 'neaktivs'"
                    size="small"
                    @click="openReservation(vehicle)"
                  >
                    {{ copy.reserve }}
                  </v-btn>
                  <v-btn
                    v-else-if="isProvider && isOwnVehicle(vehicle)"
                    size="small"
                    variant="tonal"
                    @click="vehicleManager?.openEditVehicle(vehicle)"
                  >
                    {{ copy.edit }}
                  </v-btn>
                  <ReportButton v-if="user && !isOwnVehicle(vehicle)" target="vehicle" :target-id="vehicle.transportlidzeklis_id" />
                </div>
              </v-card-text>
            </v-card>
          </div>
        </section>
      </div>

      <BookingFlow ref="bookingFlow" :guest="!user" @changed="reloadAvailability" @finished="reloadAvailability" />
      <NextRentalPeriod
        v-if="nextVehicles.length > 0"
        :can-select="!user || isClient"
        :period="searchPeriod"
        :vehicles="nextVehicles"
        @close="nextVehicles = []"
        @select="useNextPeriod"
      />

      <VehicleManager
        v-if="isProvider && providerId"
        ref="vehicleManager"
        :is-mobile="mobile"
        :provider-id="Number(providerId)"
        :transport-items="transportItems"
        :type-options="typeOptions"
        @changed="loadTransport"
      />

      <ProviderReviews
        v-if="company && !loading && !errorText"
        :key="company.id"
        :can-report="Boolean(user)"
        :provider-id="company.id"
      />

      <RentalDialog
        :is-mobile="mobile"
        :model-value="!!detailVehicle"
        :title="t('map.vehicleDetails')"
        width="600"
        @update:model-value="detailVehicle = null"
      >
        <RentalVehicleCard
          v-if="detailVehicle"
          :available="isVehicleAvailable(detailVehicle)"
          :can-report="Boolean(user) && !isOwnVehicle(detailVehicle)"
          :can-reserve="isClient || !user"
          :dated="!!searchPeriod"
          :details="listingDetails(detailVehicle)"
          :show-details="false"
          :show-location="false"
          :vehicle="detailVehicle"
          @calendar="bookingFlow.openCalendar(detailVehicle, [], searchFields()); detailVehicle = null"
          @profile="showProviderProfile"
          @reserve="openReservation(detailVehicle); detailVehicle = null"
          @reviews="openReviews(detailVehicle); detailVehicle = null"
        />
      </RentalDialog>

      <VehicleReviewsDialog v-if="reviewVehicle" :key="reviewVehicle.transportlidzeklis_id" :user="user" :vehicle="reviewVehicle" @close="reviewVehicle = null" />
    </v-container>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useDisplay } from 'vuetify'
import ChatStartButton from '@/components/ChatStartButton.vue'
import ContentSkeleton from '@/components/ContentSkeleton.vue'
import EmptyState from '@/components/EmptyState.vue'
import { returnToCatalog } from '@/router/catalogHistory'
import AddressNavigation from '@/components/AddressNavigation.vue'
import BookingFlow from '@/components/BookingFlow.vue'
import CompareVehicleButton from '@/components/CompareVehicleButton.vue'
import DepositSummary from '@/components/DepositSummary.vue'
import DrivingLicenceFilters from '@/components/DrivingLicenceFilters.vue'
import NextRentalPeriod from '@/components/NextRentalPeriod.vue'
import RentalSearchPeriod from '@/components/RentalSearchPeriod.vue'
import { useAvailabilitySearch } from '@/components/useAvailabilitySearch'
import RentalRates from '@/components/RentalRates.vue'
import RentalDialog from '@/components/RentalDialog.vue'
import RentalVehicleCard from '@/components/RentalVehicleCard.vue'
import VehicleManager from '@/components/VehicleManager.vue'
import FavoriteButton from '@/components/FavoriteButton.vue'
import ReportButton from '@/components/ReportButton.vue'
import ProviderAvatar from '@/components/ProviderAvatar.vue'
import ProviderReviews from '@/components/ProviderReviews.vue'
import ProviderVerificationBadge from '@/components/ProviderVerificationBadge.vue'
import VehicleListingPhoto from '@/components/VehicleListingPhoto.vue'
import VehicleReviewsDialog from '@/components/VehicleReviewsDialog.vue'
import { AUTH_ROUTE } from '@/router/paths'
import { apiFetch, getStoredUser } from '@/services/auth'
import { fetchVehicleTypes } from '@/services/vehicleTypes'
import { useLocale } from '@/stores/locale'
import { comparisonPeriod } from '@/stores/vehicleSelection'
import { formatDate, formatDateTime, localFields } from '@/utils/calendar'
import { useNotifications } from '@/stores/notifications'
import { countActiveRentalFilters, createRentalFilters, matchesDrivingLicence, normalizePriceFilter } from '@/utils/rentalFilters'
import { useVehicleLabels } from '@/utils/vehicleLabels'
import { formatReplyTime } from '@/utils/trust'

const route = useRoute()
const router = useRouter()
const { width } = useDisplay()
const mobile = computed(() => width.value < 768)
const { t, getIntlLocale, formatRating } = useLocale()
const { attributeLabel, typeLabel, licenceLabel, listingNotice, buildVehicleDetails: listingDetails } = useVehicleLabels()
const { notifyError, notifySuccess, notifyWarning, notifyInfo } = useNotifications()
const copy = computed(() => t('company'))
const intlLocale = computed(() => getIntlLocale())
const number = computed(() => new Intl.NumberFormat(intlLocale.value))

// Lapas pamatstāvoklis: kompānija, transports un rezervācijas dialogi.
const user = ref(getStoredUser())
const loading = ref(true)
const errorText = ref('')
const transportItems = ref([])
const transportTypes = ref([])
const bookingFlow = ref(null)
const vehicleManager = ref(null)
const detailVehicle = ref(null)
const reviewVehicle = ref(null)
const company = ref(null)
const trustMetrics = computed(() => [
  ['rating', company.value.average_rating === null ? t('trust.noRating') : formatRating(company.value.average_rating) + '/5'],
  ['reviews', number.value.format(company.value.review_count)],
  ['completed', number.value.format(company.value.completed_rentals)],
  ['since', company.value.member_since ? formatDate(company.value.member_since) : '—'],
  ...(company.value.average_reply_seconds == null ? [] : [['replyTime', formatReplyTime(company.value.average_reply_seconds, intlLocale.value)]]),
])

const snackbar = ref({ show: false, text: '', color: 'error' })

watch(
  () => snackbar.value.show,
  visible => {
    if (!visible || !snackbar.value.text) return

    if (snackbar.value.color === 'success') {
      notifySuccess(snackbar.value.text)
    } else if (snackbar.value.color === 'warning') {
      notifyWarning(snackbar.value.text)
    } else if (snackbar.value.color === 'info') {
      notifyInfo(snackbar.value.text)
    } else {
      notifyError(snackbar.value.text)
    }

    snackbar.value = { ...snackbar.value, show: false }
  }
)

const companyId = computed(() => Number(route.params.id))
const nextVehicles = ref([])
const { period: searchPeriod, eligible, busy: periodBusy, failed: periodFailed, refresh: refreshPeriod,
  contains, isAvailable: isVehicleAvailable, fields: searchFields, reload: reloadAvailability } = useAvailabilitySearch(loadTransport, companyId)
watch(searchPeriod, period => { comparisonPeriod.value = period })
const isClient = computed(() => user.value?.loma === 'klients')
const isProvider = computed(() => user.value?.loma === 'pakalpojumu_sniedzejs')
const providerId = computed(() =>
  user.value?.pakalpojumuSniedzejs?.sniedzejs_id || user.value?.pakalpojumu_sniedzejs?.sniedzejs_id || null
)
const showFilters = ref(true)
const showSorting = ref(true)

const vehicleFilters = ref(createRentalFilters())
const activeVehicleFilterCount = computed(() => countActiveRentalFilters(vehicleFilters.value))

const vehicleSorting = ref({
  sortBy: 'availability_desc',
})

const sortOptions = computed(() => copy.value.sortOptions)
const typeOptions = computed(() => {
  const source = transportTypes.value.length ? transportTypes.value : vehicleTypeOptions.value
  return source.map(type => ({ title: typeLabel(type.nosaukums || type.title), value: type.veids_id || type.value }))
})

// Kompānijas transporta saraksts ar filtru un kārtošanas loģiku.
const vehicles = computed(() =>
  transportItems.value.filter(item => Number(item.sniedzejs_id) === companyId.value)
)
const pickupLocation = computed(() => vehicles.value[0]?.pickup_location)

// Resume a guest's selection once the client and the current listing are loaded.
watch([bookingFlow, isClient, vehicles], ([flow, client, listings]) => {
  const rental = window.history.state?.rental
  if (!rental || !flow || !client || !listings.length) return
  window.history.replaceState({ ...window.history.state, rental: null }, '')
  const vehicle = listings.find(item => item.transportlidzeklis_id === rental.id)
  if (vehicle && Number.isFinite(rental.start) && rental.start > 0 && rental.end > rental.start && rental.end < 253402214400000) {
    flow.open(vehicle, [localFields(rental.start), localFields(rental.end)])
  }
}, { flush: 'post' })

const vehicleTypeOptions = computed(() => {
  const map = new Map()
  vehicles.value.forEach(vehicle => {
    const typeId = vehicle.veids_id
    if (!typeId || map.has(typeId)) return
    map.set(typeId, {
      title: typeLabel(vehicle.veids?.nosaukums) || t('vehicle.typeWithId', { id: typeId }),
      value: typeId,
    })
  })
  return Array.from(map.values())
})

const gearboxOptions = computed(() => {
  const map = new Map()
  vehicles.value.forEach(vehicle => {
    const value = normalizeVehicleField(vehicle.atrumkarba)
    if (!value || map.has(value)) return
    map.set(value, { title: attributeLabel(value), value })
  })
  return Array.from(map.values())
})

const fuelOptions = computed(() => {
  const map = new Map()
  vehicles.value.forEach(vehicle => {
    const value = normalizeVehicleField(vehicle.degvielas_veids)
    if (!value || map.has(value)) return
    map.set(value, { title: attributeLabel(value), value })
  })
  return Array.from(map.values())
})

const filteredVehicles = computed(() => {
  const q = (vehicleFilters.value.q || '').trim().toLowerCase()
  const minPrice = normalizePriceFilter(vehicleFilters.value.minPrice)
  const maxPrice = normalizePriceFilter(vehicleFilters.value.maxPrice)

  return vehicles.value.filter(vehicle => {
    if (!matchesDrivingLicence(vehicle, vehicleFilters.value.licenceCategories)) return false
    if (q) {
      const haystack = `${vehicle.marka || ''} ${vehicle.modelis || ''}`.toLowerCase()
      if (!haystack.includes(q)) return false
    }

    if (vehicleFilters.value.typeId && vehicle.veids_id !== vehicleFilters.value.typeId) {
      return false
    }

    if (vehicleFilters.value.gearbox && normalizeVehicleField(vehicle.atrumkarba) !== vehicleFilters.value.gearbox) {
      return false
    }

    if (vehicleFilters.value.fuel && normalizeVehicleField(vehicle.degvielas_veids) !== vehicleFilters.value.fuel) {
      return false
    }

    const price = Number(vehicle.dienas_nomas_cena || 0)
    if (minPrice !== null && price < minPrice) {
      return false
    }
    if (maxPrice !== null && price > maxPrice) {
      return false
    }

    return true
  })
})

const alternativeVehicles = computed(() => eligible.value && !periodBusy.value
  ? filteredVehicles.value.filter(vehicle => vehicle.statuss !== 'neaktivs' && !contains(vehicle))
  : [])

const filteredSortedVehicles = computed(() => {
  const sorted = filteredVehicles.value.filter(vehicle => contains(vehicle)
    && (!vehicleFilters.value.onlyAvailable || isVehicleAvailable(vehicle)))
  const sortBy = vehicleSorting.value.sortBy

  sorted.sort((a, b) => {
    if (sortBy === 'price_asc') {
      return Number(a.dienas_nomas_cena || 0) - Number(b.dienas_nomas_cena || 0)
    }

    if (sortBy === 'price_desc') {
      return Number(b.dienas_nomas_cena || 0) - Number(a.dienas_nomas_cena || 0)
    }

    if (sortBy === 'brand_asc') {
      return `${a.marka || ''} ${a.modelis || ''}`.localeCompare(`${b.marka || ''} ${b.modelis || ''}`, intlLocale.value)
    }

    if (sortBy === 'brand_desc') {
      return `${b.marka || ''} ${b.modelis || ''}`.localeCompare(`${a.marka || ''} ${a.modelis || ''}`, intlLocale.value)
    }

    const availableDiff = Number(isVehicleAvailable(b)) - Number(isVehicleAvailable(a))
    if (availableDiff !== 0) return availableDiff
    return Number(a.dienas_nomas_cena || 0) - Number(b.dienas_nomas_cena || 0)
  })

  return sorted
})

function normalizeVehicleField(value) {
  if (value === null || value === undefined) return ''
  const normalized = String(value).trim()
  return normalized && normalized !== '-' ? normalized : ''
}

function buildVehicleDetails(vehicle) {
  return [
    { label: t('vehicleLicence.category'), value: licenceLabel(vehicle.vaditaja_apliecibas_kategorija) },
    { label: copy.value.vehicleFields.gearbox, value: attributeLabel(normalizeVehicleField(vehicle?.atrumkarba)) },
    { label: copy.value.vehicleFields.fuel, value: attributeLabel(normalizeVehicleField(vehicle?.degvielas_veids)) },
    { label: copy.value.vehicleFields.registrationNumber, value: normalizeVehicleField(vehicle?.registracijas_numurs) },
  ].filter(detail => detail.value)
}

function isOwnVehicle(vehicle) {
  return Boolean(providerId.value && Number(vehicle?.sniedzejs_id) === Number(providerId.value))
}

function openReservation(vehicle) {
  if (!user.value) {
    snackbar.value = { show: true, text: copy.value.loginToReserve, color: 'error' }
    router.push(AUTH_ROUTE)
    return
  }

  if (!isClient.value) {
    snackbar.value = { show: true, text: copy.value.clientOnly, color: 'error' }
    return
  }

  bookingFlow.value.open(vehicle, searchFields())
}

function useNextPeriod (vehicle, fields) {
  nextVehicles.value = []
  bookingFlow.value.openCalendar(vehicle, [], fields)
}

function availabilityLabel (vehicle) {
  if (vehicle.statuss === 'neaktivs') return t('availability.unpublished')
  if (!isVehicleAvailable(vehicle)) return copy.value.notAvailable
  return searchPeriod.value ? t('availability.availableForPeriod') : copy.value.available
}

function openReviews (vehicle) {
  reviewVehicle.value = vehicle
}

function showProviderProfile () {
  detailVehicle.value = null
  document.getElementById('provider-profile')?.scrollIntoView()
}

function resetVehicleFilters() {
  vehicleFilters.value = createRentalFilters()
  searchPeriod.value = null
}

function resetVehicleSorting() {
  vehicleSorting.value = {
    sortBy: 'availability_desc',
  }
}

let transportRequest

async function loadTransport({ quiet = false } = {}) {
  const background = quiet && !loading.value && !errorText.value
  transportRequest?.abort()
  if (!Number.isFinite(companyId.value) || companyId.value <= 0) {
    loading.value = false
    errorText.value = copy.value.invalidId
    return
  }

  if (!background) {
    loading.value = true
    errorText.value = ''
  }

  // Ielādē izvēlētās kompānijas transportu.
  const controller = new AbortController()
  transportRequest = controller
  try {
    const options = {
      signal: controller.signal,
      cache: 'no-store',
    }
    const [response, profileResponse] = await Promise.all([
      apiFetch(`/api/transport?sniedzejs_id=${companyId.value}&statuss=pieejams&include_periods=0`, options),
      background ? null : apiFetch(`/api/providers/${companyId.value}`, options),
    ])
    if (controller.signal.aborted) return
    if (profileResponse && !profileResponse.ok) {
      errorText.value = t(profileResponse.status === 404 ? 'trust.missingProfile' : 'trust.profileError')
      return
    }
    const data = await response.json()
    const profile = profileResponse ? await profileResponse.json() : null
    if (controller.signal.aborted) return

    if (!response.ok) {
      if (!background) errorText.value = data?.message || t('map.messages.loadTransportFailed')
      return
    }

    transportItems.value = data
    if (profile) company.value = profile
  } catch {
    if (!controller.signal.aborted && !background) errorText.value = t('map.messages.loadTransportError')
  } finally {
    if (transportRequest === controller) loading.value = false
  }
}

async function loadTransportTypes() {
  try {
    transportTypes.value = await fetchVehicleTypes()
  } catch {
    transportTypes.value = []
  }
}

watch(companyId, () => {
  reviewVehicle.value = null
  company.value = null
  detailVehicle.value = null
  transportItems.value = []
  void loadTransport()
}, { immediate: true })
onMounted(loadTransportTypes)

function handleUserUpdated (event) {
  user.value = event.detail
}

onMounted(() => window.addEventListener('user-updated', handleUserUpdated))
onBeforeUnmount(() => {
  transportRequest?.abort()
  window.removeEventListener('user-updated', handleUserUpdated)
})

</script>

<style scoped>
.company-page { min-height: calc(100vh - 72px); color: var(--er-text); background: var(--er-page-bg); }
.company-page :deep(.v-container) { max-width: 1280px; padding-inline: 20px; }
.company-banner { background: var(--er-night); color: var(--er-night-text); padding: 24px 0 56px; }
.company-back-btn { color: var(--er-night-muted); margin-left: -16px; margin-bottom: 20px; border-radius: 999px; font-size: .875rem; }
.company-back-btn:hover { color: var(--er-primary); }
.company-hero { display: grid; gap: 32px; }
.company-hero h1, .company-banner__title { font-family: var(--er-display-font); font-size: clamp(1.8rem, 5vw, 3rem); font-weight: 900; letter-spacing: -.025em; line-height: 1.1; margin-bottom: 10px; overflow-wrap: anywhere; }
.company-identity { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: start; gap: 12px 18px; }
.company-identity .v-avatar { font-weight: 800; }
.company-hero__stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; max-width: 760px; }
.metric-pill { display: grid; align-content: start; gap: 6px; border: 1px solid var(--er-night-border); padding: 18px; border-radius: 18px; min-width: 0; }
.metric-pill dd { color: var(--er-primary); font-family: var(--er-display-font); font-size: clamp(1rem, 2.8vw, 1.45rem); font-weight: 800; line-height: 1.2; overflow-wrap: anywhere; }
.metric-pill dt { font-size: .8rem; color: var(--er-night-muted); line-height: 1.4; }
.company-content { padding-block: 48px 72px; }
.company-banner-skeleton { max-width: 600px; min-height: 124px; }
.company-banner-skeleton :deep(.v-skeleton-loader) { background: var(--er-night); border-color: var(--er-night-border); }
.company-banner-skeleton :deep(.v-skeleton-loader__bone) { background: var(--er-night-border); }
.company-card-skeleton { --er-skeleton-columns: 2; --er-skeleton-gap: 24px; }
@media (min-width: 1500px) { .company-card-skeleton { --er-skeleton-columns: 3; } }
@media (max-width: 959px) { .company-card-skeleton { --er-skeleton-columns: 1; } }
@media (max-width: 699px) { .company-card-skeleton { --er-skeleton-image-ratio: 16 / 10; } }
.company-catalog { display: grid; grid-template-columns: minmax(250px, 300px) minmax(0, 1fr); align-items: start; gap: 32px; }
.company-controls { background: var(--er-surface-strong); border: 1px solid var(--er-stroke); border-radius: 26px; padding: 24px; box-shadow: var(--er-shadow-sm); min-width: 0; }
.company-toolbar { justify-content: flex-start !important; gap: 8px !important; margin-bottom: 20px !important; }
.company-toolbar :deep(.v-btn) { border-radius: 999px; min-width: 0; font-size: .7rem; flex: 1 1 auto; padding-inline: 10px; }
.company-panel-card { background: transparent; color: var(--er-text); border: 0; border-radius: 0; box-shadow: none; overflow: visible; }
.company-panel-card :deep(.v-card-text) { padding: 0; }
.company-panel-card :deep(.v-row) { margin-inline: -4px; }
.company-panel-card :deep(.v-col) { padding-inline: 4px; }
.toolbar-secondary-btn { border-radius: 999px; font-size: .75rem; }
.company-results { min-width: 0; }
.company-results__heading { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; margin: 0 0 24px; }
.company-results__heading h2 { font-family: var(--er-display-font); font-size: 1.875rem; font-weight: 900; letter-spacing: -.025em; }
.vehicles-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 24px; }
.vehicle-card { border: 1px solid var(--er-stroke) !important; border-radius: 26px; color: var(--er-text); background: var(--er-surface-strong); box-shadow: var(--er-shadow-sm); transition: transform .2s ease, box-shadow .2s ease; overflow: hidden; }
.vehicle-card:hover { transform: translateY(-4px); box-shadow: var(--er-shadow-md); }
.vehicle-card__visual { position: relative; overflow: hidden; background: var(--er-panel-soft); }
.vehicle-card__visual :deep(img) { transition: transform .5s ease; }
.vehicle-card:hover .vehicle-card__visual :deep(img) { transform: scale(1.05); }
.vehicle-notice { color: rgb(var(--v-theme-warning)); font-size: .8rem; }
.company-filter-count { margin-inline-start: 8px; font-weight: 700; }
.vehicle-card__status { position: absolute; top: 16px; left: 16px; max-width: calc(100% - 32px); height: auto; min-height: 24px; padding-block: 4px; font-weight: 800; border-radius: 999px; }
.vehicle-card__status :deep(.v-chip__content) { white-space: normal; }
.calendar-link { min-height: 44px; height: auto; max-width: 100%; padding-block: 8px; }
.calendar-link :deep(.v-btn__content) { white-space: normal; overflow-wrap: anywhere; }
.vehicle-card :deep(.v-card-text) { padding: 20px; }
.vehicle-card__name { font-family: var(--er-display-font); font-size: 1.25rem; font-weight: 800; line-height: 1.2; overflow-wrap: anywhere; margin-bottom: 8px; }
.vehicle-card__type { color: var(--er-primary); text-transform: uppercase; font-size: .7rem; font-weight: 800; letter-spacing: .08em; margin-bottom: 12px; }
.vehicle-card__price { font-family: var(--er-display-font); font-size: 1.35rem; font-weight: 900; margin: 12px 0; }
.vehicle-card__details { display: flex; flex-wrap: wrap; gap: 6px; }
.vehicle-detail-chip { display: inline-flex; gap: 4px; max-width: 100%; padding: 5px 8px; border-radius: 9px; background: var(--er-panel-soft); color: var(--er-text-muted); font-size: .7rem; line-height: 1.4; overflow-wrap: anywhere; }
.vehicle-detail-chip__label { font-weight: 500; }
.vehicle-detail-chip__value { overflow-wrap: anywhere; }
.vehicle-card__actions { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--er-stroke); }
.vehicle-card__actions > .v-chip { display: none; }
.vehicle-card__actions :deep(.v-btn) { border-radius: 999px; font-weight: 800; }
.vehicle-card__actions :deep(.v-btn:last-child) { margin-left: auto; }
.vehicle-rating { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; color: var(--er-text-muted); }
@media (min-width: 1500px) { .vehicles-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (max-width: 959px) {
 .company-catalog { grid-template-columns: minmax(220px, 260px) minmax(0, 1fr); gap: 24px; }
 .vehicles-grid { grid-template-columns: minmax(0, 1fr); }
 .company-controls { padding: 20px; }
}
@media (max-width: 699px) {
 .company-page :deep(.v-container) { padding-inline: 16px; }
 .company-banner { padding: 16px 0 32px; }
 .company-hero { gap: 24px; }
 .metric-pill { padding: 14px 10px; gap: 8px; border-radius: 14px; }
 .company-hero__stats { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
 .company-content { padding-block: 28px 48px; }
 .company-catalog { grid-template-columns: minmax(0, 1fr); gap: 28px; }
 .company-controls { padding: 20px; }
 .company-toolbar :deep(.v-btn) { flex: 0 1 auto; padding-inline: 14px; font-size: .75rem; }
 .company-results__heading { margin-bottom: 20px; }
 .company-results__heading h2 { font-size: 1.5rem; }
 .vehicle-card__visual { --vehicle-photo-ratio: 16 / 10; }
}
@media (prefers-reduced-motion: reduce) { .vehicle-card, .vehicle-card__visual :deep(img) { transition: none; } }
.company-catalog--empty { grid-template-columns: minmax(0, 1fr); }


</style>
