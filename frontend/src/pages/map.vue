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
          class="results-scroll"
          :inert="isMap && isMobile && visibleSheet === 'collapsed'"
        >
          <div class="results-content">
            <div v-if="filterChips.length > 0" :aria-label="copy.activeFilters" class="active-filters" role="group">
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
                  <RouterLink class="location-profile" :to="buildCompanyRoute(activePoint.id)">
                    {{ copy.viewProvider }} <v-icon icon="mdi-arrow-top-right" size="17" />
                  </RouterLink>
                </div>
              </div>
              <div v-else class="results-heading">
                <component :is="isMap ? 'h2' : 'h1'" ref="resultsHeading" tabindex="-1">
                  {{ isMap ? copy.rentalPoints : copy.catalogTitle }}
                  <span v-if="isMap && !isWorkspaceLoading && !errorText" class="point-count">({{ visibleMapPoints.length }})</span>
                </component>
                <p v-if="!isWorkspaceLoading && !errorText" aria-live="polite">
                  {{ catalogVehicles.length === 1 ? copy.singleResult : t('map.resultCount', { count: catalogVehicles.length }) }}
                </p>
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
            <div v-else-if="isWorkspaceLoading" class="dialog-state" role="status">
              <v-progress-circular color="primary" indeterminate size="22" />{{ copy.loading }}
            </div>
            <div v-else-if="errorText" class="dialog-state" role="alert">
              {{ errorText }}<v-btn variant="text" @click="loadTransport">{{ copy.retry }}</v-btn>
            </div>
            <div v-else-if="filteredPoints.length === 0" class="dialog-state">
              <v-icon icon="mdi-magnify-close" />{{ copy.noResults }}<v-btn variant="text" @click="resetFilters">{{ copy.resetFilters }}</v-btn>
            </div>
            <div v-else-if="isMap && visibleMapPoints.length === 0" aria-live="polite" class="dialog-state">
              <v-icon icon="mdi-map-search-outline" />{{ copy.noVehiclesInArea }}
              <v-btn variant="text" @click="resetMap">{{ copy.showAllPoints }}</v-btn>
            </div>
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
                  :details="buildVehicleDetails(vehicle)"
                  :provider="vehicleProviders.get(vehicle.transportlidzeklis_id)"
                  :show-location="!activePoint"
                  :vehicle="vehicle"
                  @details="detailVehicle = vehicle"
                  @edit="openEditVehicle(vehicle)"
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
      </section>
    </div>

    <DiscardChanges ref="discardChanges" />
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
    <RentalDialog
      v-if="isProvider"
      :is-mobile="isMobile"
      :model-value="providerDialog"
      return-focus=".toolbar-add"
      :style="dialogViewportStyle"
      :title="copy.addVehicle"
      width="680"
      @update:model-value="closeProvider"
    >
      <div class="provider-panel">
        <v-form @submit.prevent="submitVehicle">
          <v-select
            v-model="newVehicle.veids_id"
            density="compact"
            item-title="title"
            item-value="value"
            :items="typeOptions"
            :label="copy.vehicleFields.type"
            variant="outlined"
          />
          <v-text-field v-model="newVehicle.marka" density="compact" :label="copy.vehicleFields.brand" variant="outlined" />
          <v-text-field v-model="newVehicle.modelis" density="compact" :label="copy.vehicleFields.model" variant="outlined" />
          <DrivingLicenceSelect v-model="newVehicle.vaditaja_apliecibas_kategorija" />
          <v-select
            v-model="newVehicle.atrumkarba"
            density="compact"
            :items="gearboxOptions"
            :label="copy.vehicleFields.gearbox"
            variant="outlined"
          />
          <v-select
            v-model="newVehicle.degvielas_veids"
            density="compact"
            :items="fuelOptions"
            :label="copy.vehicleFields.fuel"
            variant="outlined"
          />
          <v-text-field
            v-model.number="newVehicle.dienas_nomas_cena"
            density="compact"
            :label="copy.vehicleFields.dailyPrice"
            min="0"
            type="number"
            variant="outlined"
          />
          <v-select
            v-model="newVehicle.statuss"
            density="compact"
            :items="statusOptions"
            :label="copy.vehicleFields.status"
            variant="outlined"
          />
          <v-text-field
            v-model="newVehicle.registracijas_numurs"
            density="compact"
            :label="copy.vehicleFields.registrationNumber"
            variant="outlined"
          />
          <section class="provider-photos mb-3">
            <h3 class="text-subtitle-2 font-weight-bold">{{ t('vehiclePhotos.title') }}</h3>
            <p class="text-caption text-medium-emphasis mb-2">{{ t('vehiclePhotos.hint') }}</p>
            <VehiclePhotoPicker
              v-model="newPhotos"
              v-model:primary="newPrimaryPhoto"
              v-model:processing="processingNewPhotos"
              :disabled="providerLoading"
              select-primary
            />
          </section>
          <v-btn
            block
            class="mt-2"
            color="primary"
            :disabled="newPhotos.length === 0 || processingNewPhotos || !newVehicle.vaditaja_apliecibas_kategorija"
            :loading="providerLoading"
            rounded="pill"
            type="submit"
          >
            {{ copy.save }}
          </v-btn>
        </v-form>
      </div>
    </RentalDialog>

    <RentalDialog
      :is-mobile="isMobile"
      :model-value="!!detailVehicle"
      :title="copy.vehicleDetails"
      width="600"
      @update:model-value="detailVehicle = null"
    >
      <template v-if="detailVehicle">
        <RentalVehicleCard
          :available="isVehicleAvailable(detailVehicle)"
          :can-edit="isProvider && isOwnVehicle(detailVehicle)"
          :can-reserve="isClient || !user"
          :details="buildVehicleDetails(detailVehicle)"
          :provider="vehicleProviders.get(detailVehicle.transportlidzeklis_id)"
          :show-details="false"
          :vehicle="detailVehicle"
          @details="detailVehicle = null"
          @edit="openEditVehicle(detailVehicle); detailVehicle = null"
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

    <v-dialog max-width="520" :model-value="reservationDialog" @update:model-value="closeReservation">
      <v-card class="rental-dialog__card">
        <v-card-title class="font-weight-bold">{{ copy.reservationTitle }}</v-card-title>
        <v-divider />
        <v-card-text class="pa-4">
          <div v-if="activeVehicle">
            <div class="text-subtitle-2 font-weight-bold mb-2">
              {{ activeVehicle.marka }} {{ activeVehicle.modelis }}
            </div>
            <div class="text-caption opacity-70 mb-3">
              {{ typeLabel(activeVehicle.veids?.nosaukums) || '—' }} • {{ formatPrice(activeVehicle.dienas_nomas_cena) }} / {{ copy.perDay }}
            </div>
          </div>
          <div class="text-body-2 mb-2">{{ copy.selectPeriod }}</div>
          <v-row class="reservation-period-fields" dense>
            <v-col cols="6">
              <v-menu v-model="startDatePickerMenu" :close-on-content-click="false" location="bottom">
                <template #activator="{ props }">
                  <v-text-field
                    v-bind="props"
                    density="compact"
                    :label="copy.startDate"
                    :model-value="reservationStartDateDisplay"
                    :placeholder="t('booking.datePlaceholder')"
                    prepend-inner-icon="mdi-calendar"
                    readonly
                    variant="outlined"
                  />
                </template>
                <v-date-picker
                  class="rental-calendar"
                  color="primary"
                  hide-header
                  :locale="datePickerLocale"
                  :min="minReservationDate"
                  :model-value="reservationStartDate"
                  @update:model-value="onStartDatePicked"
                />
              </v-menu>
            </v-col>
            <v-col cols="6">
              <v-select
                v-model="reservationStartTime"
                density="compact"
                :items="availableStartTimeOptions"
                :label="copy.startTime"
                variant="outlined"
              />
            </v-col>
            <v-col cols="6">
              <v-menu v-model="endDatePickerMenu" :close-on-content-click="false" location="bottom">
                <template #activator="{ props }">
                  <v-text-field
                    v-bind="props"
                    density="compact"
                    :label="copy.endDate"
                    :model-value="reservationEndDateDisplay"
                    :placeholder="t('booking.datePlaceholder')"
                    prepend-inner-icon="mdi-calendar"
                    readonly
                    variant="outlined"
                  />
                </template>
                <v-date-picker
                  class="rental-calendar"
                  color="primary"
                  hide-header
                  :locale="datePickerLocale"
                  :min="minReservationDate"
                  :model-value="reservationEndDate"
                  @update:model-value="onEndDatePicked"
                />
              </v-menu>
            </v-col>
            <v-col cols="6">
              <v-select
                v-model="reservationEndTime"
                density="compact"
                :items="availableEndTimeOptions"
                :label="copy.endTime"
                variant="outlined"
              />
            </v-col>
            <v-col cols="12">
              <div class="text-caption opacity-70">{{ copy.timezone }}: {{ userTimezone }}</div>
            </v-col>
          </v-row>

          <div class="reservation-summary mt-2">
            <div><strong>{{ copy.period }}:</strong> {{ reservationPeriodText }}</div>
            <div><strong>{{ copy.billableDays }}:</strong> {{ reservationBillableDays }}</div>
            <div><strong>{{ copy.pricePerDay }}:</strong> {{ formatPrice(activeVehicle?.dienas_nomas_cena) }}</div>
            <div><strong>{{ copy.total }}:</strong> {{ reservationTotal }}</div>
          </div>
        </v-card-text>
        <v-card-actions class="px-4 pb-4">
          <v-spacer />
          <v-btn variant="text" @click="closeReservation">{{ copy.cancel }}</v-btn>
          <v-btn color="primary" :disabled="!isReservationFormValid" :loading="reservationLoading" @click="createReservation">{{ copy.reserve }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="paymentDialog" max-width="480" :persistent="paymentLoading">
      <v-card class="rental-dialog__card">
        <v-card-title class="font-weight-bold">{{ copy.paymentTitle }}</v-card-title>
        <v-divider />
        <v-card-text class="pa-4">
          <div class="text-body-2">{{ copy.paymentPrompt }}</div>
          <div v-if="pendingReservation" class="payment-amount mt-3">
            {{ copy.reservationAmount }}: {{ formatPrice(pendingReservation.kopa_summa) }}
          </div>
        </v-card-text>
        <v-card-actions class="px-4 pb-4">
          <v-spacer />
          <v-btn color="error" :disabled="paymentLoading" variant="text" @click="cancelDialog = true">{{ copy.cancelReservation }}</v-btn>
          <v-btn :disabled="paymentLoading" variant="text" @click="payLater">{{ copy.payLater }}</v-btn>
          <v-btn color="primary" :loading="paymentLoading" @click="confirmPayment">{{ copy.payNow }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="cancelDialog" max-width="420" :persistent="paymentLoading">
      <v-card class="rental-dialog__card">
        <v-card-title class="font-weight-bold">{{ copy.confirmTitle }}</v-card-title>
        <v-divider />
        <v-card-text class="pa-4">
          {{ copy.confirmCancelReservation }}
        </v-card-text>
        <v-card-actions class="px-4 pb-4">
          <v-spacer />
          <v-btn :disabled="paymentLoading" variant="text" @click="cancelDialog = false">{{ copy.no }}</v-btn>
          <v-btn color="error" :loading="paymentLoading" @click="cancelPendingReservation">{{ copy.yesCancel }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog max-width="520" :model-value="editDialog" @update:model-value="closeEdit">
      <v-card class="rental-dialog__card">
        <v-card-title class="font-weight-bold">{{ copy.editVehicleTitle }}</v-card-title>
        <v-divider />
        <v-card-text class="pa-4">
          <v-alert
            v-if="editNotice"
            class="mb-3"
            density="compact"
            type="info"
            variant="tonal"
          >{{ editNotice }}</v-alert>
          <v-select
            v-model="editVehicle.veids_id"
            density="compact"
            item-title="title"
            item-value="value"
            :items="typeOptions"
            :label="copy.vehicleFields.type"
            variant="outlined"
          />
          <v-text-field v-model="editVehicle.marka" density="compact" :label="copy.vehicleFields.brand" variant="outlined" />
          <v-text-field v-model="editVehicle.modelis" density="compact" :label="copy.vehicleFields.model" variant="outlined" />
          <DrivingLicenceSelect v-model="editVehicle.vaditaja_apliecibas_kategorija" />
          <v-select
            v-model="editVehicle.atrumkarba"
            density="compact"
            :items="gearboxOptions"
            :label="copy.vehicleFields.gearbox"
            variant="outlined"
          />
          <v-select
            v-model="editVehicle.degvielas_veids"
            density="compact"
            :items="fuelOptions"
            :label="copy.vehicleFields.fuel"
            variant="outlined"
          />
          <v-text-field
            v-model.number="editVehicle.dienas_nomas_cena"
            density="compact"
            :label="copy.vehicleFields.dailyPrice"
            min="0"
            type="number"
            variant="outlined"
          />
          <v-select
            v-model="editVehicle.statuss"
            density="compact"
            :items="statusOptions"
            :label="copy.vehicleFields.status"
            variant="outlined"
          />
          <v-text-field
            v-model="editVehicle.registracijas_numurs"
            density="compact"
            :label="copy.vehicleFields.registrationNumber"
            variant="outlined"
          />
          <VehiclePhotos v-if="editDialog && editVehicle.transportlidzeklis_id" :key="editVehicle.transportlidzeklis_id" :vehicle-id="editVehicle.transportlidzeklis_id" @changed="loadTransport({ quiet: true })" />
        </v-card-text>
        <v-card-actions class="px-4 pb-4">
          <v-btn
            color="error"
            :disabled="editLoading"
            :loading="deleteVehicleLoading"
            variant="tonal"
            @click="deleteVehicle"
          >
            {{ copy.delete }}
          </v-btn>
          <v-spacer />
          <v-btn variant="text" @click="closeEdit">{{ copy.cancel }}</v-btn>
          <v-btn color="primary" :disabled="deleteVehicleLoading" :loading="editLoading" @click="saveVehicle">{{ copy.save }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="deleteVehicleDialog" max-width="420" persistent>
      <v-card class="rental-dialog__card">
        <v-card-title class="font-weight-bold">{{ copy.deleteVehicleTitle }}</v-card-title>
        <v-divider />
        <v-card-text class="pa-4">
          <div class="text-body-2">{{ copy.deleteVehicleConfirm }}</div>
          <div v-if="editVehicle?.marka || editVehicle?.modelis" class="text-caption opacity-70 mt-2">
            {{ editVehicle.marka }} {{ editVehicle.modelis }}
          </div>
        </v-card-text>
        <v-card-actions class="px-4 pb-4">
          <v-spacer />
          <v-btn :disabled="deleteVehicleLoading" variant="text" @click="cancelDeleteVehicle">{{ copy.cancel }}</v-btn>
          <v-btn color="error" :loading="deleteVehicleLoading" @click="confirmDeleteVehicle">{{ copy.delete }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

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

          <v-card v-if="canReview" class="mb-4" variant="outlined">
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
          <div v-if="reviewLoading" class="dialog-state" role="status"><v-progress-circular color="primary" indeterminate size="22" />{{ copy.reviewLoading }}</div>
          <div v-else-if="vehicleReviews.length === 0" class="dialog-state"><v-icon>mdi-comment-outline</v-icon>{{ copy.reviewEmpty }}</div>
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
  import L from 'leaflet'
  import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
  import { useRouter } from 'vue-router'
  import AddressNavigation from '@/components/AddressNavigation.vue'
  import DiscardChanges from '@/components/DiscardChanges.vue'
  import DrivingLicenceSelect from '@/components/DrivingLicenceSelect.vue'
  import MapViewSwitch from '@/components/MapViewSwitch.vue'
  import RentalDialog from '@/components/RentalDialog.vue'
  import RentalFilterGroups from '@/components/RentalFilterGroups.vue'
  import RentalPointList from '@/components/RentalPointList.vue'
  import RentalVehicleCard from '@/components/RentalVehicleCard.vue'
  import ReportButton from '@/components/ReportButton.vue'
  import VehiclePhotoPicker from '@/components/VehiclePhotoPicker.vue'
  import VehiclePhotos from '@/components/VehiclePhotos.vue'
  import { AUTH_ROUTE, buildCompanyRoute } from '@/router/paths'
  import { apiFetch, syncCurrentUser } from '@/services/auth'
  import { useLoadingState } from '@/stores/loading'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import { formatPublicAddress, toValidCoordinate } from '@/utils/addressNavigation'
  import { activeRentalFilters, countActiveRentalFilters, createRentalFilters, filterRentalPoints, hasValidPriceRange, pointsInMapBounds, sortRentalVehicles } from '@/utils/rentalFilters'
  import { useVehicleLabels } from '@/utils/vehicleLabels'
  import 'leaflet/dist/leaflet.css'

  const router = useRouter()
  const { t, getIntlLocale, getDatePickerLocale, formatPrice, formatRating } = useLocale()
  const { attributeLabel, attributeOptions, typeLabel, licenceLabel, listingNotice } = useVehicleLabels()
  const { notifyError, notifySuccess, notifyWarning, notifyInfo } = useNotifications()
  const copy = computed(() => t('map'))
  const datePickerLocale = computed(() => getDatePickerLocale())
  const intlLocale = computed(() => getIntlLocale())

  // Lapas pamatstāvoklis: lietotājs, dati, ielāde un panelis.
  const user = ref(null)
  const transportItems = ref([])
  const transportTypes = ref([])
  const loading = ref(false)
  const initialLoading = ref(true)
  const isWorkspaceLoading = computed(() => initialLoading.value || loading.value)
  const errorText = ref('')
  const viewMode = ref('map')
  const isMap = computed(() => viewMode.value === 'map')
  const mobileQuery = window.matchMedia('(max-width: 767px), (max-width: 959px) and (max-height: 500px)')
  const isMobile = ref(mobileQuery.matches)
  const sidebarOpen = ref(true)
  const showBrowseControls = computed(() => !isMap.value || isMobile.value || sidebarOpen.value)
  const filtersOpen = ref(false)
  const providerDialog = ref(false)
  const sheetPositions = ['collapsed', 'half', 'expanded']
  const sheetPosition = ref('collapsed')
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

  const draftFilters = ref(createRentalFilters())
  const sortOrder = ref('default')
  const userPosition = ref(null)
  const locating = ref(false)
  const mapViewport = ref(null)
  const markerPopup = shallowRef(null)
  const detailVehicle = ref(null)

  const filters = ref(createRentalFilters())
  const filterChips = computed(() => activeRentalFilters(filters.value).flatMap(key => key === 'licenceCategories'
    ? filters.value.licenceCategories.map(category => ({ id: category, key, category, label: licenceLabel(category) }))
    : [{ id: key, key, label: filterChipLabel(key) }]))
  const activeFilterCount = computed(() => countActiveRentalFilters(filters.value))
  const filterOptions = computed(() => ({ typeOptions: typeOptions.value, companyOptions: companyOptions.value, gearboxOptions: publicGearboxOptions.value, fuelOptions: publicFuelOptions.value }))
  const sortOptions = computed(() => copy.value.sortOptions)

  // Izveido sākotnējo rezervācijas periodu (no tagad+30min līdz nākamajai dienai).
  function buildDefaultReservationWindow () {
    const now = new Date()
    now.setSeconds(0, 0)
    now.setMinutes(now.getMinutes() + 30)

    const end = new Date(now)
    end.setDate(end.getDate() + 1)

    const toDateTimeLocal = value => {
      const year = value.getFullYear()
      const month = String(value.getMonth() + 1).padStart(2, '0')
      const day = String(value.getDate()).padStart(2, '0')
      const hours = String(value.getHours()).padStart(2, '0')
      const minutes = String(value.getMinutes()).padStart(2, '0')
      return `${year}-${month}-${day}T${hours}:${minutes}`
    }

    return {
      startAt: toDateTimeLocal(now),
      endAt: toDateTimeLocal(end),
    }
  }

  const defaultReservationWindow = buildDefaultReservationWindow()

  const reservation = ref({
    startAt: defaultReservationWindow.startAt,
    endAt: defaultReservationWindow.endAt,
  })

  function toIsoDateFromDate (value) {
    const year = value.getFullYear()
    const month = String(value.getMonth() + 1).padStart(2, '0')
    const day = String(value.getDate()).padStart(2, '0')
    return `${year}-${month}-${day}`
  }

  function toTimeFromDate (value) {
    const hours = String(value.getHours()).padStart(2, '0')
    const minutes = String(value.getMinutes()).padStart(2, '0')
    return `${hours}:${minutes}`
  }

  function getRoundedCurrentTime () {
    const now = new Date()
    now.setSeconds(0, 0)
    const remainder = now.getMinutes() % 15
    if (remainder !== 0) {
      now.setMinutes(now.getMinutes() + (15 - remainder))
    }
    return now
  }

  const minReservationDate = toIsoDateFromDate(new Date())

  const timeOptions = Array.from({ length: 96 }, (_, idx) => {
    const hours = String(Math.floor(idx / 4)).padStart(2, '0')
    const minutes = String((idx % 4) * 15).padStart(2, '0')
    return `${hours}:${minutes}`
  })

  // Palīgfunkcijas datuma/laika vērtību sadalīšanai un apvienošanai.
  function splitDateTime (value) {
    if (!value) return { date: '', time: '00:00' }
    const [date, time] = value.split('T')
    return { date: date || '', time: (time || '00:00').slice(0, 5) }
  }

  function combineDateTime (date, time) {
    if (!date) return ''
    return `${date}T${(time || '00:00').slice(0, 5)}`
  }

  function normalizePickedDate (value) {
    const raw = Array.isArray(value) ? value[0] : value
    if (!raw) return ''
    if (raw instanceof Date) {
      const year = raw.getFullYear()
      const month = String(raw.getMonth() + 1).padStart(2, '0')
      const day = String(raw.getDate()).padStart(2, '0')
      return `${year}-${month}-${day}`
    }
    return String(raw).slice(0, 10)
  }

  function onStartDatePicked (value) {
    const isoDate = normalizePickedDate(value)
    if (!isoDate) return
    reservationStartDate.value = isoDate
    startDatePickerMenu.value = false
  }

  function onEndDatePicked (value) {
    const isoDate = normalizePickedDate(value)
    if (!isoDate) return
    reservationEndDate.value = isoDate
    endDatePickerMenu.value = false
  }

  function toDisplayDate (isoDate) {
    if (!isoDate) return ''
    const [year, month, day] = isoDate.split('-')
    if (!year || !month || !day) return ''
    return `${day}/${month}/${year}`
  }

  function toIsoDate (displayDate) {
    if (!displayDate) return ''
    const value = displayDate.trim().replace(/\./g, '/')
    const match = value.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/)
    if (!match) return null

    const day = String(Number(match[1])).padStart(2, '0')
    const month = String(Number(match[2])).padStart(2, '0')
    const year = match[3]
    const candidate = `${year}-${month}-${day}`
    const date = new Date(`${candidate}T00:00:00`)

    if (Number.isNaN(date.getTime())) return null
    if (date.getFullYear() !== Number(year) || date.getMonth() + 1 !== Number(month) || date.getDate() !== Number(day)) {
      return null
    }
    if (candidate < minReservationDate) return null

    return candidate
  }

  // Computed lauki sinhronizē rezervācijas no/līdz datumu un laiku ar UI.
  const reservationStartDate = computed({
    get: () => splitDateTime(reservation.value.startAt).date,
    set: value => {
      const { time } = splitDateTime(reservation.value.startAt)
      reservation.value.startAt = combineDateTime(value, time)
    },
  })

  const reservationStartDateDisplay = computed({
    get: () => toDisplayDate(reservationStartDate.value),
    set: value => {
      if (!value) {
        reservationStartDate.value = ''
        return
      }
      const isoDate = toIsoDate(value)
      if (isoDate) {
        reservationStartDate.value = isoDate
      }
    },
  })

  const reservationStartTime = computed({
    get: () => splitDateTime(reservation.value.startAt).time,
    set: value => {
      const { date } = splitDateTime(reservation.value.startAt)
      reservation.value.startAt = combineDateTime(date, value)
    },
  })

  const reservationEndDate = computed({
    get: () => splitDateTime(reservation.value.endAt).date,
    set: value => {
      const { time } = splitDateTime(reservation.value.endAt)
      reservation.value.endAt = combineDateTime(value, time)
    },
  })

  const reservationEndDateDisplay = computed({
    get: () => toDisplayDate(reservationEndDate.value),
    set: value => {
      if (!value) {
        reservationEndDate.value = ''
        return
      }
      const isoDate = toIsoDate(value)
      if (isoDate) {
        reservationEndDate.value = isoDate
      }
    },
  })

  const reservationEndTime = computed({
    get: () => splitDateTime(reservation.value.endAt).time,
    set: value => {
      const { date } = splitDateTime(reservation.value.endAt)
      reservation.value.endAt = combineDateTime(date, value)
    },
  })

  // Pieejamie laiki tiek ierobežoti pēc šodienas laika un izvēlētā perioda.
  const minStartTimeToday = computed(() => toTimeFromDate(getRoundedCurrentTime()))

  const availableStartTimeOptions = computed(() => {
    if (reservationStartDate.value !== minReservationDate) return timeOptions
    return timeOptions.filter(time => time >= minStartTimeToday.value)
  })

  const availableEndTimeOptions = computed(() => {
    let options = timeOptions

    if (reservationEndDate.value === minReservationDate) {
      options = options.filter(time => time >= minStartTimeToday.value)
    }

    if (reservationEndDate.value === reservationStartDate.value && reservationStartTime.value) {
      options = options.filter(time => time > reservationStartTime.value)
    }

    return options
  })

  const reservationDialog = ref(false)
  const reservationLoading = ref(false)
  const reservationError = ref('')
  const activeVehicle = ref(null)
  const pendingReservation = ref(null)

  const paymentDialog = ref(false)
  const paymentLoading = ref(false)
  const paymentError = ref('')
  const paymentSuccess = ref('')
  const cancelDialog = ref(false)
  const startDatePickerMenu = ref(false)
  const endDatePickerMenu = ref(false)

  const providerLoading = ref(false)
  const providerError = ref('')
  const providerSuccess = ref('')
  const editDialog = ref(false)
  const editLoading = ref(false)
  const editError = ref('')
  const editVehicle = ref({})
  const deleteVehicleLoading = ref(false)
  const deleteVehicleDialog = ref(false)

  const reviewDialog = ref(false)
  const reviewLoading = ref(false)
  const reviewSaving = ref(false)
  const reviewError = ref('')
  const reviewSuccess = ref('')
  const reviewVehicle = ref(null)
  const vehicleReviews = ref([])
  const reviewForm = ref({
    vertejums: 0,
    komentars: '',
  })

  const snackbar = ref({ show: false, text: '', color: 'error' })
  useLoadingState(isWorkspaceLoading, providerLoading, reservationLoading, paymentLoading, editLoading, deleteVehicleLoading, reviewLoading, reviewSaving)

  watch(providerError, value => {
    if (value) notifyError(value)
  })

  watch(providerSuccess, value => {
    if (value) notifySuccess(value)
  })

  watch(reservationError, value => {
    if (value) notifyError(value)
  })

  watch(paymentError, value => {
    if (value) notifyError(value)
  })

  watch(paymentSuccess, value => {
    if (value) notifySuccess(value)
  })

  watch(editError, value => {
    if (value) notifyError(value)
  })

  watch(reviewError, value => {
    if (value) notifyError(value)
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

  function blankVehicle () {
    return {
      veids_id: null,
      vaditaja_apliecibas_kategorija: null,
      marka: '',
      modelis: '',
      atrumkarba: '-',
      degvielas_veids: '-',
      registracijas_numurs: '',
      dienas_nomas_cena: null,
      statuss: 'pieejams',
    }
  }
  const newVehicle = ref(blankVehicle())
  const newPhotos = ref([])
  const newPrimaryPhoto = ref(0)
  const processingNewPhotos = ref(false)
  const discardChanges = ref(null)
  let originalEdit
  let originalReview
  let originalPeriod

  function closeProvider () {
    if (providerLoading.value || processingNewPhotos.value) return
    if (newPhotos.value.length > 0 || JSON.stringify(newVehicle.value) !== JSON.stringify(blankVehicle())) {
      discardChanges.value.request(() => {
        newVehicle.value = blankVehicle()
        newPhotos.value = []
        newPrimaryPhoto.value = 0
        providerDialog.value = false
      })
    } else providerDialog.value = false
  }

  function closeForm (dialog, form, original, busy) {
    if (busy.value) return
    if (JSON.stringify(form.value) === original) {
      dialog.value = false
      return
    }
    discardChanges.value.request(() => {
      form.value = JSON.parse(original)
      dialog.value = false
    })
  }

  function closeEdit () {
    closeForm(editDialog, editVehicle, originalEdit, editLoading)
  }
  function closeReview () {
    closeForm(reviewDialog, reviewForm, originalReview, reviewSaving)
  }
  function closeReservation () {
    closeForm(reservationDialog, reservation, originalPeriod, reservationLoading)
  }

  const originalVehicleStatus = ref(null)
  const editNotice = computed(() => listingNotice({
    ...editVehicle.value,
    photos_count: transportItems.value.find(vehicle => vehicle.transportlidzeklis_id === editVehicle.value.transportlidzeklis_id)?.photos_count,
  }))

  const statusOptions = computed(() => attributeOptions(['pieejams', 'aiznemts', 'neaktivs']))
  const gearboxOptions = computed(() => attributeOptions(['Automāts', 'Mehānika', '-']))
  const fuelOptions = computed(() => attributeOptions(['Benzīns', 'Dīzelis', 'Elektro', '-']))

  const userTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'Europe/Riga'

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

  function normalizeVehicleField (value) {
    if (value === null || value === undefined) return ''
    const normalized = String(value).trim()
    return normalized && normalized !== '-' ? normalized : ''
  }

  function buildVehicleAttributeOptions (vehicles, fieldName) {
    const map = new Map()
    for (const vehicle of vehicles) {
      const value = normalizeVehicleField(vehicle?.[fieldName])
      if (!value || map.has(value)) continue
      map.set(value, { title: attributeLabel(value), value })
    }
    return Array.from(map.values())
  }

  function buildVehicleDetails (vehicle) {
    return [
      { label: copy.value.vehicleFields.gearbox, value: attributeLabel(normalizeVehicleField(vehicle?.atrumkarba)), isRegistration: false },
      { label: copy.value.vehicleFields.fuel, value: attributeLabel(normalizeVehicleField(vehicle?.degvielas_veids)), isRegistration: false },
      { label: copy.value.vehicleFields.registrationNumber, value: normalizeVehicleField(vehicle?.registracijas_numurs), isRegistration: true },
    ].filter(detail => detail.value)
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
      availableCount: point.vehicles.filter(v => isVehicleAvailable(v)).length,
    }))
  })

  const companyOptions = computed(() => points.value.map(point => ({ title: point.name, value: point.id })))

  function pointsForFilters (value) {
    return filterRentalPoints(points.value, value, { isAvailable: isVehicleAvailable, position: userPosition.value, coordinates: pointCoordsOverride.value })
  }
  const filteredPoints = computed(() => pointsForFilters(filters.value))
  const draftResultCount = computed(() => {
    const draftPoints = pointsForFilters(draftFilters.value)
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

  const selectedPointId = ref(null)
  const selectedPoint = computed(() => filteredPoints.value.find(point => point.id === selectedPointId.value) || null)
  const mapBounds = ref(null)
  const visibleMapPoints = computed(() => pointsInMapBounds(mappablePoints.value, mapBounds.value))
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
  const selectedPointVehiclePage = ref(1)
  const pointCoordsOverride = ref({})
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
    const fallback = pointCoordsOverride.value[point.id]
    const lat = point.hasCoords ? point.lat : fallback?.lat ?? null
    const lng = point.hasCoords ? point.lng : fallback?.lng ?? null
    return { ...point, lat, lng, hasCoords: Number.isFinite(lat) && Number.isFinite(lng) }
  }

  const mappablePoints = computed(() => filteredPoints.value.map(point => withResolvedCoordinates(point)))

  const reservationTotal = computed(() => {
    if (!activeVehicle.value) return '0 €'
    const days = getBillableDays()
    const sum = days * Number(activeVehicle.value.dienas_nomas_cena || 0)
    return formatPrice(sum)
  })

  const reservationBillableDays = computed(() => getBillableDays())

  const isReservationFormValid = computed(() => {
    if (!reservation.value.startAt || !reservation.value.endAt) return false

    const { start, end } = getReservationRange()
    if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime())) return false
    if (end <= start) return false
    if (start <= new Date()) return false
    return true
  })

  const reservationPeriodText = computed(() => {
    if (!reservation.value.startAt || !reservation.value.endAt) {
      return t('booking.selectPeriod')
    }
    const { start, end } = getReservationRange()
    if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime())) {
      return t('booking.invalidPeriod')
    }
    if (start <= new Date()) {
      return t('booking.startInFuture')
    }
    if (end <= start) {
      return t('booking.endAfterStart')
    }
    return `${formatDateTime(start)} → ${formatDateTime(end)}`
  })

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

  let mapInstance = null
  let markers = []
  let paymentSuccessTimer = null
  let mapResizeObserver = null
  let mapResizeFrame = null
  let disposed = false
  const geocodeController = new AbortController()
  const attemptedGeocodes = new Set()

  function formatDateTime (value) {
    const date = value instanceof Date ? value : new Date(value)
    if (Number.isNaN(date.getTime())) return '—'
    return new Intl.DateTimeFormat(intlLocale.value, {
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      hour12: false,
      hourCycle: 'h23',
      timeZone: userTimezone,
    }).format(date)
  }

  function formatApiDateTime (value) {
    const date = value instanceof Date ? value : new Date(value)
    if (Number.isNaN(date.getTime())) return null
    return date.toISOString()
  }

  function getReservationRange () {
    const start = new Date(reservation.value.startAt)
    const end = new Date(reservation.value.endAt)
    return { start, end }
  }

  function getBillableDays () {
    if (!isReservationFormValid.value) return 1
    const { start, end } = getReservationRange()
    const diffMs = end.getTime() - start.getTime()
    if (!Number.isFinite(diffMs) || diffMs <= 0) return 1
    return Math.max(1, Math.ceil(diffMs / (24 * 60 * 60 * 1000)))
  }

  function isVehicleAvailable (vehicle) {
    if (!vehicle) return false
    if (vehicle.statuss !== 'pieejams') return false
    const now = new Date()
    if (!vehicle.rezervacijas || vehicle.rezervacijas.length === 0) return true
    return !vehicle.rezervacijas.some(res => {
      const rStart = new Date(res.sakuma_laiks)
      const rEnd = new Date(res.beigu_laiks)
      if (Number.isNaN(rStart.getTime()) || Number.isNaN(rEnd.getTime())) return false
      return rStart <= now && rEnd > now && res.apmaksas_statuss === 'apmaksata'
    })
  }

  function upsertReservationInTransportState (reservationItem) {
    if (!reservationItem?.transportlidzeklis_id || !reservationItem?.rezervacija_id) return

    transportItems.value = transportItems.value.map(vehicle => {
      if (vehicle.transportlidzeklis_id !== reservationItem.transportlidzeklis_id) {
        return vehicle
      }

      const currentReservations = Array.isArray(vehicle.rezervacijas) ? vehicle.rezervacijas : []
      const existingIndex = currentReservations.findIndex(
        item => item.rezervacija_id === reservationItem.rezervacija_id,
      )

      if (existingIndex !== -1) {
        const updatedReservations = [...currentReservations]
        updatedReservations[existingIndex] = {
          ...updatedReservations[existingIndex],
          ...reservationItem,
        }
        return { ...vehicle, rezervacijas: updatedReservations }
      }

      return { ...vehicle, rezervacijas: [...currentReservations, reservationItem] }
    })
  }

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
    clearPointSelection()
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
    const marker = markers.find(item => item.options.pointId === selectedPointId.value)
    if (!marker) return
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
    invalidateMapSize()
    focusSelectedMarker(true)
    await nextTick()
    if (resultsScroll.value) resultsScroll.value.scrollTop = 0
    if (focusResults) resultsHeading.value?.focus({ preventScroll: true })
  }

  function openCompany (companyId) {
    router.push(buildCompanyRoute(companyId))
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

  function formatReviewDate (value) {
    if (!value) return '—'
    const date = new Date(value)
    if (Number.isNaN(date.getTime())) return '—'
    return new Intl.DateTimeFormat(intlLocale.value, {
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
    }).format(date)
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
    reviewLoading.value = true
    reviewError.value = ''

    try {
      const response = await apiFetch(`/api/atsauksmes?transportlidzeklis_id=${transportlidzeklisId}`)
      const result = await response.json()

      if (!response.ok) {
        reviewError.value = result?.message || copy.value.messages.reviewLoadFailed
        vehicleReviews.value = []
        return
      }

      vehicleReviews.value = Array.isArray(result?.atsauksmes) ? result.atsauksmes : []
      resetReviewForm()
      originalReview = JSON.stringify(reviewForm.value)
    } catch {
      reviewError.value = copy.value.messages.reviewLoadError
      vehicleReviews.value = []
    } finally {
      reviewLoading.value = false
    }
  }

  async function openReviews (vehicle) {
    reviewVehicle.value = vehicle
    reviewSuccess.value = ''
    reviewError.value = ''
    vehicleReviews.value = []
    resetReviewForm()
    originalReview = JSON.stringify(reviewForm.value)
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
      await loadVehicleReviews(reviewVehicle.value.transportlidzeklis_id)
      await loadTransport()
    } catch {
      reviewError.value = copy.value.messages.reviewSaveError
    } finally {
      reviewSaving.value = false
    }
  }

  function openReservation (vehicle) {
    if (!user.value) {
      snackbar.value = { show: true, text: copy.value.loginToReserve, color: 'error' }
      router.push(AUTH_ROUTE)
      return
    }
    if (!isClient.value) {
      snackbar.value = { show: true, text: copy.value.messages.reservationClientOnly, color: 'error' }
      return
    }
    activeVehicle.value = vehicle
    reservationError.value = ''
    originalPeriod = JSON.stringify(reservation.value)
    reservationDialog.value = true
  }

  // Izveido rezervāciju un pēc tam atver apmaksas izvēli.
  async function createReservation () {
    if (!activeVehicle.value || !user.value?.klients?.klients_id) {
      reservationError.value = copy.value.messages.clientDataMissing
      return
    }

    if (!isReservationFormValid.value) {
      reservationError.value = copy.value.messages.invalidPeriod
      return
    }

    reservationLoading.value = true
    reservationError.value = ''
    paymentError.value = ''
    paymentSuccess.value = ''

    try {
      const { start, end } = getReservationRange()
      const startApi = formatApiDateTime(start)
      const endApi = formatApiDateTime(end)

      if (!startApi || !endApi) {
        reservationError.value = copy.value.invalidReservationTime
        return
      }

      const response = await apiFetch(`/api/rezervacijas`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Timezone': userTimezone },
        body: JSON.stringify({
          transportlidzeklis_id: activeVehicle.value.transportlidzeklis_id,
          sakuma_laiks: startApi,
          beigu_laiks: endApi,
        }),
      })

      const result = await response.json()
      if (!response.ok) {
        reservationError.value = result?.message || copy.value.messages.createReservationFailed
        return
      }

      pendingReservation.value = result
      reservationDialog.value = false
      paymentDialog.value = true
    } catch {
      reservationError.value = copy.value.messages.createReservationError
    } finally {
      reservationLoading.value = false
    }
  }

  // Apmaksas darbības atjauno rezervācijas statusu lokālajā stāvoklī.
  async function confirmPayment () {
    if (!pendingReservation.value || !user.value?.klients?.klients_id) return

    paymentLoading.value = true
    paymentError.value = ''
    paymentSuccess.value = ''

    try {
      const response = await apiFetch(`/api/rezervacijas/${pendingReservation.value.rezervacija_id}/pay`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
      })

      const result = await response.json()
      if (!response.ok) {
        paymentError.value = result?.message || copy.value.messages.paymentFailed
        return
      }

      paymentSuccess.value = copy.value.messages.paymentSuccess
      pendingReservation.value = result.rezervacija
      upsertReservationInTransportState(result.rezervacija)
      await loadTransport()

      if (paymentSuccessTimer) {
        clearTimeout(paymentSuccessTimer)
      }
      paymentSuccessTimer = setTimeout(() => {
        paymentDialog.value = false
        paymentSuccess.value = ''
        paymentError.value = ''
      }, 1200)
    } catch {
      paymentError.value = copy.value.messages.paymentProcessingError
    } finally {
      paymentLoading.value = false
    }
  }

  function closePaymentDialog () {
    paymentDialog.value = false
    if (pendingReservation.value?.apmaksas_statuss !== 'apmaksata') {
      snackbar.value = {
        show: true,
        text: copy.value.messages.reservationCreatedUnpaid,
        color: 'warning',
      }
    }
  }

  function payLater () {
    closePaymentDialog()
  }

  async function cancelPendingReservation () {
    if (!pendingReservation.value?.rezervacija_id || !user.value?.klients?.klients_id) {
      paymentDialog.value = false
      return
    }

    paymentLoading.value = true
    paymentError.value = ''

    try {
      const response = await apiFetch(`/api/rezervacijas/${pendingReservation.value.rezervacija_id}`, {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json' },
      })
      const data = await response.json()
      if (!response.ok) {
        paymentError.value = data?.message || copy.value.messages.cancelReservationFailed
        return
      }

      pendingReservation.value = null
      paymentDialog.value = false
      cancelDialog.value = false
      snackbar.value = { show: true, text: copy.value.messages.reservationCanceledAvailable, color: 'success' }
      await loadTransport()
    } catch {
      paymentError.value = copy.value.messages.cancelReservationError
    } finally {
      paymentLoading.value = false
    }
  }

  function openEditVehicle (vehicle) {
    editVehicle.value = {
      transportlidzeklis_id: vehicle.transportlidzeklis_id,
      veids_id: vehicle.veids_id,
      vaditaja_apliecibas_kategorija: vehicle.vaditaja_apliecibas_kategorija ?? null,
      marka: vehicle.marka,
      modelis: vehicle.modelis,
      atrumkarba: vehicle.atrumkarba || '-',
      degvielas_veids: vehicle.degvielas_veids || '-',
      dienas_nomas_cena: vehicle.dienas_nomas_cena,
      statuss: vehicle.statuss,
      registracijas_numurs: vehicle.registracijas_numurs,
    }
    originalEdit = JSON.stringify(editVehicle.value)
    originalVehicleStatus.value = vehicle.statuss
    editError.value = ''
    editDialog.value = true
  }

  async function saveVehicle () {
    const category = editVehicle.value.vaditaja_apliecibas_kategorija
    const unpublishing = editVehicle.value.statuss === 'neaktivs' && originalVehicleStatus.value !== 'neaktivs'
    if (!category && !unpublishing) {
      editError.value = t('vehicleLicence.required')
      return
    }
    editLoading.value = true
    editError.value = ''
    try {
      const response = await apiFetch(`/api/transport/${editVehicle.value.transportlidzeklis_id}`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          veids_id: editVehicle.value.veids_id,
          vaditaja_apliecibas_kategorija: category || undefined,
          marka: editVehicle.value.marka,
          modelis: editVehicle.value.modelis,
          atrumkarba: editVehicle.value.atrumkarba,
          degvielas_veids: editVehicle.value.degvielas_veids,
          dienas_nomas_cena: editVehicle.value.dienas_nomas_cena,
          statuss: editVehicle.value.statuss,
          registracijas_numurs: editVehicle.value.registracijas_numurs,
        }),
      })
      const result = await response.json()
      if (!response.ok) {
        editError.value = result?.message || copy.value.messages.saveFailed
        return
      }
      editDialog.value = false
      await loadTransport()
    } catch {
      editError.value = copy.value.messages.saveError
    } finally {
      editLoading.value = false
    }
  }

  async function deleteVehicle () {
    editDialog.value = false
    nextTick().then(() => {
      deleteVehicleDialog.value = true
    })
  }

  function cancelDeleteVehicle () {
    deleteVehicleDialog.value = false
    nextTick().then(() => {
      editDialog.value = true
    })
  }

  async function confirmDeleteVehicle () {
    if (!editVehicle.value.transportlidzeklis_id || !providerId.value) {
      editError.value = copy.value.messages.providerMissing
      return
    }

    deleteVehicleDialog.value = false
    deleteVehicleLoading.value = true
    editError.value = ''

    try {
      const response = await apiFetch(`/api/transport/${editVehicle.value.transportlidzeklis_id}`, {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json' },
      })

      const result = await response.json()
      if (!response.ok) {
        editError.value = result?.message || copy.value.messages.deleteVehicleFailed
        nextTick().then(() => {
          editDialog.value = true
        })
        return
      }

      editDialog.value = false
      snackbar.value = { show: true, text: result?.message || copy.value.messages.vehicleDeleted, color: 'success' }
      await loadTransport()
    } catch {
      editError.value = copy.value.messages.deleteVehicleError
      nextTick().then(() => {
        editDialog.value = true
      })
    } finally {
      deleteVehicleLoading.value = false
    }
  }

  async function submitVehicle () {
    if (providerLoading.value || processingNewPhotos.value || newPhotos.value.length === 0 || !newVehicle.value.vaditaja_apliecibas_kategorija) return
    providerLoading.value = true
    providerError.value = ''
    providerSuccess.value = ''

    if (!providerId.value) {
      providerError.value = copy.value.messages.providerMissing
      providerLoading.value = false
      return
    }

    try {
      const body = new FormData()
      for (const [key, value] of Object.entries(newVehicle.value)) body.append(key, value ?? '')
      for (const file of newPhotos.value) body.append('photos[]', file)
      body.append('primary_photo_index', newPrimaryPhoto.value)

      const response = await apiFetch('/api/transport', { method: 'POST', body })

      if (!response.ok) {
        const result = await response.json().catch(() => null)
        providerError.value = response.status < 500 && result?.message ? result.message : copy.value.messages.addVehicleFailed
        return
      }

      providerDialog.value = false
      providerSuccess.value = copy.value.messages.vehicleAdded
      newVehicle.value = blankVehicle()
      newPhotos.value = []
      newPrimaryPhoto.value = 0
      await loadTransport()
    } catch {
      providerError.value = copy.value.messages.addVehicleError
    } finally {
      providerLoading.value = false
    }
  }

  // Datu ielāde no API.
  async function loadTransport ({ quiet = false } = {}) {
    if (!quiet) {
      loading.value = true
      errorText.value = ''
    }
    try {
      const response = await apiFetch(`/api/transport`)
      const data = await response.json()
      if (!response.ok) {
        if (!quiet) errorText.value = data?.message || copy.value.messages.loadTransportFailed
        return
      }
      transportItems.value = data
    } catch {
      if (!quiet) errorText.value = copy.value.messages.loadTransportError
    } finally {
      if (!quiet) loading.value = false
    }
  }

  async function loadTypes () {
    try {
      const response = await apiFetch(`/api/transport/veidi`)
      const data = await response.json()
      if (response.ok) {
        transportTypes.value = data
      }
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

  function updateMarkerSelection () {
    for (const marker of markers) {
      const selected = marker.options.pointId === selectedPointId.value
      marker.getElement()?.classList.toggle('is-selected', selected)
      marker.setZIndexOffset(selected ? 1000 : 0)
    }
  }

  function initMap () {
    if (mapInstance || disposed) return
    mapInstance = L.map('map', { zoomControl: false }).setView([56.8796, 24.6032], 7)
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
    mapBounds.value = { north: bounds.getNorth(), south: bounds.getSouth(), west: bounds.getWest(), east: bounds.getEast() }
  }

  // Pārzīmē marķierus pēc aktīvajiem filtriem un punktiem.
  function renderMarkers () {
    if (!mapInstance || disposed) return
    const previous = new Map(markers.map(marker => [marker.options.pointId, marker]))
    markers = mappablePoints.value.filter(point => point.hasCoords).map(point => {
      const existing = previous.get(point.id)
      if (existing && existing.options.title === point.name && existing.getLatLng().equals([point.lat, point.lng])) {
        previous.delete(point.id)
        if (markerPopup.value?.point.id === point.id) markerPopup.value = { ...markerPopup.value, point }
        return existing
      }
      const marker = L.marker([point.lat, point.lng], {
        pointId: point.id,
        icon: L.divIcon({ className: 'marker-point', html: '<span></span>', iconSize: [44, 44], iconAnchor: [22, 22] }),
        title: point.name,
        alt: point.name,
      }).addTo(mapInstance)
      marker.on('click', () => selectPoint(point.id))
      marker.on('keydown', event => {
        if (event.originalEvent.key === 'Enter' || event.originalEvent.key === ' ') {
          L.DomEvent.preventDefault(event.originalEvent)
          void selectPoint(point.id, { focusResults: true })
        }
      })
      return marker
    })
    for (const marker of previous.values()) {
      marker.remove()
      marker.off()
    }
    updateMarkerSelection()
  }

  function showPointPopup (marker) {
    const point = mappablePoints.value.find(item => item.id === marker.options.pointId)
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
    requestLocation(position => mapInstance?.setView([position.lat, position.lng], 12))
  }

  function resetMap () {
    if (!mapInstance) return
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
    initMap()
    renderMarkers()
    void syncCurrentUser().then(value => {
      if (!disposed) user.value = value
    })
    void Promise.all([loadTypes(), loadTransport()]).finally(() => {
      if (!disposed) initialLoading.value = false
    })
  })

  onBeforeUnmount(() => {
    disposed = true
    mobileQuery.removeEventListener('change', handleViewportChange)
    visualViewport?.removeEventListener('resize', updateVisualViewport)
    visualViewport?.removeEventListener('scroll', updateVisualViewport)
    window.removeEventListener('user-updated', handleUserUpdated)
    geocodeController.abort()
    mapResizeObserver?.disconnect()
    cancelAnimationFrame(mapResizeFrame)
    clearTimeout(paymentSuccessTimer)
    for (const marker of markers) marker.off()
    markers = []
    mapInstance?.off('moveend', updateMapBounds)
    mapInstance?.remove()
    mapInstance = null
  })

  watch(points, resolveMissingPointCoords)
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
    if (selectedPointId.value !== null && !selectedPoint.value) selectedPointId.value = null
  })
  watch([filters, sortOrder], () => {
    selectedPointVehiclePage.value = 1
    if (resultsScroll.value) resultsScroll.value.scrollTop = 0
  }, { deep: true })
  watch(() => filters.value.companyId, id => {
    if (id && filteredPoints.value.some(point => point.id === id)) void selectPoint(id)
    else if (!id) selectedPointId.value = null
  })
  watch(selectedPointId, () => {
    selectedPointVehiclePage.value = 1
    updateMarkerSelection()
    if (!selectedPoint.value) mapInstance?.closePopup()
  })
  watch(viewMode, async mode => {
    filtersOpen.value = false
    if (mode === 'map' && isMobile.value && sheetPosition.value === 'expanded') {
      sheetPosition.value = selectedPoint.value ? 'half' : 'collapsed'
    }
    cancelSheetDrag()
    await nextTick()
    if (resultsScroll.value) resultsScroll.value.scrollTop = 0
    if (mode === 'map') {
      invalidateMapSize()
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
    if ((!mapMode || point) && selectedPointVehiclePage.value > pageCount) {
      selectedPointVehiclePage.value = pageCount
    }
  })

  watch(availableStartTimeOptions, options => {
    if (options.length === 0) return
    if (!options.includes(reservationStartTime.value)) {
      reservationStartTime.value = options[0]
    }
  })

  watch(availableEndTimeOptions, options => {
    if (options.length === 0) return
    if (!options.includes(reservationEndTime.value)) {
      reservationEndTime.value = options[0]
    }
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
  grid-template: 'view view' auto 'search search' auto 'filters sort' auto / max-content minmax(0, 1fr);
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
.results-content { display: grid; align-content: start; gap: 14px; padding: 16px 16px 24px; }
.results-overview { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 12px; min-width: 0; }
.results-heading { min-width: 0; }
.results-heading h1 { font-size: clamp(1.45rem, 3vw, 2rem); line-height: 1.15; font-weight: 800; }
.results-heading h2, .location-summary h2 { font-size: 1.22rem; line-height: 1.25; font-weight: 800; }
.results-heading p { margin-top: 4px; color: var(--er-text-muted); font-size: .84rem; }
.point-count { color: var(--er-text-muted); font-size: .8em; font-weight: 650; }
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
  grid-template: 'view search filters sort' auto / auto minmax(0, 1fr) max-content minmax(165px, 220px);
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
}

.browse-layout.is-mobile { grid-template-columns: minmax(0, 1fr); }
.is-mobile .browse-controls {
  grid-template: 'search filters view' auto / minmax(0, 1fr) 46px auto;
  gap: 8px;
  padding: 8px max(10px, env(safe-area-inset-right)) 8px max(10px, env(safe-area-inset-left));
  border-inline-end: 0;
}
.is-mobile .browse-search { padding-inline-start: 10px; gap: 6px; }
.is-mobile .browse-search input, .is-mobile .workspace-sort select { font-size: 1rem; }
.is-mobile .toolbar-filter { width: 46px; min-width: 0; padding: 0; }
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

.reservation-summary { display: grid; gap: 10px; padding: 20px; border-radius: 18px; background: var(--er-primary-soft); border: 1px solid var(--er-stroke); color: var(--er-text); font-size: .875rem; }
.reservation-summary > :last-child { border-top: 1px solid var(--er-stroke); padding-top: 12px; font-size: 1.15rem; font-weight: 800; }

.rental-dialog__card :deep(.v-card-title) { display: flex; align-items: flex-start; flex-wrap: wrap; gap: 12px; }
.rental-dialog__card :deep(.v-card-title .v-chip) { flex: 0 0 auto; }
.rental-dialog__card :deep(.v-card-actions) { border-top: 1px solid var(--er-stroke); background: var(--er-panel-soft); }
.rental-dialog__card :deep(.v-card-actions .v-btn) { min-height: 44px; border-radius: 999px; }
.rental-dialog__card :deep(.v-card-actions .v-spacer) { min-width: 0; }
.rental-dialog__card :deep(.v-card--variant-outlined) { border: 1px solid var(--er-stroke); border-radius: 18px; background: var(--er-surface-strong); box-shadow: none; }
.rental-dialog__card :deep(.v-card--variant-outlined .v-card-text) { padding: 18px !important; }
.dialog-state { display: flex; align-items: center; justify-content: center; flex-wrap: wrap; gap: 12px; padding: 28px 20px; border: 1px dashed var(--er-stroke); border-radius: 18px; background: var(--er-panel-soft); color: var(--er-text-muted); font-size: .875rem; line-height: 1.6; text-align: center; }
.dialog-state .v-icon { color: var(--er-primary); }
.payment-amount { padding: 18px; border-radius: 16px; border: 1px solid var(--er-stroke); background: var(--er-primary-soft); color: var(--er-text); opacity: 1 !important; font-family: var(--er-display-font); font-size: 1rem !important; font-weight: 800; }
.rental-calendar { border: 1px solid var(--er-stroke); border-radius: 20px !important; box-shadow: var(--er-shadow-md); }
.rental-calendar :deep(.v-date-picker-controls) { padding-inline: 12px; }
.rental-calendar :deep(.v-date-picker-month) { padding-inline: 6px; }
.rental-calendar :deep(.v-date-picker-month__days) { grid-template-columns: repeat(7, minmax(0, 1fr)); width: 100%; }
.rental-calendar :deep(.v-date-picker-month__day) { width: auto; min-width: 0; }
@media (max-width: 599px) {
 .rental-dialog__card :deep(.v-card-actions) { gap: 8px; }
 .rental-dialog__card :deep(.v-card-actions .v-btn) { font-size: .75rem; flex: 1 1 auto; }
 .rental-dialog__card :deep(.v-card-actions .v-spacer) { display: none; }
 .rental-dialog__card :deep(.v-card--variant-outlined .v-card-text) { padding: 14px !important; }
 .rental-calendar :deep(.v-date-picker-month__day .v-btn) { width: 32px; height: 32px; }
}

.provider-panel :deep(.v-form) { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 20px; align-items: start; }
.provider-photos, .provider-panel :deep(.v-form > .v-btn) { grid-column: 1 / -1; }
.provider-panel :deep(.v-form > .v-btn) { min-height: 44px; }
.provider-panel :deep(.v-input) { min-width: 0; }
@media (max-width: 699px) { .provider-panel :deep(.v-form) { grid-template-columns: minmax(0, 1fr); } }
</style>
