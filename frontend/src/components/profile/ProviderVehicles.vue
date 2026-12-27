<template>
  <template v-if="section !== 'overview'">
    <EmptyState v-if="vehicles.length === 0" icon="mdi-car-outline" :title="t('dashboard.noFleet')" :description="t('ux.noFleetHint')">
      <v-btn color="primary" variant="tonal" :loading="loading" @click="manage()">{{ t('map.addVehicle') }}</v-btn>
    </EmptyState>
    <EmptyState v-else-if="section === 'calendar' && choices.length === 0" icon="mdi-calendar-blank-outline" :title="t('dashboard.noFleet')">
      <v-btn variant="text" :to="{ query: { section: 'vehicles' } }">{{ t('dashboard.vehicles') }}</v-btn>
    </EmptyState>
    <template v-else-if="section === 'calendar'">
      <p>{{ t('dashboard.choose') }}</p>
      <v-autocomplete
        v-model="selectedId"
        hide-details
        item-title="name"
        item-value="id"
        :items="choices"
        :label="t('calendar.vehicle')"
        variant="outlined"
      />
      <div v-if="selected" class="surface calendar-choice">
        <VehicleListingPhoto v-if="selected.primary_photo_url || selected.owner_photo_url" compact :vehicle="selected" />
        <button class="calendar-choice__link" type="button" @click="calendar(selected)">
          <v-icon v-if="!selected.primary_photo_url && !selected.owner_photo_url" color="primary" icon="mdi-calendar-month-outline" size="38" />
          <span>{{ selected.marka }} {{ selected.modelis }}<strong>{{ t('dashboard.open') }}</strong></span>
          <v-icon icon="mdi-chevron-right" />
        </button>
      </div>
    </template>
    <template v-else>
      <div class="fleet-filters">
        <v-select
          v-model="status"
          density="comfortable"
          hide-details
          :items="statusOptions"
          :label="t('availability.publication')"
          variant="outlined"
        />
        <v-select
          v-model="sort"
          density="comfortable"
          hide-details
          :items="sortOptions"
          :label="t('listing.sort')"
          variant="outlined"
        />
        <v-select
          v-model="direction"
          density="comfortable"
          hide-details
          :items="directionOptions"
          :label="t('listing.order')"
          variant="outlined"
        />
      </div>
      <EmptyState v-if="filtered.length === 0" icon="mdi-filter-outline" :title="t('listing.noResults')">
        <v-btn variant="text" @click="status = 'all'">{{ t('map.resetFilters') }}</v-btn>
      </EmptyState>
      <div v-else class="fleet-grid">
        <RentalVehicleCard
          v-for="item in filtered.slice((page - 1) * 6, page * 6)"
          :key="item.transportlidzeklis_id"
          v-bind="card(item)"
          @calendar="calendar(item)"
          @details="detailId = item.transportlidzeklis_id"
          @edit="manage(item)"
        />
      </div>
      <v-pagination
        v-if="pages > 1"
        v-model="page"
        density="comfortable"
        :length="pages"
        :total-visible="3"
      />
    </template>
  </template>
  <RentalDialog
    :is-mobile="mobile"
    :model-value="!!detail"
    :title="t('map.vehicleDetails')"
    width="580"
    @update:model-value="detailId = null"
  >
    <RentalVehicleCard
      v-if="detail"
      v-bind="card(detail)"
      :show-details="false"
      @calendar="calendar(detail)"
      @edit="manage(detail)"
    />
  </RentalDialog>
  <VehicleManager
    ref="manager"
    v-model="adding"
    :is-mobile="mobile"
    :provider-id="providerId"
    :transport-items="vehicles"
    :type-options="typeOptions"
    @changed="emit('changed')"
  />
</template>
<script setup>
  import { computed, ref, watch } from 'vue'
  import { useDisplay } from 'vuetify'
  import EmptyState from '@/components/EmptyState.vue'
  import RentalDialog from '@/components/RentalDialog.vue'
  import RentalVehicleCard from '@/components/RentalVehicleCard.vue'
  import VehicleListingPhoto from '@/components/VehicleListingPhoto.vue'
  import VehicleManager from '@/components/VehicleManager.vue'
  import { fetchVehicleTypes } from '@/services/vehicleTypes'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import { isVehicleAvailable } from '@/utils/rentalPricing'
  import { publicationStatus, useVehicleLabels } from '@/utils/vehicleLabels'

  const props = defineProps({
    providerId: { type: Number, required: true },
    section: { type: String, required: true },
    vehicles: { type: Array, required: true },
  })
  const emit = defineEmits(['calendar', 'changed'])
  const { t } = useLocale()
  const { notifyError } = useNotifications()
  const { typeLabel, buildVehicleDetails } = useVehicleLabels()
  const { width } = useDisplay()
  const mobile = computed(() => width.value < 768)
  const detailId = ref(null)
  const detail = computed(() => props.vehicles.find(vehicle => vehicle.transportlidzeklis_id === detailId.value))
  const status = ref('all')
  const sort = ref('published_at')
  const direction = ref('descending')
  const statusOptions = computed(() => ['all', 'draft', 'pieejams', 'neaktivs'].map(value => ({ value, title: t('listing.states.' + value) })))
  const sortOptions = computed(() => ['published_at', 'updated_at', 'dienas_nomas_cena', 'views_count'].map(value => ({ value, title: t('listing.sortFields.' + value) })))
  const directionOptions = computed(() => ['descending', 'ascending'].map(value => ({ value, title: t('listing.' + value) })))
  const filtered = computed(() => {
    const key = sort.value
    const valueOf = vehicle => {
      const value = vehicle[key]
      if (value == null) return null
      return key.endsWith('_at') ? Date.parse(value) : Number(value)
    }
    const matches = props.vehicles.filter(vehicle => status.value === 'all' || publicationStatus(vehicle) === status.value)
    // The filter already created a new array. Keep sorting compatible with the supported browsers.
    // eslint-disable-next-line unicorn/no-array-sort
    return matches.sort((a, b) => {
      const left = valueOf(a)
      const right = valueOf(b)
      if (left == null && right != null) return 1
      if (left != null && right == null) return -1
      return (direction.value === 'ascending' ? left - right : right - left) || b.transportlidzeklis_id - a.transportlidzeklis_id
    })
  })
  const page = ref(1)
  const pages = computed(() => Math.ceil(filtered.value.length / 6))
  watch([status, sort, direction], () => {
    page.value = 1
  })
  watch(pages, n => {
    page.value = Math.max(1, Math.min(n, page.value))
  })
  watch(page, () => document.querySelector('#account-title')?.scrollIntoView())
  const manager = ref(null)
  const adding = ref(false)
  const types = ref([])
  const typeOptions = computed(() => types.value.map(type => ({ title: typeLabel(type.nosaukums), value: type.veids_id })))
  const selectedId = ref()
  const calendarVehicles = computed(() => props.vehicles.filter(vehicle => vehicle.statuss !== 'draft'))
  const choices = computed(() => calendarVehicles.value.map(v => ({
    name: [v.marka, v.modelis, v.registracijas_numurs].filter(Boolean).join(' '), id: v.transportlidzeklis_id,
  })))
  const selected = computed(() => calendarVehicles.value.find(v => v.transportlidzeklis_id === selectedId.value))
  watch(choices, list => {
    if (!selected.value) selectedId.value = list[0]?.id
  }, { immediate: true })

  function card (vehicle) {
    return { vehicle, canEdit: true, ownerListing: true, available: isVehicleAvailable(vehicle), details: buildVehicleDetails(vehicle), showReviews: false }
  }
  function calendar (item) {
    detailId.value = null
    selectedId.value = item.transportlidzeklis_id
    emit('calendar', item)
  }
  const loading = ref(false)
  async function manage (item) {
    if (loading.value) return
    if (types.value.length === 0) {
      loading.value = true
      try {
        types.value = await fetchVehicleTypes()
      } catch {
        notifyError(t('map.messages.loadTransportError'))
        return
      } finally {
        loading.value = false
      }
    }
    detailId.value = null
    if (item) manager.value?.openEditVehicle(item)
    else adding.value = true
  }
  defineExpose({ add: () => manage() })
</script>
<style scoped>
.fleet-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 310px), 1fr)); gap: 18px; }
.fleet-filters { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 185px), 1fr)); gap: 12px; margin-bottom: 16px; }
.calendar-choice { display: flex; align-items: center; padding: 16px; text-align: start; gap: 14px; }
.calendar-choice__link { flex: 1; min-width: 0; min-height: 44px; display: flex; align-items: center; gap: 14px; text-align: start; }
.calendar-choice span { flex: 1; overflow-wrap: anywhere; }
.calendar-choice strong { display: block; color: var(--er-primary-strong); }
.calendar-choice .listing-photo { flex: 0 0 22%; border-radius: 12px; }
</style>
