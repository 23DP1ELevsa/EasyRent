<template>
  <div ref="mapPage" class="map-page" :style="mapViewportStyle">
    <div
      class="browse-layout"
      :class="{ 'is-list': !isMap, 'is-mobile': isMobile, 'is-sidebar-collapsed': isMap && !isMobile && !sidebarOpen }"
      :data-sheet="isMap && isMobile ? visibleSheet : undefined"
    >
      <header class="browse-controls">
        <h1 v-if="isMap" class="sr-only">{{ copy.drawerTitle }}</h1>
        <div class="browse-view">
          <MapViewSwitch v-model="viewMode" :compact="isMobile" />
          <v-btn
            :aria-label="t('rentalAssistant.title')"
            color="primary"
            :icon="isMobile || isMap ? 'mdi-creation-outline' : undefined"
            :prepend-icon="isMobile || isMap ? undefined : 'mdi-creation-outline'"
            :rounded="isMobile || isMap ? undefined : 'pill'"
            min-height="44"
            :size="isMobile || isMap ? 44 : undefined"
            :title="t('rentalAssistant.title')"
            :to="RENTAL_ASSISTANT_ROUTE"
            variant="tonal"
          ><template v-if="!isMobile && !isMap">{{ t('rentalAssistant.title') }}</template></v-btn>
          <button
            v-if="isMap && !isMobile"
            aria-controls="rental-workspace"
            :aria-expanded="sidebarOpen"
            :aria-label="sidebarOpen ? copy.hideSidebar : copy.showSidebar"
            class="sidebar-toggle"
            :title="sidebarOpen ? copy.hideSidebar : copy.showSidebar"
            type="button"
            @click="sidebarOpen = !sidebarOpen"
          >
            <v-icon :icon="sidebarOpen ? 'mdi-dock-left' : 'mdi-dock-window'" size="21" />
            <span v-if="!sidebarOpen">{{ copy.showSidebar }}</span>
          </button>
        </div>

        <form v-show="showBrowseControls" class="browse-search" role="search" @submit.prevent="submitSearch">
          <v-icon aria-hidden="true" icon="mdi-magnify" size="21" />
          <input
            ref="searchInput"
            v-model="filters.q"
            :aria-label="copy.searchPlaceholder"
            autocomplete="off"
            enterkeyhint="search"
            :placeholder="isMobile ? copy.searchShort : copy.searchPlaceholder"
            type="search"
          >
          <button v-if="filters.q" :aria-label="copy.clearSearch" type="button" @click="clearSearch">
            <v-icon icon="mdi-close" size="18" />
          </button>
        </form>

        <v-btn
          v-show="showBrowseControls"
          :aria-expanded="filtersOpen"
          aria-haspopup="dialog"
          :aria-label="isMobile ? [copy.filters, activeFilterCount || ''].join(' ').trim() : undefined"
          class="toolbar-filter"
          :color="activeFilterCount ? 'primary' : undefined"
          :prepend-icon="isMobile ? undefined : 'mdi-tune-variant'"
          rounded="pill"
          :title="copy.filters"
          :variant="activeFilterCount ? 'flat' : 'outlined'"
          @click="openFilters"
        >
          <v-icon v-if="isMobile" icon="mdi-tune-variant" size="22" />
          <template v-else>{{ copy.filters }}</template>
          <span v-if="activeFilterCount" class="toolbar-count">{{ activeFilterCount }}</span>
        </v-btn>

        <div v-show="showBrowseControls" class="toolbar-dates">
          <RentalSearchPeriod v-model="searchPeriod" :compact="isMobile" />
        </div>
        <Teleport defer :disabled="!isMobile" to="#results-sort">
          <div v-show="showBrowseControls" class="workspace-sort" :class="{ 'has-sort': sortOrder !== 'default' }">
            <v-icon aria-hidden="true" icon="mdi-sort-variant" size="19" />
            <select v-model="sortOrder" :aria-label="copy.sortBy">
              <option v-for="option in sortOptions" :key="option.value" :value="option.value">{{ option.title }}</option>
            </select>
            <v-icon v-if="!isMobile" aria-hidden="true" icon="mdi-chevron-down" size="17" />
          </div>
        </Teleport>
      </header>

      <div v-show="isMap" ref="mapViewport" class="map-viewport" :inert="isMobile && visibleSheet === 'expanded'">
        <div id="map" :aria-label="copy.mapView" class="map-canvas" role="region" />
        <Teleport v-if="markerPopup" :to="markerPopup.target">
          <strong>{{ markerPopup.point.name }}</strong>
          <div>
            <AddressNavigation v-bind="markerPopup.point.pickupLocation">{{ markerPopup.point.address }}, {{ markerPopup.point.city }}</AddressNavigation>
          </div>
          <div>{{ t('map.popupVehicles', { count: markerPopup.point.vehicles.length, available: markerPopup.point.availableCount }) }}</div>
          <button class="popup-company-link" type="button" @click="openCompany(markerPopup.point.id)">{{ copy.viewProvider }}</button>
        </Teleport>

        <div class="map-actions">
          <button
            :aria-label="copy.nearMe"
            :disabled="locating"
            :title="copy.nearMe"
            type="button"
            @click="locateUser"
          ><v-icon icon="mdi-crosshairs-gps" size="21" /></button>
          <button
            :aria-label="copy.showAllPoints"
            :title="copy.showAllPoints"
            type="button"
            @click="resetMap"
          ><v-icon icon="mdi-fit-to-screen-outline" size="21" /></button>
        </div>
      </div>

      <section
        v-show="showBrowseControls"
        id="rental-workspace"
        :aria-label="isMap ? copy.rentalPoints : copy.listView"
        class="map-workspace"
        :class="{ 'list-catalog': !isMap }"
      >
        <div v-if="isMap && isMobile" class="sheet-header">
          <button
            :aria-label="copy.collapseResults"
            class="sheet-step"
            :disabled="visibleSheet === 'collapsed'"
            type="button"
            @click="stepSheet(-1)"
          ><v-icon icon="mdi-chevron-down" size="22" /></button>
          <button
            ref="sheetHandle"
            aria-controls="rental-results"
            :aria-expanded="visibleSheet !== 'collapsed'"
            :aria-label="`${visibleSheet === 'expanded' ? copy.mapView : copy.expandResults} · ${sheetTitle}`"
            class="sheet-handle"
            type="button"
            @click="toggleSheet"
            @keydown.down.prevent="stepSheet(-1)"
            @keydown.up.prevent="stepSheet(1)"
            @pointercancel="cancelSheetDrag"
            @pointerdown="startSheetDrag"
            @pointerup="finishSheetDrag"
          >
            <span aria-hidden="true" class="sheet-grip" />
            <span class="sheet-title">{{ visibleSheet === 'expanded' ? copy.mapView : visibleSheet === 'collapsed' ? sheetTitle : activePoint ? copy.expandResults : copy.rentalPoints }}</span>
          </button>
          <button
            :aria-label="copy.expandResults"
            class="sheet-step"
            :disabled="visibleSheet === 'expanded'"
            type="button"
            @click="stepSheet(1)"
          ><v-icon icon="mdi-chevron-up" size="22" /></button>
        </div>

        <div
          id="rental-results"
          ref="resultsScroll"
          class="results-scroll" tabindex="-1"
          :inert="isMap && isMobile && visibleSheet === 'collapsed'"
        >
          <div class="results-content">
            <div v-if="searchPeriod" class="active-filters">
              <button :aria-label="t('availability.clear')" class="filter-chip" type="button" @click="searchPeriod = null">
                <span>{{ searchPeriod.map(formatDateTime).join(' – ') }}</span><v-icon icon="mdi-close" size="16" />
              </button>
              <v-btn
                v-if="alternativeVehicles.length > 0"
                color="primary"
                rounded="pill"
                variant="text"
                @click="nextVehicles = alternativeVehicles"
              >
                {{ t('availability.otherPeriods') }}
              </v-btn>
            </div>
            <div v-if="filterChips.length > 0" :aria-label="copy.activeFilters" class="applied-filters" role="group">
              <div class="active-filters">
                <button
                  v-for="chip in filterChips"
                  :key="chip.id"
                  :aria-label="t('map.removeFilter', { filter: chip.label })"
                  class="filter-chip"
                  type="button"
                  @click="removeFilter(chip)"
                >
                  <span>{{ chip.label }}</span><v-icon icon="mdi-close" size="16" />
                </button>
              </div>
              <v-btn
                :aria-label="copy.resetFilters"
                class="clear-filters"
                :icon="isMobile ? 'mdi-filter-remove-outline' : undefined"
                :text="copy.resetFilters"
                :title="copy.resetFilters"
                variant="text"
                @click="resetFilters"
              />
            </div>

            <div class="results-overview" :class="{ 'has-point': activePoint }">
              <div id="results-sort" />
              <div v-if="activePoint" class="selected-location">
                <v-btn
                  :aria-label="isMap ? copy.backToPoints : copy.allResults"
                  class="location-back"
                  :icon="isMobile && isMap ? 'mdi-arrow-left' : undefined"
                  :prepend-icon="isMobile && isMap ? undefined : 'mdi-arrow-left'"
                  rounded="pill"
                  :text="isMap ? copy.backToPoints : copy.allResults"
                  :title="isMap ? copy.backToPoints : copy.allResults"
                  variant="text"
                  @click="backToResults"
                />
                <div class="location-summary">
                  <component :is="isMap ? 'h2' : 'h1'" ref="resultsHeading" tabindex="-1">{{ activePoint.name }}</component>
                  <div class="location-address">
                    <v-icon aria-hidden="true" icon="mdi-map-marker-outline" size="20" />
                    <AddressNavigation v-bind="activePoint.pickupLocation">{{ activePoint.address }} · {{ activePoint.city }}</AddressNavigation>
                  </div>
                  <p aria-live="polite"><v-icon aria-hidden="true" icon="mdi-car-multiple" size="20" />{{ t('map.popupVehicles', { count: catalogVehicles.length, available: activePoint.availableCount }) }}</p>
                  <RouterLink class="location-profile" :to="companyFromCatalog(activePoint.id)">
                    {{ copy.viewProvider }} <v-icon icon="mdi-arrow-top-right" size="17" />
                  </RouterLink>
                </div>
              </div>
              <div v-else class="results-heading">
                <component :is="isMap ? 'h2' : 'h1'" ref="resultsHeading" tabindex="-1">
                  {{ isMap ? copy.rentalPoints : copy.catalogTitle }}
                  <span v-if="isMap && !isWorkspaceLoading && !errorText" class="point-count">({{ visibleMapPoints.length }})</span>
                </component>
                <p v-if="!isWorkspaceLoading && !periodBusy && !errorText && !periodFailed" aria-live="polite">
                  {{ catalogVehicles.length === 1 ? copy.singleResult : t('map.resultCount', { count: catalogVehicles.length }) }}
                </p>
                <p v-else-if="isWorkspaceLoading || periodBusy" aria-hidden="true" class="results-count-placeholder">&nbsp;</p>
              </div>
              <v-btn
                v-if="isProvider"
                class="toolbar-add"
                color="primary"
                prepend-icon="mdi-plus"
                rounded="pill"
                variant="tonal"
                @click="providerDialog = true"
              >{{ copy.addVehicle }}</v-btn>
            </div>

            <div v-if="isMap && isMobile && visibleSheet === 'collapsed'" hidden />
            <ContentSkeleton
              v-else-if="isWorkspaceLoading || periodBusy"
              :class="isMap ? 'catalog-skeleton--compact' : 'catalog-skeleton'"
              :count="isMap && !selectedPointId ? 5 : 4"
              :kind="isMap && !selectedPointId ? 'row' : 'vehicle'"
              :label="copy.loading"
            />
            <div v-else-if="errorText" class="dialog-state" role="alert">
              {{ errorText }}<v-btn variant="text" @click="loadTransport">{{ copy.retry }}</v-btn>
            </div>
            <div v-else-if="periodFailed" class="dialog-state" role="alert">
              {{ t('availability.error') }}<v-btn variant="text" @click="refreshPeriod()">{{ copy.retry }}</v-btn>
            </div>
            <EmptyState v-else-if="points.length === 0" icon="mdi-car-outline" :title="t('ux.noListings')" :description="t('ux.noListingsHint')">
              <v-btn v-if="isProvider" color="primary" variant="tonal" @click="providerDialog = true">{{ copy.addVehicle }}</v-btn>
              <v-btn v-else variant="text" @click="loadTransport()">{{ copy.retry }}</v-btn>
            </EmptyState>
            <EmptyState v-else-if="filteredPoints.length === 0" icon="mdi-magnify-close" :title="copy.noResults" :description="t('ux.noMatchesHint')">
              <v-btn color="primary" variant="tonal" @click="resetFilters">{{ copy.resetFilters }}</v-btn>
            </EmptyState>
            <EmptyState v-else-if="isMap && visibleMapPoints.length === 0" icon="mdi-map-search-outline" :title="copy.noVehiclesInArea">
              <v-btn variant="text" @click="resetMap">{{ copy.showAllPoints }}</v-btn>
            </EmptyState>
            <RentalPointList v-else-if="isMap && !activePoint" :points="orderedMapPoints" @select="id => selectPoint(id, { focusResults: true })" />

            <template v-else>
              <div
                ref="vehicleGrid"
                :aria-label="vehicleRange"
                class="vehicle-grid"
                :class="{ 'vehicle-grid--compact': isMap }"
                role="group"
                tabindex="-1"
              >
                <RentalVehicleCard
                  v-for="vehicle in pagedSelectedPointVehicles"
                  :key="vehicle.transportlidzeklis_id"
                  :available="isVehicleAvailable(vehicle)"
                  :can-edit="isProvider && isOwnVehicle(vehicle)"
                  :can-reserve="isClient || !user"
                  :compact="isMap"
                  :dated="!!searchPeriod"
                  :details="buildVehicleDetails(vehicle)"
                  :provider="vehicleProviders.get(vehicle.transportlidzeklis_id)"
                  :show-location="!activePoint"
                  :show-next="!searchPeriod"
                  :vehicle="vehicle"
                  @calendar="openCalendar(vehicle)"
                  @details="detailVehicle = vehicle"
                  @edit="manager.openEditVehicle(vehicle)"
                  @next="nextVehicles = [vehicle]"
                  @reserve="openReservation(vehicle)"
                  @reviews="openReviews(vehicle)"
                  @select-provider="selectPoint(vehicleProviders.get(vehicle.transportlidzeklis_id)?.id, { focusResults: true })"
                />
              </div>
              <nav v-if="selectedPointVehiclePageCount > 1" :aria-label="copy.vehiclePages" class="vehicle-pagination">
                <span aria-live="polite" class="vehicle-range">{{ vehicleRange }}</span>
                <v-btn
                  :aria-label="copy.previousPage"
                  :disabled="selectedPointVehiclePage <= 1"
                  icon="mdi-chevron-left"
                  variant="text"
                  @click="goToVehiclePage(-1)"
                />
                <span aria-live="polite" class="vehicle-pagination__info">{{ selectedPointVehiclePage }} / {{ selectedPointVehiclePageCount }}</span>
                <v-btn
                  :aria-label="copy.nextPage"
                  :disabled="selectedPointVehiclePage >= selectedPointVehiclePageCount"
                  icon="mdi-chevron-right"
                  variant="text"
                  @click="goToVehiclePage(1)"
                />
              </nav>
            </template>
          </div>
        </div>
        <BackToTop
          v-if="resultsScroll"
          class="results-back-to-top"
          :target="resultsScroll"
          :visible="showBrowseControls && (!isMap || !isMobile || visibleSheet !== 'collapsed')"
        />
      </section>
    </div>
    <RentalDialog
      v-model="filtersOpen"
      :is-mobile="isMobile"
      return-focus=".toolbar-filter"
      :style="dialogViewportStyle"
      :title="copy.filters"
      width="680"
    >
      <form id="rental-filter-form" @submit.prevent="applyFilters">
        <RentalFilterGroups v-model="draftFilters" v-bind="filterOptions" />
      </form>
      <template #footer>
        <v-btn rounded="pill" variant="text" @click="draftFilters = createRentalFilters()">{{ copy.resetFilters }}</v-btn>
        <v-btn
          color="primary"
          :disabled="!hasValidPriceRange(draftFilters) || isWorkspaceLoading"
          form="rental-filter-form"
          rounded="pill"
          type="submit"
        >
          {{ t('map.showResults', { count: draftResultCount }) }}
        </v-btn>
      </template>
    </RentalDialog>
    <VehicleManager
      v-if="isProvider && providerId"
      ref="manager"
      v-model="providerDialog"
      :dialog-viewport-style="dialogViewportStyle"
      :is-mobile="isMobile"
      :provider-id="providerId"
      return-focus=".toolbar-add"
      :transport-items="transportItems"
      :type-options="typeOptions"
      @changed="loadTransport"
    />

    <RentalDialog
      :is-mobile="isMobile"
      :model-value="!!detailVehicle && !bookingFlow?.active"
      :title="copy.vehicleDetails"
      width="600"
      @update:model-value="detailVehicle = null"
    >
      <template v-if="detailVehicle">
        <RentalVehicleCard
          :available="isVehicleAvailable(detailVehicle)"
          :can-edit="isProvider && isOwnVehicle(detailVehicle)"
          :can-reserve="isClient || !user"
          :dated="!!searchPeriod"
          :details="buildVehicleDetails(detailVehicle)"
          :provider="vehicleProviders.get(detailVehicle.transportlidzeklis_id)"
          :show-details="false"
          :show-next="!searchPeriod"
          :vehicle="detailVehicle"
          @calendar="openCalendar(detailVehicle)"
          @details="detailVehicle = null"
          @edit="manager.openEditVehicle(detailVehicle); detailVehicle = null"
          @next="nextVehicles = [detailVehicle]; detailVehicle = null"
          @reserve="openReservation(detailVehicle); detailVehicle = null"
          @reviews="openReviews(detailVehicle); detailVehicle = null"
          @select-provider="selectPoint(vehicleProviders.get(detailVehicle.transportlidzeklis_id)?.id); detailVehicle = null"
        />
        <v-btn
          block
          class="mt-3"
          min-height="46"
          prepend-icon="mdi-star-outline"
          variant="text"
          @click="openReviews(detailVehicle); detailVehicle = null"
        >{{ copy.reviews }}</v-btn>
        <v-btn
          block
          class="mt-2"
          min-height="46"
          variant="tonal"
          @click="openCompany(vehicleProviders.get(detailVehicle.transportlidzeklis_id)?.id)"
        >{{ copy.viewProvider }}</v-btn>
      </template>
    </RentalDialog>

    <BookingFlow ref="bookingFlow" :guest="!user" @changed="reloadAvailability" @finished="reloadAvailability" />
    <NextRentalPeriod
      v-if="nextVehicles.length > 0"
      :can-select="!user || isClient"
      :period="searchPeriod"
      :vehicles="nextVehicles"
      @close="nextVehicles = []"
      @select="useNextPeriod"
    />

    <v-dialog max-width="760" :model-value="reviewDialog" @update:model-value="closeReview">
      <v-card class="rental-dialog__card">
        <v-card-title class="font-weight-bold d-flex align-center justify-space-between">
          <div>
            <div>{{ copy.reviews }}</div>
            <div v-if="reviewVehicle" class="text-caption opacity-70">
              {{ reviewVehicle.marka }} {{ reviewVehicle.modelis }}
            </div>
          </div>
          <v-chip v-if="reviewStats.count > 0" color="amber" size="small" variant="tonal">
            ★ {{ formatRating(reviewStats.average) }} ({{ reviewStats.count }})
          </v-chip>
        </v-card-title>
        <v-divider />
        <v-card-text class="pa-4">
          <v-alert
            v-if="!user"
            class="mb-3"
            density="compact"
            type="info"
            variant="tonal"
          >
            {{ copy.reviewClientOnly }}
          </v-alert>
          <v-alert
            v-else-if="!isClient"
            class="mb-3"
            density="compact"
            type="warning"
            variant="tonal"
          >
            {{ copy.reviewProviderBlocked }}
          </v-alert>

          <ContentSkeleton v-if="canReview && reviewLoading" aria-hidden="true" class="mb-4" :count="1" kind="form" />
          <v-card v-else-if="canReview && !reviewLoadFailed" class="mb-4" variant="outlined">
            <v-card-text class="pa-4 d-flex flex-column ga-3">
              <div class="text-subtitle-2 font-weight-bold">
                {{ ownReview ? copy.reviewEditOwn : copy.reviewAdd }}
              </div>
              <v-rating
                v-model="reviewForm.vertejums"
                active-color="amber"
                empty-icon="mdi-star-outline"
                full-icon="mdi-star"
                :half-increments="false"
                length="5"
              />
              <v-textarea
                v-model="reviewForm.komentars"
                auto-grow
                counter="2000"
                density="compact"
                :label="copy.reviewComment"
                rows="3"
                variant="outlined"
              />
              <div class="d-flex justify-end">
                <v-btn color="primary" :loading="reviewSaving" @click="submitReview">
                  {{ ownReview ? copy.reviewSaveChanges : copy.reviewAdd }}
                </v-btn>
              </div>
            </v-card-text>
          </v-card>

          <div class="text-subtitle-2 font-weight-bold mb-2">{{ copy.reviewAll }}</div>
          <ContentSkeleton v-if="reviewLoading" :count="2" :label="copy.reviewLoading" />
          <v-alert v-else-if="reviewLoadFailed" type="error" variant="tonal">
            {{ reviewError }} <v-btn variant="text" @click="loadVehicleReviews(reviewVehicle.transportlidzeklis_id)">{{ copy.retry }}</v-btn>
          </v-alert>
          <EmptyState v-else-if="vehicleReviews.length === 0" icon="mdi-comment-outline" :title="copy.reviewEmpty" />
          <div v-else class="d-flex flex-column ga-3">
            <v-card v-for="review in vehicleReviews" :key="review.atsauksme_id" variant="outlined">
              <v-card-text class="pa-3">
                <div class="d-flex align-center justify-space-between ga-3">
                  <div class="text-subtitle-2 font-weight-bold">{{ reviewerName(review) }}</div>
                  <div class="text-caption opacity-70">{{ formatReviewDate(review.datums || review.updated_at) }}</div>
                </div>
                <div class="d-flex align-center ga-2 mt-1">
                  <v-rating
                    active-color="amber"
                    empty-icon="mdi-star-outline"
                    full-icon="mdi-star"
                    length="5"
                    :model-value="Number(review.vertejums || 0)"
                    readonly
                    size="small"
                  />
                  <span class="text-caption">{{ review.vertejums }}/5</span>
                </div>
                <div class="mt-2 text-body-2">{{ review.komentars || copy.reviewNoComment }}</div>
                <template v-if="user && Number(review.klients_id) !== Number(clientId)">
                  <ReportButton target="review" :target-id="review.atsauksme_id" />
                  <ReportButton target="user" :target-id="review.klients?.persona?.persona_id" />
                </template>
              </v-card-text>
            </v-card>
          </div>
        </v-card-text>
        <v-card-actions class="px-4 pb-4">
          <v-spacer />
          <v-btn v-if="!user" variant="text" @click="router.push(AUTH_ROUTE)">{{ copy.login }}</v-btn>
          <v-btn color="primary" variant="text" @click="closeReview">{{ copy.close }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

  </div>
</template>

<script setup>
  import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
  import { useRoute, useRouter } from 'vue-router'
  import AddressNavigation from '@/components/AddressNavigation.vue'
  import BookingFlow from '@/components/BookingFlow.vue'
  import BackToTop from '@/components/BackToTop.vue'
  import ContentSkeleton from '@/components/ContentSkeleton.vue'
  import EmptyState from '@/components/EmptyState.vue'
  import { useUnsavedChanges } from '@/components/useUnsavedChanges'
  import MapViewSwitch from '@/components/MapViewSwitch.vue'
  import NextRentalPeriod from '@/components/NextRentalPeriod.vue'
  import RentalDialog from '@/components/RentalDialog.vue'
  import RentalFilterGroups from '@/components/RentalFilterGroups.vue'
  import RentalPointList from '@/components/RentalPointList.vue'
  import RentalSearchPeriod from '@/components/RentalSearchPeriod.vue'
  import RentalVehicleCard from '@/components/RentalVehicleCard.vue'
  import ReportButton from '@/components/ReportButton.vue'
  import { useAvailabilitySearch } from '@/components/useAvailabilitySearch'
  import VehicleManager from '@/components/VehicleManager.vue'
  import { catalogEntry, companyFromCatalog } from '@/router/catalogHistory'
  import { AUTH_ROUTE, MAP_ROUTE, RENTAL_ASSISTANT_ROUTE } from '@/router/paths'
  import { apiFetch, getStoredUser } from '@/services/auth'
  import { fetchVehicleTypes } from '@/services/vehicleTypes'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import { comparisonPeriod } from '@/stores/vehicleSelection'
  import { formatPublicAddress, toValidCoordinate } from '@/utils/addressNavigation'
  import { formatDateTime, formatDate as formatReviewDate, localFields, minute } from '@/utils/calendar'
  import { activeRentalFilters, countActiveRentalFilters, createRentalFilters, filterRentalPoints, hasValidPriceRange, pointsInMapBounds, sortRentalVehicles } from '@/utils/rentalFilters'
  import { normalizeVehicleField, useVehicleLabels } from '@/utils/vehicleLabels'
  import 'leaflet/dist/leaflet.css'

  const router = useRouter()
  const route = useRoute()
  const entry = catalogEntry()
  const restored = entry.snapshot
  const restoring = ref(Boolean(restored))
  const mapReady = ref(false)
  const { t, getIntlLocale, formatPrice, formatRating } = useLocale()
  const { buildVehicleDetails, attributeLabel, typeLabel, licenceLabel } = useVehicleLabels()
  const { notifyError, notifySuccess, notifyWarning, notifyInfo } = useNotifications()
  const copy = computed(() => t('map'))
  const intlLocale = computed(() => getIntlLocale())

  // Lapas pamatstāvoklis: lietotājs, dati, ielāde un panelis.
  const user = ref(getStoredUser())
  const transportItems = shallowRef([])
  const transportTypes = shallowRef([])
  const loading = ref(false)
  const initialLoading = ref(true)
  const isWorkspaceLoading = computed(() => initialLoading.value || loading.value)
  const errorText = ref('')
  const viewMode = ref(restored?.mode ?? 'map')
  const isMap = computed(() => viewMode.value === 'map')
  const mobileQuery = window.matchMedia('(max-width: 767px), (max-width: 959px) and (max-height: 500px)')
  const isMobile = ref(mobileQuery.matches)
  const sidebarOpen = ref(restored?.sidebarOpen ?? true)
  const showBrowseControls = computed(() => !isMap.value || isMobile.value || sidebarOpen.value)
  const filtersOpen = ref(false)
  const providerDialog = ref(false)
  const sheetPositions = ['collapsed', 'half', 'expanded']
  const sheetPosition = ref(restored?.sheet ?? 'collapsed')
  const visualViewport = window.visualViewport
  const keyboardViewport = shallowRef(null)
  const visibleSheet = computed(() => keyboardViewport.value && !filtersOpen.value && !providerDialog.value ? 'collapsed' : sheetPosition.value)
  const mapPage = ref(null)
  const sheetHandle = ref(null)
  const searchInput = ref(null)
  const resultsScroll = ref(null)
  const resultsHeading = ref(null)
  let sheetDrag = null
  let ignoreHandleClick = false

  const mapViewportStyle = computed(() => {
    if (!isMobile.value || !keyboardViewport.value || !mapPage.value || filtersOpen.value || providerDialog.value) return
    const { top, height } = keyboardViewport.value
    const pageTop = mapPage.value.getBoundingClientRect().top
    return { maxHeight: `${Math.max(0, top + height - pageTop)}px` }
  })

  const dialogViewportStyle = computed(() => {
    if (!isMobile.value || !keyboardViewport.value) return
    const { top, height } = keyboardViewport.value
    return { '--rental-dialog-top': `${top}px`, '--rental-dialog-height': `${height}px` }
  })

  const draftFilters = ref(restored?.draftFilters ?? createRentalFilters())
  const sortOrder = ref(restored?.sort ?? 'default')
  const userPosition = ref(restored?.userPosition ?? null)
  const locating = ref(false)
  const mapViewport = ref(null)
  const markerPopup = shallowRef(null)
  const detailVehicle = shallowRef(null)
  const nextVehicles = shallowRef([])
  const {
    period: searchPeriod, eligible, busy: periodBusy, failed: periodFailed, refresh: refreshPeriod,
    contains, isAvailable: isVehicleAvailable, fields: searchFields, reload: reloadAvailability,
  } = useAvailabilitySearch(loadTransport)
  watch(searchPeriod, period => { comparisonPeriod.value = period })

  if (restored?.period) searchPeriod.value = restored.period

  const filters = ref(restored?.filters ?? createRentalFilters())
  const filterChips = computed(() => activeRentalFilters(filters.value).flatMap(key => key === 'licenceCategories'
    ? filters.value.licenceCategories.map(category => ({ id: category, key, category, label: licenceLabel(category) }))
    : [{ id: key, key, label: filterChipLabel(key) }]))
  const activeFilterCount = computed(() => countActiveRentalFilters(filters.value))
  const filterOptions = computed(() => ({ typeOptions: typeOptions.value, companyOptions: companyOptions.value, gearboxOptions: publicGearboxOptions.value, fuelOptions: publicFuelOptions.value }))
  const sortOptions = computed(() => copy.value.sortOptions)

  const bookingFlow = ref(null)
  watch([() => route.query, initialLoading, loading, () => bookingFlow.value?.active], ([query, initializing, fetching, bookingActive]) => {
    if (route.path !== MAP_ROUTE || initializing || fetching || bookingActive || !bookingFlow.value || errorText.value) return
    const { vehicle: id, vehicleAction: action, start, end, ...rest } = query
    if (typeof id !== 'string' || !/^\d+$/.test(id) || !['details', 'calendar', 'reserve'].includes(action)) return

    const vehicle = transportItems.value.find(item => item.transportlidzeklis_id === Number(id))
    if (!vehicle) {
      notifyWarning(t('selection.unavailable'))
    } else if (action === 'details') {
      detailVehicle.value = vehicle
    } else {
      const dates = [start, end].map(value => typeof value === 'string' && /^\d+$/.test(value) ? Number(value) : NaN)
      const fields = dates.every(value => Number.isSafeInteger(value) && value % minute === 0 && value <= 253402214400000)
        && dates[0] > Date.now() && dates[1] > dates[0]
        ? dates.map(value => localFields(value))
        : null
      detailVehicle.value = null
      if (action === 'reserve' && (!user.value || isClient.value)) bookingFlow.value.open(vehicle, fields)
      else bookingFlow.value.openCalendar(vehicle, [], fields)
    }

    void router.replace({ query: rest, hash: route.hash })
  }, { flush: 'post' })

  const manager = ref(null)
  const reviewDialog = ref(false)
  const reviewLoading = ref(false)
  const reviewSaving = ref(false)
  const reviewError = ref('')
  const reviewLoadFailed = ref(false)
  const reviewSuccess = ref('')
  const reviewVehicle = ref(null)
  const vehicleReviews = ref([])
  const reviewForm = ref({
    vertejums: 0,
    komentars: '',
  })

  const snackbar = ref({ show: false, text: '', color: 'error' })
  watch(reviewError, value => {
    if (value && !reviewLoadFailed.value) notifyError(value)
  })

  watch(reviewSuccess, value => {
    if (value) notifySuccess(value)
  })

  watch(
    () => snackbar.value.show,
    visible => {
      if (!visible || !snackbar.value.text) return

      switch (snackbar.value.color) {
        case 'success': {
          notifySuccess(snackbar.value.text)

          break
        }
        case 'warning': {
          notifyWarning(snackbar.value.text)

          break
        }
        case 'info': {
          notifyInfo(snackbar.value.text)

          break
        }
        default: {
          notifyError(snackbar.value.text)
        }
      }

      snackbar.value = { ...snackbar.value, show: false }
    },
  )

  const originalReview = ref('')
  let reviewRequest = 0
  const confirmReviewDiscard = useUnsavedChanges(() => reviewDialog.value && JSON.stringify(reviewForm.value) !== originalReview.value)

  async function closeReview () {
    if (reviewSaving.value || !await confirmReviewDiscard()) return
    reviewRequest++
    reviewDialog.value = false
  }

  const isClient = computed(() => user.value?.loma === 'klients')
  const isProvider = computed(() => user.value?.loma === 'pakalpojumu_sniedzejs')
  const clientId = computed(() => user.value?.klients?.klients_id || null)

  const providerId = computed(() =>
    user.value?.pakalpojumuSniedzejs?.sniedzejs_id || user.value?.pakalpojumu_sniedzejs?.sniedzejs_id || null,
  )

  const typeOptions = computed(() => transportTypes.value.map(type => ({
    title: typeLabel(type.nosaukums), name: type.nosaukums, value: type.veids_id,
  })))
  const publicGearboxOptions = computed(() => buildVehicleAttributeOptions(transportItems.value, 'atrumkarba'))
  const publicFuelOptions = computed(() => buildVehicleAttributeOptions(transportItems.value, 'degvielas_veids'))

  function buildVehicleAttributeOptions (vehicles, fieldName) {
    const map = new Map()
    for (const vehicle of vehicles) {
      const value = normalizeVehicleField(vehicle?.[fieldName])
      if (!value || map.has(value)) continue
      map.set(value, { title: attributeLabel(value), value })
    }
    return Array.from(map.values())
  }

  // Pārvērš API transporta sarakstu kompāniju punktos kartei/sarakstam.
  function buildVehicleReviewStats (vehicles) {
    const reviewCount = vehicles.reduce((total, vehicle) => total + Number(vehicle.atsauksmju_skaits || 0), 0)
    if (!reviewCount) {
      return {
        reviewCount: 0,
        reviewAverage: 0,
      }
    }

    const weightedTotal = vehicles.reduce((total, vehicle) => {
      const count = Number(vehicle.atsauksmju_skaits || 0)
      const average = Number(vehicle.videjais_vertejums || 0)
      return total + (average * count)
    }, 0)

    return {
      reviewCount,
      reviewAverage: weightedTotal / reviewCount,
    }
  }

  const points = computed(() => {
    const map = new Map()
    for (const item of transportItems.value) {
      const sniedzejs = item.sniedzejs
      if (!sniedzejs) continue
      const id = sniedzejs.sniedzejs_id
      if (!map.has(id)) {
        const pickupLocation = item.pickup_location || {}
        const lat = toValidCoordinate(pickupLocation.latitude, 90)
        const lng = toValidCoordinate(pickupLocation.longitude, 180)
        const persona = sniedzejs.persona
        const name = persona ? `${persona.vards || ''} ${persona.uzvards || ''}`.trim() : `${copy.value.providerFallback} #${id}`
        const fullAddress = formatPublicAddress(pickupLocation)
        map.set(id, {
          id,
          name,
          address: pickupLocation.address || copy.value.addressMissing,
          city: pickupLocation.city || copy.value.cityMissing,
          pickupLocation,
          geocodeQuery: fullAddress && pickupLocation.city ? `${fullAddress}, Latvia` : '',
          lat,
          lng,
          hasCoords: lat !== null && lng !== null,
          vehicles: [],
        })
      }
      map.get(id).vehicles.push(item)
    }

    return Array.from(map.values()).map(point => ({
      ...point,
      ...buildVehicleReviewStats(point.vehicles),
    }))
  })

  const companyOptions = computed(() => points.value.map(point => ({ title: point.name, value: point.id })))

  function pointsForFilters (value, source = points.value) {
    return filterRentalPoints(source, value, {
      isAvailable: isVehicleAvailable,
      position: value.nearby ? userPosition.value : null,
      coordinates: value.nearby ? pointCoordsOverride.value : undefined,
    })
  }
  const periodPoints = computed(() => searchPeriod.value
    ? points.value.map(point => ({ ...point, vehicles: point.vehicles.filter(vehicle => contains(vehicle)) }))
    : points.value)
  const filteredPoints = computed(() => pointsForFilters(filters.value, periodPoints.value))
  const alternativeVehicles = computed(() => {
    if (!searchPeriod.value || !eligible.value || periodBusy.value) return []
    return pointsForFilters({ ...filters.value, onlyAvailable: false })
      .filter(point => !selectedPointId.value || point.id === selectedPointId.value)
      .flatMap(point => point.vehicles.filter(vehicle => !contains(vehicle)))
  })
  const draftResultCount = computed(() => {
    const draftPoints = pointsForFilters(draftFilters.value, periodPoints.value)
    const providerChanged = draftFilters.value.companyId !== filters.value.companyId
    const mappedPoints = isMap.value ? draftPoints.map(point => withResolvedCoordinates(point)) : draftPoints
    // Applying a provider filter brings that provider's marker into view.
    const moveToProvider = providerChanged && draftFilters.value.companyId && mappedPoints.some(point => point.hasCoords)
    const scope = isMap.value && !moveToProvider
      ? pointsInMapBounds(mappedPoints, mapBounds.value)
      : draftPoints
    const selected = !providerChanged && scope.find(point => point.id === selectedPointId.value)
    return selected ? selected.vehicles.length : scope.reduce((sum, point) => sum + point.vehicles.length, 0)
  })
  const vehicleProviders = computed(() => new Map(points.value.flatMap(point => point.vehicles.map(vehicle => [vehicle.transportlidzeklis_id, point]))))

  const selectedPointId = ref(restored?.pointId ?? null)
  const selectedPoint = computed(() => filteredPoints.value.find(point => point.id === selectedPointId.value) || null)
  const mapBounds = shallowRef(null)
  const visibleMapPoints = computed(previous => {
    const visible = pointsInMapBounds(mappablePoints.value, mapBounds.value)
    return previous?.length === visible.length && visible.every((point, index) => point === previous[index])
      ? previous
      : visible
  })
  const activePoint = computed(() => isMap.value
    ? visibleMapPoints.value.find(point => point.id === selectedPointId.value) || null
    : selectedPoint.value)
  const sheetTitle = computed(() => {
    if (isWorkspaceLoading.value) return copy.value.loading
    if (errorText.value) return errorText.value
    if (filteredPoints.value.length === 0) return copy.value.noResults
    if (visibleMapPoints.value.length === 0) return copy.value.noVehiclesInArea
    return activePoint.value?.name || `${copy.value.rentalPoints} (${visibleMapPoints.value.length})`
  })
  const catalogVehicles = computed(() => {
    const scopedPoints = isMap.value ? visibleMapPoints.value : filteredPoints.value
    return sortRentalVehicles(activePoint.value?.vehicles || scopedPoints.flatMap(point => point.vehicles), sortOrder.value, isVehicleAvailable, intlLocale.value)
  })
  const orderedMapPoints = computed(() => {
    if (sortOrder.value === 'default') return visibleMapPoints.value
    const byId = new Map(visibleMapPoints.value.map(point => [point.id, point]))
    // Each location takes the position of its first vehicle in the chosen order.
    const orderedIds = new Set(catalogVehicles.value.map(vehicle => vehicleProviders.value.get(vehicle.transportlidzeklis_id).id))
    return Array.from(orderedIds, id => byId.get(id))
  })
  const selectedPointVehiclePage = ref(restored?.page ?? 1)
  const pointCoordsOverride = ref(restored?.pointCoords ?? {})
  const vehicleGrid = ref(null)
  const vehiclesPerPage = computed(() => activePoint.value ? 6 : 12)
  const pageStart = computed(() => (selectedPointVehiclePage.value - 1) * vehiclesPerPage.value)
  const vehicleRange = computed(() => t('map.vehicleRange', {
    start: pageStart.value + 1,
    end: Math.min(pageStart.value + vehiclesPerPage.value, catalogVehicles.value.length),
    total: catalogVehicles.value.length,
  }))

  const selectedPointVehiclePageCount = computed(() => {
    const total = catalogVehicles.value.length
    return Math.max(1, Math.ceil(total / vehiclesPerPage.value))
  })

  const pagedSelectedPointVehicles = computed(() => catalogVehicles.value.slice(pageStart.value, pageStart.value + vehiclesPerPage.value))

  // Missing coordinates are supplied only by a successful address lookup.
  function withResolvedCoordinates (point) {
    if (point.hasCoords) return point
    const fallback = pointCoordsOverride.value[point.id]
    return fallback ? { ...point, ...fallback, hasCoords: true } : point
  }

  const mappablePoints = computed(() => filteredPoints.value.map(point => withResolvedCoordinates(point)))

  const ownReview = computed(() => {
    if (!clientId.value) return null
    return vehicleReviews.value.find(review => Number(review.klients_id) === Number(clientId.value)) || null
  })

  const canReview = computed(() => Boolean(user.value?.persona_id && isClient.value))

  const reviewStats = computed(() => {
    const count = vehicleReviews.value.length
    if (!count) {
      return { count: 0, average: 0 }
    }

    const sum = vehicleReviews.value.reduce((total, review) => total + Number(review.vertejums || 0), 0)
    return {
      count,
      average: sum / count,
    }
  })

  let L
  let mapInstance = null
  let mapStartup
  let markerIcon
  const markers = new Map()
  let mapResizeObserver = null
  let mapResizeFrame = null
  let disposed = false
  let catalogRequest
  const geocodeController = new AbortController()
  const attemptedGeocodes = new Set()

  function submitSearch () {
    if (!isMobile.value) return
    searchInput.value?.blur()
    if (isMap.value && sheetPosition.value === 'collapsed') sheetPosition.value = 'half'
  }

  function clearSearch () {
    filters.value.q = ''
    searchInput.value?.focus({ preventScroll: true })
  }

  // Keep the draft across dismissals. Edits outside the dialog replace only the edited field.
  watch(() => filters.value.q, query => {
    draftFilters.value.q = query
  })

  function openFilters () {
    filtersOpen.value = true
  }

  function applyFilters () {
    if (!hasValidPriceRange(draftFilters.value) || isWorkspaceLoading.value) return
    const providerChanged = draftFilters.value.companyId !== filters.value.companyId
    if (providerChanged) selectedPointId.value = null
    filters.value = { ...draftFilters.value, licenceCategories: [...draftFilters.value.licenceCategories] }
    filtersOpen.value = false
    if (isMap.value && isMobile.value && sheetPosition.value === 'collapsed') sheetPosition.value = 'half'
  }

  function removeFilter (chip) {
    filters.value[chip.key] = chip.category
      ? filters.value.licenceCategories.filter(category => category !== chip.category)
      : createRentalFilters()[chip.key]
    draftFilters.value[chip.key] = filters.value[chip.key]
    focusFiltersButton()
  }

  function focusFiltersButton () {
    mapPage.value?.querySelector('.toolbar-filter')?.focus({ preventScroll: true })
  }

  function filterChipLabel (key) {
    const value = filters.value[key]
    if (key === 'q') return value.trim()
    if (key === 'typeId') return typeOptions.value.find(option => option.value === value)?.title || copy.value.filterLabels.type
    if (key === 'companyId') return companyOptions.value.find(option => option.value === value)?.title || copy.value.filterLabels.provider
    if (key === 'onlyAvailable') return copy.value.quickAvailable
    if (key === 'nearby') return copy.value.quickNearby
    if (key === 'minPrice' || key === 'maxPrice') return `${copy.value.filterLabels[key]}: ${formatPrice(value)}`
    return `${copy.value.filterLabels[key]}: ${attributeLabel(value)}`
  }

  function stepSheet (direction) {
    const index = sheetPositions.indexOf(sheetPosition.value)
    const next = sheetPositions[index + direction]
    if (!next) return
    const steppingWithButton = document.activeElement?.classList.contains('sheet-step')
    sheetPosition.value = next
    if (steppingWithButton && next !== 'half') sheetHandle.value?.focus({ preventScroll: true })
  }

  function toggleSheet (event) {
    if (ignoreHandleClick && event.detail > 0) return
    if (visibleSheet.value === 'expanded') sheetPosition.value = 'collapsed'
    else stepSheet(1)
  }

  function startSheetDrag (event) {
    if (event.button !== 0 || !event.isPrimary) return
    ignoreHandleClick = false
    sheetDrag = { pointerId: event.pointerId, y: event.clientY, time: event.timeStamp }
    event.currentTarget.setPointerCapture(event.pointerId)
  }

  function finishSheetDrag (event) {
    if (sheetDrag?.pointerId !== event.pointerId) return
    const movement = event.clientY - sheetDrag.y
    const elapsed = event.timeStamp - sheetDrag.time
    cancelSheetDrag()
    if (Math.abs(movement) < (elapsed < 220 ? 18 : 38)) return
    ignoreHandleClick = true
    stepSheet(movement < 0 ? 1 : -1)
  }

  function cancelSheetDrag () {
    sheetDrag = null
  }

  function requestLocation (onSuccess) {
    if (!navigator.geolocation) {
      notifyWarning(copy.value.locationFailed)
      return
    }
    locating.value = true
    navigator.geolocation.getCurrentPosition(position => {
      if (disposed) return
      locating.value = false
      userPosition.value = { lat: position.coords.latitude, lng: position.coords.longitude }
      onSuccess(userPosition.value)
    }, () => {
      if (disposed) return
      locating.value = false
      notifyWarning(copy.value.locationFailed)
    }, { timeout: 12_000, maximumAge: 60_000 })
  }

  function clearPointSelection () {
    selectedPointId.value = null
    filters.value.companyId = null
    draftFilters.value.companyId = null
    mapInstance?.closePopup()
  }

  function resetFilters () {
    filters.value = createRentalFilters()
    draftFilters.value = createRentalFilters()
    searchPeriod.value = null
    clearPointSelection()
    restoring.value = false
    if (resultsScroll.value) resultsScroll.value.scrollTop = 0
    focusFiltersButton()
  }

  function revealResults () {
    if (resultsScroll.value) resultsScroll.value.scrollTop = 0
    resultsHeading.value?.focus({ preventScroll: true })
  }

  async function backToResults () {
    clearPointSelection()
    await nextTick()
    revealResults()
  }

  async function goToVehiclePage (direction) {
    selectedPointVehiclePage.value += direction
    await nextTick()
    const grid = vehicleGrid.value
    const scroll = resultsScroll.value
    if (!grid || !scroll) return
    scroll.scrollTop += grid.getBoundingClientRect().top - scroll.getBoundingClientRect().top - 12
    grid.focus({ preventScroll: true })
  }

  function focusSelectedMarker (animate = false) {
    if (!mapInstance || viewMode.value !== 'map') return
    const marker = markers.get(selectedPointId.value)
    if (!marker || !mapInstance.hasLayer(marker)) return
    if (animate) {
      const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches
      mapInstance.setView(marker.getLatLng(), Math.max(mapInstance.getZoom(), 13), { animate: !reduced, duration: 0.25 })
    }
    if (!isMobile.value) showPointPopup(marker)
  }

  async function selectPoint (id, { focusResults = false } = {}) {
    if (id === undefined || id === null) return
    selectedPointId.value = id
    selectedPointVehiclePage.value = 1
    if (isMap.value) {
      if (isMobile.value) {
        if (sheetPosition.value === 'collapsed') sheetPosition.value = window.innerHeight < 500 ? 'expanded' : 'half'
      } else {
        sidebarOpen.value = true
      }
    }
    await nextTick()
    if (isMap.value && !mapInstance) await ensureMap()
    invalidateMapSize()
    focusSelectedMarker(true)
    await nextTick()
    if (resultsScroll.value) resultsScroll.value.scrollTop = 0
    if (focusResults) resultsHeading.value?.focus({ preventScroll: true })
  }

  function openCompany (companyId) {
    if (companyId != null) router.push(companyFromCatalog(companyId))
  }

  function isOwnVehicle (vehicle) {
    return providerId.value && vehicle.sniedzejs_id === providerId.value
  }

  function reviewerName (review) {
    const persona = review?.klients?.persona
    if (!persona) return t('profile.roles.client')
    const fullName = `${persona.vards || ''} ${persona.uzvards || ''}`.trim()
    return fullName || t('profile.roles.client')
  }

  function resetReviewForm () {
    if (ownReview.value) {
      reviewForm.value = {
        vertejums: Number(ownReview.value.vertejums || 0),
        komentars: ownReview.value.komentars || '',
      }
      return
    }

    reviewForm.value = {
      vertejums: 0,
      komentars: '',
    }
  }

  async function loadVehicleReviews (transportlidzeklisId) {
    const request = ++reviewRequest
    reviewLoading.value = true
    reviewLoadFailed.value = false
    reviewError.value = ''

    try {
      const response = await apiFetch(`/api/atsauksmes?transportlidzeklis_id=${transportlidzeklisId}`)
      const result = await response.json()

      if (request !== reviewRequest) return
      if (!response.ok) {
        reviewLoadFailed.value = true
        reviewError.value = result?.message || copy.value.messages.reviewLoadFailed
        vehicleReviews.value = []
        return
      }

      vehicleReviews.value = Array.isArray(result?.atsauksmes) ? result.atsauksmes : []
      resetReviewForm()
      originalReview.value = JSON.stringify(reviewForm.value)
    } catch {
      if (request !== reviewRequest) return
      reviewLoadFailed.value = true
      reviewError.value = copy.value.messages.reviewLoadError
      vehicleReviews.value = []
    } finally {
      if (request === reviewRequest) reviewLoading.value = false
    }
  }

  async function openReviews (vehicle) {
    reviewVehicle.value = vehicle
    reviewSuccess.value = ''
    reviewError.value = ''
    vehicleReviews.value = []
    resetReviewForm()
    originalReview.value = JSON.stringify(reviewForm.value)
    reviewDialog.value = true
    await loadVehicleReviews(vehicle.transportlidzeklis_id)
  }

  async function submitReview () {
    if (!reviewVehicle.value) return

    if (!canReview.value) {
      reviewError.value = copy.value.messages.reviewOnlyClients
      return
    }

    if (!Number.isInteger(Number(reviewForm.value.vertejums)) || Number(reviewForm.value.vertejums) < 1 || Number(reviewForm.value.vertejums) > 5) {
      reviewError.value = copy.value.messages.reviewRatingRequired
      return
    }

    reviewSaving.value = true
    reviewError.value = ''
    reviewSuccess.value = ''

    try {
      const payload = {
        vertejums: Number(reviewForm.value.vertejums),
        komentars: (reviewForm.value.komentars || '').trim() || null,
      }

      let url = `/api/atsauksmes`
      let method = 'POST'

      if (ownReview.value?.atsauksme_id) {
        url = `/api/atsauksmes/${ownReview.value.atsauksme_id}`
        method = 'PUT'
      } else {
        payload.transportlidzeklis_id = reviewVehicle.value.transportlidzeklis_id
      }

      const response = await apiFetch(url, {
        method,
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      })

      const result = await response.json()
      if (!response.ok) {
        reviewError.value = result?.message || copy.value.messages.reviewSaveFailed
        return
      }

      reviewSuccess.value = result?.message || copy.value.messages.reviewSaved
      originalReview.value = JSON.stringify(reviewForm.value)
      await loadVehicleReviews(reviewVehicle.value.transportlidzeklis_id)
      await loadTransport({ quiet: true })
    } catch {
      reviewError.value = copy.value.messages.reviewSaveError
    } finally {
      reviewSaving.value = false
    }
  }

  function openCalendar (vehicle) {
    const fleet = isProvider.value && isOwnVehicle(vehicle) ? transportItems.value.filter(item => isOwnVehicle(item)) : []
    bookingFlow.value.openCalendar(vehicle, fleet, fleet.length > 0 ? null : searchFields())
  }

  function openReservation (vehicle) {
    if (!user.value && searchPeriod.value) {
      bookingFlow.value.open(vehicle, searchFields())
      return
    }
    if (!user.value) {
      snackbar.value = { show: true, text: copy.value.loginToReserve, color: 'error' }
      router.push(AUTH_ROUTE)
      return
    }
    if (!isClient.value) {
      snackbar.value = { show: true, text: copy.value.messages.reservationClientOnly, color: 'error' }
      return
    }
    bookingFlow.value.open(vehicle, searchFields())
  }

  function useNextPeriod (vehicle, fields) {
    nextVehicles.value = []
    bookingFlow.value.openCalendar(vehicle, [], fields)
  }

  // Datu ielāde no API.
  async function loadTransport ({ quiet = false } = {}) {
    const background = quiet && !isWorkspaceLoading.value && !errorText.value
    catalogRequest?.abort()
    const controller = new AbortController()
    catalogRequest = controller
    if (!background) {
      loading.value = true
      errorText.value = ''
    }
    try {
      const response = await apiFetch('/api/transport?view=map&include_periods=0', { signal: controller.signal, cache: 'no-store' })
      const data = await response.json()
      if (controller.signal.aborted) return
      if (!response.ok) {
        if (!background) errorText.value = data?.message || copy.value.messages.loadTransportFailed
        return
      }
      // Older API deployments return the existing flat catalogue.
      transportItems.value = Array.isArray(data) ? data : data.vehicles.map(vehicle => {
        vehicle.sniedzejs = data.providers[vehicle.sniedzejs_id]
        vehicle.pickup_location = vehicle.sniedzejs?.pickup_location
        vehicle.veids = data.types[vehicle.veids_id]
        return vehicle
      })
      if (detailVehicle.value) {
        const id = detailVehicle.value.transportlidzeklis_id
        detailVehicle.value = transportItems.value.find(vehicle => vehicle.transportlidzeklis_id === id) || null
      }
    } catch {
      if (!controller.signal.aborted && !background) errorText.value = copy.value.messages.loadTransportError
    } finally {
      if (catalogRequest === controller) {
        catalogRequest = null
        loading.value = false
        initialLoading.value = false
      }
    }
  }

  async function loadTypes () {
    try {
      const data = await fetchVehicleTypes()
      if (!disposed) transportTypes.value = data
    } catch {
      transportTypes.value = []
    }
  }

  function invalidateMapSize () {
    if (!mapInstance || !isMap.value || !mapViewport.value?.clientWidth || !mapViewport.value?.clientHeight) return
    const selected = activePoint.value
    mapInstance.invalidateSize({ pan: true, animate: false, debounceMoveend: true })
    if (isMobile.value && selected?.hasCoords) {
      mapInstance.panInside([selected.lat, selected.lng], {
        paddingTopLeft: [66, 26],
        paddingBottomRight: [66, 44],
        animate: false,
      })
    }
  }

  function updateMarkerSelection (id, selected) {
    const marker = markers.get(id)
    if (!marker) return
    marker.getElement()?.classList.toggle('is-selected', selected)
    marker.setZIndexOffset(selected ? 1000 : 0)
  }

  function ensureMap () {
    if (mapInstance || disposed) return
    mapStartup ??= import('leaflet')
      .then(leaflet => {
        if (disposed || !isMap.value) return
        L = leaflet.default
        initMap()
      })
      .catch(() => {
        if (!disposed) notifyError(copy.value.messages.loadTransportError)
      })
      .finally(() => { mapStartup = null })
    return mapStartup
  }

  function initMap () {
    mapInstance = L.map('map', { zoomControl: false, trackResize: false }).setView(
      restoring.value && restored?.center ? restored.center : [56.8796, 24.6032],
      restoring.value ? restored.zoom ?? 7 : 7,
    )
    markerIcon = L.divIcon({ className: 'marker-point', html: '<span></span>', iconSize: [44, 44], iconAnchor: [22, 22] })
    L.control.zoom({
      position: 'bottomright',
      zoomInTitle: t('mapControls.zoomIn'),
      zoomOutTitle: t('mapControls.zoomOut'),
    }).addTo(mapInstance)
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    }).addTo(mapInstance)
    mapInstance.on('moveend', updateMapBounds)
    updateMapBounds()
    mapResizeObserver = new ResizeObserver(() => {
      cancelAnimationFrame(mapResizeFrame)
      mapResizeFrame = requestAnimationFrame(invalidateMapSize)
    })
    mapResizeObserver.observe(mapViewport.value)
  }

  function updateMapBounds () {
    if (!mapInstance || disposed || viewMode.value !== 'map' || !mapViewport.value?.clientWidth) return
    const bounds = mapInstance.getBounds()
    const next = { north: bounds.getNorth(), south: bounds.getSouth(), west: bounds.getWest(), east: bounds.getEast() }
    if (Object.keys(next).some(key => next[key] !== mapBounds.value?.[key])) mapBounds.value = next
    renderMarkers()
  }

  // Pārzīmē marķierus pēc aktīvajiem filtriem un punktiem.
  function renderMarkers () {
    if (!mapInstance || disposed || !isMap.value) return
    const points = mappablePoints.value
    // Keep small sets available for keyboard navigation across the whole map.
    const bounds = points.length > 100 ? mapInstance.getBounds().pad(0.3) : null
    const visible = new Set()
    for (const point of points) {
      const { id, lat, lng, name } = point
      if (!point.hasCoords || (bounds && id !== selectedPointId.value && !bounds.contains([lat, lng]))) continue
      visible.add(id)
      let marker = markers.get(id)
      if (!marker) {
        marker = L.marker([lat, lng], { pointId: id, icon: markerIcon, title: name, alt: name })
        marker.on('click', () => selectPoint(id))
        marker.on('keydown', event => {
          if (event.originalEvent.key === 'Enter' || event.originalEvent.key === ' ') {
            L.DomEvent.preventDefault(event.originalEvent)
            void selectPoint(id, { focusResults: true })
          }
        })
        markers.set(id, marker)
      }
      if (!marker.getLatLng().equals([lat, lng])) marker.setLatLng([lat, lng])
      if (marker.options.title !== name) {
        marker.options.title = name
        marker.options.alt = name
        if (marker.getElement()) marker.getElement().title = name
      }
      if (!mapInstance.hasLayer(marker)) {
        marker.addTo(mapInstance)
        if (id === selectedPointId.value) updateMarkerSelection(id, true)
      }
    }
    for (const [id, marker] of markers) {
      if (!visible.has(id) && mapInstance.hasLayer(marker)) marker.remove()
    }
    const popup = markerPopup.value
    if (!popup) return
    const point = points.find(item => item.id === popup.point.id)
    if (!point) mapInstance.closePopup()
    else if (point !== popup.point) markerPopup.value = { ...popup, point }
  }

  function showPointPopup (marker) {
    const id = marker.options.pointId
    if (markerPopup.value?.point.id === id) return
    const point = mappablePoints.value.find(item => item.id === id)
    if (!point) return
    const content = document.createElement('div')
    content.className = 'map-popup-content'
    const popup = L.popup({ autoPan: false, offset: [0, -16] })
      .setLatLng(marker.getLatLng())
      .setContent(content)
    popup.on('remove', () => {
      if (markerPopup.value?.target === content) markerPopup.value = null
    })
    popup.openOn(mapInstance)
    markerPopup.value = { point, target: content }
    nextTick(() => {
      if (markerPopup.value?.target === content) popup.update()
    })
  }

  // Mēģina atrast koordinātas punktiem, kuriem tās nav saglabātas.
  async function resolveMissingPointCoords () {
    const toResolve = points.value.filter(point => !point.hasCoords && !pointCoordsOverride.value[point.id] && !attemptedGeocodes.has(point.id))

    for (const point of toResolve) {
      if (disposed) return
      if (attemptedGeocodes.has(point.id)) continue
      if (!point.geocodeQuery) continue
      attemptedGeocodes.add(point.id)

      try {
        const query = encodeURIComponent(point.geocodeQuery)
        const response = await fetch(`https://nominatim.openstreetmap.org/search?format=json&limit=1&q=${query}`, { signal: geocodeController.signal })
        if (!response.ok) continue
        const result = await response.json()
        const first = result?.[0]
        if (!first || disposed) continue
        const lat = toValidCoordinate(first.lat, 90)
        const lng = toValidCoordinate(first.lon, 180)
        if (lat === null || lng === null) continue

        pointCoordsOverride.value = {
          ...pointCoordsOverride.value,
          [point.id]: {
            lat,
            lng,
          },
        }
      } catch {
        continue
      }
    }
  }

  function locateUser () {
    requestLocation(async position => {
      if (!mapInstance) await ensureMap()
      if (isMap.value) mapInstance?.setView([position.lat, position.lng], 12)
    })
  }

  async function resetMap () {
    if (!mapInstance) await ensureMap()
    if (!mapInstance || !isMap.value) return
    const coordinates = mappablePoints.value.filter(point => point.hasCoords).map(point => [point.lat, point.lng])
    if (coordinates.length > 0) {
      mapInstance.fitBounds(coordinates, {
        paddingTopLeft: isMobile.value ? [64, 24] : [24, 24],
        paddingBottomRight: [64, 42],
        maxZoom: 12,
        animate: false,
      })
    } else mapInstance.setView([56.8796, 24.6032], 7)
  }

  function handleViewportChange (event) {
    cancelSheetDrag()
    isMobile.value = event.matches
    if (isMobile.value) {
      mapInstance?.closePopup()
      if (activePoint.value) sheetPosition.value = 'half'
    }
  }

  function updateVisualViewport () {
    // At 1× zoom, a shorter visual viewport can indicate an on-screen keyboard.
    keyboardViewport.value = visualViewport?.scale === 1 && visualViewport.height < window.innerHeight - 1
      ? { top: visualViewport.offsetTop, height: visualViewport.height }
      : null
  }

  function handleUserUpdated (event) {
    user.value = event.detail
  }

  onMounted(() => {
    mobileQuery.addEventListener('change', handleViewportChange)
    visualViewport?.addEventListener('resize', updateVisualViewport)
    visualViewport?.addEventListener('scroll', updateVisualViewport)
    updateVisualViewport()
    window.addEventListener('user-updated', handleUserUpdated)
    if (isMap.value) {
      Promise.resolve(ensureMap()).finally(() => { mapReady.value = true })
    }
    void loadTransport()
    void loadTypes()
  })

  onBeforeUnmount(() => {
    if (!restoring.value) {
      const center = mapInstance?.getCenter()
      entry.save({
        filters: { ...filters.value, licenceCategories: [...filters.value.licenceCategories] },
        draftFilters: { ...draftFilters.value, licenceCategories: [...draftFilters.value.licenceCategories] },
        sort: sortOrder.value,
        mode: viewMode.value,
        period: searchPeriod.value?.slice(),
        pointId: selectedPointId.value,
        pointCoords: { ...pointCoordsOverride.value },
        page: selectedPointVehiclePage.value,
        scrollTop: resultsScroll.value?.scrollTop ?? 0,
        sidebarOpen: sidebarOpen.value,
        sheet: sheetPosition.value,
        userPosition: userPosition.value,
        center: center && [center.lat, center.lng],
        zoom: mapInstance?.getZoom(),
      })
    }
    reviewRequest++
    disposed = true
    mobileQuery.removeEventListener('change', handleViewportChange)
    visualViewport?.removeEventListener('resize', updateVisualViewport)
    visualViewport?.removeEventListener('scroll', updateVisualViewport)
    window.removeEventListener('user-updated', handleUserUpdated)
    catalogRequest?.abort()
    geocodeController.abort()
    mapResizeObserver?.disconnect()
    cancelAnimationFrame(mapResizeFrame)
    for (const marker of markers.values()) marker.off()
    markers.clear()
    mapInstance?.off('moveend', updateMapBounds)
    mapInstance?.remove()
    mapInstance = null
  })

  watch(points, points => {
    const ids = new Set(points.map(point => point.id))
    for (const [id, marker] of markers) {
      if (ids.has(id)) continue
      marker.remove().off()
      markers.delete(id)
    }
    if (isMap.value) void resolveMissingPointCoords()
  })
  watch(mappablePoints, renderMarkers)
  watch(copy, () => {
    for (const [selector, key] of [['.leaflet-control-zoom-in', 'zoomIn'], ['.leaflet-control-zoom-out', 'zoomOut']]) {
      const control = mapViewport.value?.querySelector(selector)
      if (!control) continue
      const label = t(`mapControls.${key}`)
      control.title = label
      control.setAttribute('aria-label', label)
    }
  })

  watch(filteredPoints, () => {
    if (!restoring.value && !periodBusy.value && !periodFailed.value && selectedPointId.value !== null && !selectedPoint.value) selectedPointId.value = null
  })
  watch([filters, sortOrder, searchPeriod], () => {
    restoring.value = false
    selectedPointVehiclePage.value = 1
    if (resultsScroll.value) resultsScroll.value.scrollTop = 0
  }, { deep: true })
  watch(searchPeriod, period => {
    if (period && isMap.value && isMobile.value && sheetPosition.value === 'collapsed') sheetPosition.value = 'half'
  })
  watch(() => filters.value.companyId, id => {
    if (id && filteredPoints.value.some(point => point.id === id)) void selectPoint(id)
    else if (!id) selectedPointId.value = null
  })
  watch(selectedPointId, (id, previous) => {
    selectedPointVehiclePage.value = 1
    updateMarkerSelection(previous, false)
    const marker = markers.get(id)
    if (isMap.value && id !== null && (!marker || !mapInstance?.hasLayer(marker))) renderMarkers()
    updateMarkerSelection(id, true)
    if (!selectedPoint.value) mapInstance?.closePopup()
  })
  watch(viewMode, async mode => {
    restoring.value = false
    filtersOpen.value = false
    if (mode === 'map' && isMobile.value && sheetPosition.value === 'expanded') {
      sheetPosition.value = selectedPoint.value ? 'half' : 'collapsed'
    }
    cancelSheetDrag()
    await nextTick()
    if (resultsScroll.value) resultsScroll.value.scrollTop = 0
    if (mode === 'map') {
      await ensureMap()
      if (!mapInstance || !isMap.value) return
      void resolveMissingPointCoords()
      invalidateMapSize()
      renderMarkers()
      const point = mappablePoints.value.find(item => item.id === selectedPointId.value)
      if (!point?.hasCoords) return
      if (isMobile.value && sheetPosition.value === 'collapsed') sheetPosition.value = 'half'
      if (!mapInstance.getBounds().contains([point.lat, point.lng])) {
        mapInstance.panTo([point.lat, point.lng], { animate: false })
      }
      focusSelectedMarker()
    }
  })

  watch([selectedPointVehiclePageCount, isMap, activePoint], ([pageCount, mapMode, point]) => {
    if (!restoring.value && (!mapMode || point) && selectedPointVehiclePage.value > pageCount) {
      selectedPointVehiclePage.value = pageCount
    }
  })

  watch([isWorkspaceLoading, periodBusy, periodFailed, errorText, mapReady, showBrowseControls, visibleSheet], async () => {
    if (!restoring.value || isWorkspaceLoading.value || periodBusy.value || periodFailed.value || errorText.value || (isMap.value && !mapReady.value)) return
    if (!selectedPoint.value) selectedPointId.value = null
    await nextTick()
    if (!restoring.value || disposed) return
    selectedPointVehiclePage.value = Math.min(selectedPointVehiclePage.value, selectedPointVehiclePageCount.value)
    await nextTick()
    if (!restoring.value || disposed || !resultsScroll.value) return
    if (showBrowseControls.value && (!isMap.value || !isMobile.value || visibleSheet.value !== 'collapsed')) {
      resultsScroll.value.scrollTop = restored.scrollTop
    }
    restoring.value = false
  })

</script>

<style scoped>
.map-page { display: flex; flex: 1; min-height: 0; min-width: 0; width: 100%; overflow: hidden; color: var(--er-text); }
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }

.browse-layout {
  --catalog-width: 1600px;
  --catalog-gutter: clamp(16px, 2.4vw, 36px);
  position: relative;
  isolation: isolate;
  display: grid;
  flex: 1;
  grid-template-columns: clamp(340px, 30vw, 420px) minmax(0, 1fr);
  grid-template-rows: auto minmax(0, 1fr);
  min-width: 0;
  min-height: 0;
  background: var(--er-surface);
}
.browse-controls {
  grid-area: 1 / 1;
  z-index: 2;
  display: grid;
  grid-template: 'view view view' auto 'search search search' auto 'filters dates sort' auto / max-content max-content minmax(0, 1fr);
  gap: 10px;
  align-items: center;
  min-width: 0;
  padding: 16px;
  border-block-end: 1px solid var(--er-stroke);
  border-inline-end: 1px solid var(--er-stroke);
  background: var(--er-surface);
}
.browse-view { grid-area: view; display: flex; align-items: center; gap: 8px; min-width: 0; }
.browse-view .map-view-switch { flex: 1; }
.toolbar-dates { grid-area: dates; }
.toolbar-dates :deep(.v-btn) { min-height: 44px; }
.sidebar-toggle, .browse-search button, .sheet-step {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  gap: 8px;
  min-width: 44px;
  min-height: 44px;
  border-radius: var(--er-radius-sm);
  color: var(--er-text-muted);
  font-size: .82rem;
  font-weight: 800;
  cursor: pointer;
}
.sidebar-toggle:hover, .browse-search button:hover, .sheet-step:hover:not(:disabled) { background: var(--er-bg-soft); color: var(--er-text); }
.browse-search, .workspace-sort {
  display: flex;
  align-items: center;
  min-width: 0;
  min-height: 46px;
  border: 1px solid var(--er-stroke-strong);
  border-radius: 999px;
  background: var(--er-bg);
  color: var(--er-text-muted);
}
.browse-search:focus-within, .workspace-sort:focus-within { outline: 2px solid var(--er-primary-strong); outline-offset: 1px; }
.browse-search { grid-area: search; gap: 8px; padding-inline: 13px 0; }
.browse-search > .v-icon { flex-shrink: 0; }
.browse-search input, .workspace-sort select {
  flex: 1;
  min-width: 0;
  min-height: 44px;
  outline: none;
  color: var(--er-text);
  background: transparent;
  font-size: .85rem;
  font-weight: 650;
  text-overflow: ellipsis;
}
.browse-search input:not(:has(+ button)) { padding-inline-end: 13px; }
.browse-search input::placeholder { opacity: 1; color: var(--er-text-muted); }
.browse-search input::-webkit-search-cancel-button { display: none; }
.browse-search button { border-radius: 50%; }
.workspace-sort { grid-area: sort; position: relative; }
.workspace-sort select { width: 100%; padding-inline: 33px 30px; border-radius: inherit; appearance: none; cursor: pointer; }
.workspace-sort option { background: var(--er-surface); color: var(--er-text); }
.workspace-sort .v-icon { position: absolute; inset-inline-start: 10px; pointer-events: none; }
.workspace-sort .v-icon:last-child { inset-inline: auto 9px; }
.toolbar-filter {
  grid-area: filters;
  min-height: 46px;
  padding-inline: 13px;
  border-radius: 999px;
  font-size: .83rem;
}
.toolbar-filter.v-btn--variant-outlined { border-color: var(--er-stroke-strong); }
.toolbar-count {
  display: inline-grid;
  place-items: center;
  min-width: 22px;
  height: 22px;
  margin-inline-start: 6px;
  padding-inline: 4px;
  border-radius: 999px;
  background: var(--er-on-primary);
  color: var(--er-primary-strong);
  font-size: .72rem;
}
.is-sidebar-collapsed { grid-template-columns: minmax(0, 1fr); }
.is-sidebar-collapsed .browse-controls {
  position: absolute;
  inset-block-start: 14px;
  inset-inline-start: 14px;
  grid-template: 'view' auto / max-content;
  padding: 4px 8px 4px 4px;
  border: 1px solid var(--er-stroke);
  border-radius: 999px;
  box-shadow: var(--er-shadow-md);
}
.is-sidebar-collapsed .sidebar-toggle { padding-inline: 8px 12px; border-radius: 999px; color: var(--er-primary-strong); }
.is-sidebar-collapsed .map-viewport { grid-column: 1; }

.map-viewport { grid-area: 1 / 2 / 3; position: relative; min-width: 0; min-height: 0; overflow: hidden; isolation: isolate; background: var(--er-bg-soft); }
.map-canvas { width: 100%; height: 100%; background: var(--er-bg-soft); }
:global([data-theme='dark'] .map-canvas .leaflet-tile-pane) { filter: brightness(.76) saturate(.72); }
.map-actions {
  position: absolute;
  z-index: 500;
  inset-inline-end: 12px;
  inset-block-end: 120px;
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.map-actions button {
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  border: 1px solid var(--er-stroke);
  border-radius: var(--er-radius-sm);
  background: var(--er-surface);
  color: var(--er-text);
  box-shadow: var(--er-shadow-sm);
  cursor: pointer;
}
.map-actions button:hover:not(:disabled) { background: var(--er-bg-soft); color: var(--er-primary-strong); }
.map-actions button:disabled { opacity: .7; cursor: progress; }
:deep(.leaflet-control-zoom) {
  overflow: hidden;
  margin: 0 12px 8px 0 !important;
  border: 1px solid var(--er-stroke) !important;
  border-radius: var(--er-radius-sm);
  box-shadow: var(--er-shadow-sm);
}
:deep(.leaflet-control-zoom a) {
  width: 44px;
  height: 44px;
  background: var(--er-surface);
  color: var(--er-text);
  border-color: var(--er-stroke);
  font-size: 22px;
  line-height: 44px;
}
:deep(.leaflet-control-zoom a:hover) { background: var(--er-bg-soft); color: var(--er-primary-strong); }
:deep(.leaflet-control-zoom a:focus-visible) { outline: 2px solid var(--er-primary-strong); outline-offset: -3px; }
:deep(.leaflet-control-zoom a.leaflet-disabled) { color: var(--er-text-muted); }
:deep(.leaflet-control-attribution) { max-width: 100%; background: var(--er-surface); color: var(--er-text-muted); line-height: 16px; }
:deep(.leaflet-control-attribution a) { color: var(--er-text-muted); }
:deep(.leaflet-popup-content-wrapper), :deep(.leaflet-popup-tip) { background: var(--er-surface); color: var(--er-text); }
:deep(.leaflet-popup-content) { margin: 13px 36px 13px 15px; font-family: var(--er-body-font); line-height: 1.5; overflow-wrap: anywhere; }
:deep(.leaflet-container a.leaflet-popup-close-button) { width: 44px; height: 44px; color: var(--er-text-muted); line-height: 44px; }
:deep(.marker-point) { display: grid; place-items: center; }
:deep(.marker-point span) { width: 24px; height: 24px; border: 3px solid var(--er-marker-border); border-radius: 50%; background: var(--er-primary-strong); box-shadow: 0 3px 14px rgb(0 0 0 / 30%); }
:deep(.marker-point.is-selected span) { background: var(--er-secondary); outline: 4px solid var(--er-primary); outline-offset: 3px; }
.map-canvas :deep(.map-popup-content) { color: var(--er-text-muted); font-size: .85rem; }
.map-canvas :deep(.map-popup-content strong) { color: var(--er-text); font-size: 1rem; }

.map-workspace { grid-area: 2 / 1; display: flex; flex-direction: column; min-width: 0; min-height: 0; border-inline-end: 1px solid var(--er-stroke); background: var(--er-surface); }
.results-scroll { flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; scrollbar-width: thin; }
.results-back-to-top { margin: 4px max(12px, env(safe-area-inset-right)) max(8px, env(safe-area-inset-bottom)) 12px; }
.catalog-skeleton { --er-skeleton-tracks: repeat(auto-fill, minmax(min(100%, 280px), 1fr)); --er-skeleton-gap: clamp(12px, 1.65vw, 24px); }
.catalog-skeleton--compact { --er-skeleton-image-height: clamp(150px, 42vw, 190px); }
.results-content { display: grid; align-content: start; gap: 14px; padding: 16px 16px 24px; }
.results-overview { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 12px; min-width: 0; }
.results-heading { min-width: 0; }
.results-heading h1 { font-size: clamp(1.45rem, 3vw, 2rem); line-height: 1.15; font-weight: 800; }
.results-heading h2, .location-summary h2 { font-size: 1.22rem; line-height: 1.25; font-weight: 800; }
.results-heading p { margin-top: 4px; color: var(--er-text-muted); font-size: .84rem; }
.point-count { color: var(--er-text-muted); font-size: .8em; font-weight: 650; }
.applied-filters { display: flex; align-items: flex-start; gap: 6px; min-width: 0; }
.applied-filters .active-filters { min-width: 0; }
.applied-filters .clear-filters { flex: 0 0 auto; min-height: 44px; }
.active-filters { display: flex; flex-wrap: wrap; gap: 6px; align-items: start; }
.filter-chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 44px;
  max-width: 100%;
  padding: 5px 12px;
  border-radius: 999px;
  background: var(--er-primary-soft);
  color: var(--er-primary-strong);
  font-size: .78rem;
  font-weight: 800;
  text-align: start;
  cursor: pointer;
}
.filter-chip span { overflow-wrap: anywhere; }
.filter-chip .v-icon { flex-shrink: 0; }
.filter-chip:hover { background: var(--er-bg-soft); }
.clear-filters, .toolbar-add, .location-back, .vehicle-pagination .v-btn, .dialog-state .v-btn { min-height: 44px; max-width: 100%; border-radius: 999px; }
.clear-filters { padding-inline: 10px; font-size: .78rem; }
.toolbar-add :deep(.v-btn__content), .dialog-state :deep(.v-btn__content) { white-space: normal; }
.selected-location { display: grid; flex: 1 1 100%; gap: 8px; min-width: 0; }
.location-back { justify-self: start; padding-inline: 8px 14px; color: var(--er-primary-strong); }
.location-summary {
  display: grid;
  justify-items: start;
  gap: 3px;
  padding: 16px;
  border-radius: var(--er-radius-lg);
  min-width: 0;
  width: 100%;
  grid-template-columns: minmax(0, 1fr);
  border: 1px solid var(--er-stroke);
  background: var(--er-bg-soft);
  color: var(--er-text);
  overflow-wrap: anywhere;
}
.location-summary h1 { font-size: clamp(1.35rem, 3vw, 1.85rem); line-height: 1.2; font-weight: 800; }
.location-summary :is(h1, h2) { color: var(--er-text); }
.location-address, .location-summary p { display: flex; align-items: center; gap: 8px; max-width: 100%; color: var(--er-text-muted); font-size: .88rem; }
.location-address > .v-icon, .location-summary p > .v-icon { flex: none; color: var(--er-primary-strong); }
.map-page :deep(.address-navigation__trigger) { min-height: 44px; }
.location-profile, :deep(.popup-company-link) {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 44px;
  margin-top: 8px;
  padding-inline: 14px;
  border-radius: 999px;
  background: var(--er-primary-soft);
  color: var(--er-secondary);
  font: 800 .875rem var(--er-body-font);
  text-decoration: none;
  cursor: pointer;
}
.location-profile:is(:hover, :focus-visible, :active), :deep(.popup-company-link:is(:hover, :focus-visible, :active)) { text-decoration: underline; text-underline-offset: 3px; }
#results-sort { display: none; }

.is-list { grid-template-columns: minmax(0, 1fr); background: var(--er-bg); }
.is-list .browse-controls {
  grid-template: 'view search dates filters sort' auto / auto minmax(0, 1fr) auto max-content minmax(145px, 220px);
  width: 100%;
  max-width: var(--catalog-width);
  margin-inline: auto;
  padding-inline: var(--catalog-gutter);
  border-inline-end: 0;
  background: var(--er-bg);
}
.is-list .map-workspace { border: 0; background: var(--er-bg); }
.is-list .results-content { max-width: var(--catalog-width); margin-inline: auto; padding: 20px var(--catalog-gutter) 32px; }
.vehicle-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr)); gap: clamp(12px, 1.65vw, 24px); }
.vehicle-grid--compact { grid-template-columns: minmax(0, 1fr); gap: 14px; }
.vehicle-pagination { display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: 6px 12px; padding-block: 12px 4px; border-top: 1px solid var(--er-stroke); }
.vehicle-range { width: 100%; text-align: center; font-size: .9rem; font-weight: 700; }
.vehicle-grid:focus-visible { outline: 2px solid var(--er-primary); outline-offset: 3px; border-radius: var(--er-radius-lg); }
.vehicle-pagination__info { color: var(--er-text-muted); font-size: .875rem; }
@media (min-width: 1280px) {
  .list-catalog .vehicle-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
  .catalog-skeleton { --er-skeleton-tracks: repeat(4, minmax(0, 1fr)); }
}

.browse-layout.is-mobile { grid-template-columns: minmax(0, 1fr); }
.is-mobile .browse-controls {
  grid-template: 'search dates filters view' auto / minmax(0, 1fr) 44px 46px auto;
  gap: 8px;
  padding: 8px max(10px, env(safe-area-inset-right)) 8px max(10px, env(safe-area-inset-left));
  border-inline-end: 0;
}
.is-mobile .browse-search { padding-inline-start: 10px; gap: 6px; }
.is-mobile .browse-view { gap: 4px; }
.is-mobile .browse-search input, .is-mobile .workspace-sort select { font-size: 1rem; }
.is-mobile .toolbar-filter { width: 46px; min-width: 0; padding: 0; }
.is-mobile .toolbar-dates :deep(.v-btn) { width: 44px; }
.is-mobile .toolbar-filter:focus-visible { outline-offset: -4px; outline-color: currentColor; }
.is-mobile .toolbar-count { position: absolute; z-index: 1; top: -5px; right: -5px; color: var(--er-on-primary); background: var(--er-primary-strong); border: 2px solid var(--er-surface); }
.is-mobile .map-workspace { border-inline-end: 0; padding-block-end: env(safe-area-inset-bottom); }
.is-mobile .results-content { padding-inline: max(12px, env(safe-area-inset-left)) max(12px, env(safe-area-inset-right)); }
.is-mobile .results-overview { display: grid; grid-template-columns: minmax(0, 1fr) 46px; }
.is-mobile #results-sort { display: block; grid-area: 1 / 2; }
.is-mobile .workspace-sort select { padding: 0; opacity: 0; }
.is-mobile .workspace-sort .v-icon { inset-inline-start: 12px; }
.is-mobile .workspace-sort.has-sort { color: var(--er-secondary); background: var(--er-primary-soft); }
.is-mobile .selected-location { display: contents; }
.is-mobile .location-back { padding-inline: 6px; height: auto; }
.is-mobile .location-back :deep(.v-btn__content) { white-space: normal; }
.is-mobile .location-summary, .is-mobile .toolbar-add { grid-column: 1 / -1; }
.is-mobile .location-summary { padding: 12px 14px; border-radius: var(--er-radius-md); }
.is-mobile .location-profile { margin-top: 4px; }
.is-mobile[data-sheet] .has-point {
  grid-template-columns: 44px minmax(0, 1fr) 46px;
  align-items: center;
  gap: 4px 8px;
  padding: 8px 10px 12px;
  border-radius: var(--er-radius-md);
  border: 1px solid var(--er-stroke);
  background: var(--er-bg-soft);
}
.is-mobile[data-sheet] .has-point #results-sort { grid-column: 3; }
.is-mobile[data-sheet] .location-back { grid-area: 1 / 1; width: 44px; background: var(--er-surface); }
.is-mobile[data-sheet] .location-summary { display: contents; }
.is-mobile[data-sheet] .location-summary h2 { grid-area: 1 / 2; font-size: 1.1rem; }
.is-mobile[data-sheet] .location-summary :is(.location-address, p, .location-profile) { grid-column: 1 / -1; }
.is-mobile[data-sheet] .location-summary :is(.location-address, p) { padding-inline: 4px; }
.is-mobile[data-sheet] .location-profile { justify-self: start; }
.is-mobile[data-sheet] {
  --sheet-peek: calc(60px + env(safe-area-inset-bottom));
  --preview-height: min(max(48%, 268px), 100% - 180px);
  grid-template-rows: auto minmax(0, 1fr) var(--preview-height);
}
.is-mobile[data-sheet='collapsed'] { grid-template-rows: auto minmax(0, 1fr) var(--sheet-peek); }
.is-mobile[data-sheet='expanded'] .sheet-handle { color: var(--er-secondary); background: var(--er-primary-soft); }
.is-mobile[data-sheet='expanded'] .sheet-grip { display: none; }
.is-mobile[data-sheet='expanded'] .results-scroll { animation: reveal-results .16s ease-out; }
@keyframes reveal-results { from { opacity: .6; transform: translateY(10px); } }
.is-mobile[data-sheet] .map-viewport { grid-area: 2 / 1; }
.is-mobile[data-sheet] .map-workspace {
  z-index: 1;
  grid-area: 3 / 1;
  border-radius: var(--er-radius-lg) var(--er-radius-lg) 0 0;
  box-shadow: var(--er-shadow-lg);
}
.is-mobile[data-sheet='expanded'] .map-workspace { grid-row: 2 / 4; border-radius: 0; }
.is-mobile[data-sheet] .results-scroll { overscroll-behavior: none; }
.is-mobile[data-sheet] .results-heading h2 { font-size: 1.1rem; }
.is-mobile .active-filters { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: thin; }
.is-mobile .applied-filters .active-filters { flex: 1 1 auto; padding: 3px; margin: -3px; }
.is-mobile .active-filters > * { flex: none; }
.is-mobile .clear-filters { width: 44px; height: 44px; }
.is-mobile .filter-chip { max-width: calc(100% - 52px); }
.is-mobile .filter-chip span { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.is-mobile[data-sheet] .results-content { padding-top: 8px; }
.sheet-header {
  display: grid;
  flex: none;
  grid-template-columns: 44px minmax(0, 1fr) 44px;
  align-items: center;
  gap: 6px;
  min-height: 60px;
  border-bottom: 1px solid var(--er-stroke);
  padding-inline: max(10px, env(safe-area-inset-left)) max(10px, env(safe-area-inset-right));
}
.is-mobile:not([data-sheet='collapsed']) .sheet-header { min-height: 46px; }
.sheet-step { border-radius: 50%; }
.sheet-step:disabled { opacity: .35; cursor: default; }
.sheet-handle {
  display: grid;
  justify-items: center;
  align-content: center;
  gap: 5px;
  min-width: 0;
  min-height: 44px;
  padding-inline: 6px;
  border-radius: var(--er-radius-sm);
  color: var(--er-text);
  font-size: .9rem;
  font-weight: 800;
  touch-action: none;
  user-select: none;
  cursor: grab;
}
.sheet-handle:active { cursor: grabbing; }
.sheet-grip { width: 38px; height: 4px; border-radius: 99px; background: var(--er-text-muted); opacity: .6; }
.sheet-title { min-width: 0; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.is-mobile .map-actions { inset-inline: max(10px, env(safe-area-inset-left)) auto; inset-block-end: 20px; }
.is-mobile :deep(.leaflet-control-zoom) { margin: 0 max(10px, env(safe-area-inset-right)) 4px 0 !important; }
@media (max-height: 500px) {
  .is-mobile[data-sheet] { --preview-height: max(var(--sheet-peek), 100% - 180px); }
}
@media (prefers-reduced-motion: reduce) { .map-page :deep(*) { transition-duration: .01ms !important; animation-duration: .01ms !important; scroll-behavior: auto !important; } }

.rental-dialog__card :deep(.v-card-title) { display: flex; align-items: flex-start; flex-wrap: wrap; gap: 12px; }
.rental-dialog__card :deep(.v-card-title .v-chip) { flex: 0 0 auto; }
.rental-dialog__card :deep(.v-card-actions) { border-top: 1px solid var(--er-stroke); background: var(--er-panel-soft); }
.rental-dialog__card :deep(.v-card-actions .v-btn) { min-height: 44px; border-radius: 999px; }
.rental-dialog__card :deep(.v-card-actions .v-spacer) { min-width: 0; }
.rental-dialog__card :deep(.v-card--variant-outlined) { border: 1px solid var(--er-stroke); border-radius: 18px; background: var(--er-surface-strong); box-shadow: none; }
.rental-dialog__card :deep(.v-card--variant-outlined .v-card-text) { padding: 18px !important; }
.dialog-state { display: flex; align-items: center; justify-content: center; flex-wrap: wrap; gap: 12px; padding: 28px 20px; border: 1px dashed var(--er-stroke); border-radius: 18px; background: var(--er-panel-soft); color: var(--er-text-muted); font-size: .875rem; line-height: 1.6; text-align: center; }
.dialog-state .v-icon { color: var(--er-primary); }
@media (max-width: 599px) {
 .rental-dialog__card :deep(.v-card-actions) { gap: 8px; }
 .rental-dialog__card :deep(.v-card-actions .v-btn) { font-size: .75rem; flex: 1 1 auto; }
 .rental-dialog__card :deep(.v-card-actions .v-spacer) { display: none; }
 .rental-dialog__card :deep(.v-card--variant-outlined .v-card-text) { padding: 14px !important; }
}

</style>
