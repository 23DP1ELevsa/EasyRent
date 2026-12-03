<template>
  <div class="rental-filters">
    <v-text-field
      v-model="model.q"
      clearable
      density="comfortable"
      hide-details
      :label="copy.searchPlaceholder"
      prepend-inner-icon="mdi-magnify"
      variant="outlined"
    />

    <section class="filter-section">
      <h3>{{ copy.filterLabels.type }}<span v-if="model.typeId" class="filter-count">1</span></h3>
      <div :aria-label="copy.filterLabels.type" class="type-grid" role="group">
        <button
          v-for="type in typeOptions"
          :key="type.value"
          :aria-pressed="model.typeId === type.value"
          type="button"
          @click="model.typeId = model.typeId === type.value ? null : type.value"
        >
          <v-icon :icon="getTransportTypeIcon(type.name || type.title)" size="21" />
          <span>{{ type.title }}</span>
        </button>
      </div>
      <p v-if="typeOptions.length === 0" class="filter-hint">{{ copy.noTypes }}</p>
    </section>

    <section class="filter-section">
      <h3>{{ copy.priceAvailability }}<span v-if="priceCount" class="filter-count">{{ priceCount }}</span></h3>
      <div class="price-inputs">
        <v-text-field
          v-model.number="model.minPrice"
          :aria-describedby="invalidPrice ? 'rental-price-error' : undefined"
          density="comfortable"
          :error="invalidPrice"
          hide-details
          inputmode="decimal"
          :label="copy.filterLabels.minPrice"
          min="0"
          step="any"
          type="number"
          variant="outlined"
        />
        <v-text-field
          v-model.number="model.maxPrice"
          :aria-describedby="invalidPrice ? 'rental-price-error' : undefined"
          density="comfortable"
          :error="invalidPrice"
          hide-details
          inputmode="decimal"
          :label="copy.filterLabels.maxPrice"
          min="0"
          step="any"
          type="number"
          variant="outlined"
        />
      </div>
      <p v-if="invalidPrice" id="rental-price-error" class="price-error" role="alert">{{ copy.invalidPriceRange }}</p>
      <v-switch
        v-model="model.onlyAvailable"
        aria-describedby="rental-availability-hint"
        class="availability-switch"
        color="primary"
        hide-details
        inset
        :label="copy.quickAvailable"
      />
      <p id="rental-availability-hint" class="filter-hint">{{ copy.availabilityHint }}</p>
    </section>

    <section class="filter-section">
      <h3>{{ copy.filterDetails }}<span v-if="detailsCount" class="filter-count">{{ detailsCount }}</span></h3>
      <div class="attribute-inputs">
        <v-select
          v-model="model.gearbox"
          clearable
          density="comfortable"
          hide-details
          item-title="title"
          item-value="value"
          :items="gearboxOptions"
          :label="copy.filterLabels.gearbox"
          variant="outlined"
        />
        <v-select
          v-model="model.fuel"
          clearable
          density="comfortable"
          hide-details
          item-title="title"
          item-value="value"
          :items="fuelOptions"
          :label="copy.filterLabels.fuel"
          variant="outlined"
        />
        <v-select
          v-model="model.companyId"
          clearable
          density="comfortable"
          hide-details
          item-title="title"
          item-value="value"
          :items="companyOptions"
          :label="copy.filterLabels.provider"
          variant="outlined"
        />
      </div>
    </section>

    <section class="filter-section">
      <h3>
        {{ t('vehicleLicence.category') }}
        <span v-if="model.licenceCategories.length > 0" class="filter-count">{{ model.licenceCategories.length }}</span>
      </h3>
      <DrivingLicenceFilters v-model="model.licenceCategories" />
    </section>
  </div>
</template>

<script setup>
  import { computed } from 'vue'
  import DrivingLicenceFilters from '@/components/DrivingLicenceFilters.vue'
  import { useLocale } from '@/stores/locale'
  import { hasValidPriceRange, normalizePriceFilter } from '@/utils/rentalFilters'
  import { getTransportTypeIcon } from '@/utils/vehicleVisuals'

  const model = defineModel({ type: Object, required: true })
  defineProps({
    typeOptions: { type: Array, default: () => [] },
    companyOptions: { type: Array, default: () => [] },
    gearboxOptions: { type: Array, default: () => [] },
    fuelOptions: { type: Array, default: () => [] },
  })

  const { t } = useLocale()
  const copy = computed(() => t('map'))
  const invalidPrice = computed(() => !hasValidPriceRange(model.value))
  const priceCount = computed(() => [normalizePriceFilter(model.value.minPrice) !== null, normalizePriceFilter(model.value.maxPrice) !== null, model.value.onlyAvailable].filter(Boolean).length)
  const detailsCount = computed(() => [model.value.gearbox, model.value.fuel, model.value.companyId].filter(Boolean).length)
</script>

<style scoped>
.rental-filters { display: grid; grid-template-columns: minmax(0, 1fr); gap: 18px; min-width: 0; }
.filter-section { display: grid; min-width: 0; gap: 10px; padding-block-end: 20px; border-block-end: 1px solid var(--er-stroke); }
.filter-section:last-child { padding-block-end: 0; border: 0; }
.filter-section h3 { display: flex; align-items: center; gap: 8px; font-size: 1rem; line-height: 1.3; }
.filter-count { display: inline-grid; flex-shrink: 0; place-items: center; min-width: 22px; height: 22px; padding-inline: 5px; border-radius: 999px; background: var(--er-primary-soft); color: var(--er-primary-strong); font-size: .73rem; }
.type-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
.type-grid button {
  display: grid;
  place-items: center;
  align-content: center;
  gap: 4px;
  min-height: 64px;
  padding: 6px;
  border: 1px solid transparent;
  border-radius: var(--er-radius-md);
  background: var(--er-bg-soft);
  color: var(--er-text);
  font-size: .78rem;
  font-weight: 750;
  line-height: 1.25;
  overflow-wrap: anywhere;
  cursor: pointer;
}
.type-grid button .v-icon { color: var(--er-text-muted); }
.type-grid button:hover { border-color: var(--er-stroke-strong); }
.type-grid button[aria-pressed='true'] { border-color: var(--er-primary-strong); background: var(--er-primary-soft); color: var(--er-primary-strong); }
.type-grid button[aria-pressed='true'] .v-icon { color: inherit; }
.price-inputs { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
.attribute-inputs { display: grid; gap: 10px; }
.price-inputs .v-input, .attribute-inputs .v-input { min-width: 0; }
.availability-switch :deep(.v-selection-control) { min-height: 44px; }
.filter-hint, .price-error { color: var(--er-text-muted); font-size: .78rem; line-height: 1.5; }
.availability-switch + .filter-hint { margin-top: -6px; }
.price-error { color: rgb(var(--v-theme-error)); }
.rental-filters :deep(.v-field) { min-height: 46px; }
.rental-filters :deep(.v-field__clearable .v-icon) { min-width: 44px; min-height: 44px; }
@media (min-width: 360px) {
  .type-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
@media (min-width: 560px) {
  .type-grid button { display: flex; justify-content: flex-start; gap: 8px; padding-inline: 12px; min-height: 50px; text-align: start; font-size: .85rem; }
  .attribute-inputs { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .attribute-inputs > :last-child { grid-column: 1 / -1; }
}
@media (max-width: 359px) {
  .price-inputs { grid-template-columns: minmax(0, 1fr); }
}
</style>
