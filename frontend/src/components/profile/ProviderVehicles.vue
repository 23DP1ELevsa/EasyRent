<template>
  <template v-if="section !== 'overview'">
    <p v-if="vehicles.length === 0" class="surface account-panel">{{ t('dashboard.noFleet') }}</p>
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
      <button v-if="selected" class="surface calendar-choice" type="button" @click="calendar(selected)">
        <VehiclePhoto v-if="selected.primary_photo_url" :src="selected.primary_photo_url" />
        <v-icon v-else color="primary" icon="mdi-calendar-month-outline" size="38" />
        <span>{{ selected.marka }} {{ selected.modelis }}<strong>{{ t('dashboard.open') }}</strong></span>
        <v-icon icon="mdi-chevron-right" />
      </button>
    </template>
    <template v-else>
      <div class="fleet-grid">
        <RentalVehicleCard
          v-for="item in vehicles.slice((page - 1) * 6, page * 6)"
          :key="item.transportlidzeklis_id"
          v-bind="card(item)"
          @calendar="calendar(item)"
          @details="detail = item"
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
    @update:model-value="detail = null"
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
  import RentalDialog from '@/components/RentalDialog.vue'
  import RentalVehicleCard from '@/components/RentalVehicleCard.vue'
  import VehicleManager from '@/components/VehicleManager.vue'
  import VehiclePhoto from '@/components/VehiclePhoto.vue'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import { isVehicleAvailable } from '@/utils/rentalPricing'
  import { useVehicleLabels } from '@/utils/vehicleLabels'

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
  const detail = ref(null)
  const page = ref(1)
  const pages = computed(() => Math.ceil(props.vehicles.length / 6))
  watch(pages, n => {
    page.value = Math.max(1, Math.min(n, page.value))
  })
  watch(page, () => document.querySelector('#account-title')?.scrollIntoView())
  const manager = ref(null)
  const adding = ref(false)
  const types = ref([])
  const typeOptions = computed(() => types.value.map(type => ({ title: typeLabel(type.nosaukums), name: type.nosaukums, tips: type.tips, value: type.veids_id })))
  const selectedId = ref()
  const choices = computed(() => props.vehicles.map(v => ({
    name: [v.marka, v.modelis, v.registracijas_numurs].filter(Boolean).join(' '), id: v.transportlidzeklis_id,
  })))
  const selected = computed(() => props.vehicles.find(v => v.transportlidzeklis_id === selectedId.value))
  watch(choices, list => {
    if (!selected.value) selectedId.value = list[0]?.id
  }, { immediate: true })

  function card (vehicle) {
    return { vehicle, canEdit: true, available: isVehicleAvailable(vehicle), details: buildVehicleDetails(vehicle), showReviews: false }
  }
  function calendar (item) {
    detail.value = null
    selectedId.value = item.transportlidzeklis_id
    emit('calendar', item)
  }
  let loading = false
  async function manage (item) {
    if (loading) return
    if (types.value.length === 0) {
      loading = true
      try {
        const response = await apiFetch('/api/transport/veidi')
        if (!response.ok) throw new Error('Failed to load vehicle types')
        types.value = await response.json()
      } catch {
        notifyError(t('map.messages.loadTransportError'))
        return
      } finally {
        loading = false
      }
    }
    detail.value = null
    if (item) manager.value?.openEditVehicle(item)
    else adding.value = true
  }
  defineExpose({ add: () => manage() })
</script>
<style scoped>
.fleet-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 310px), 1fr)); gap: 18px; }
.calendar-choice { display: flex; align-items: center; padding: 16px; text-align: start; gap: 14px; }
.calendar-choice span { flex: 1; }
.calendar-choice strong { display: block; color: var(--er-primary-strong); }
.calendar-choice .vehicle-photo { width: 22%; border-radius: 12px; }
</style>
