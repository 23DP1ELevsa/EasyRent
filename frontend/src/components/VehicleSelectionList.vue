<template>
  <ul class="selection-list">
    <li v-for="vehicle in vehicles" :key="vehicle.transportlidzeklis_id">
      <RouterLink :to="vehicleActionRoute(vehicle.transportlidzeklis_id, 'details')" @click="$emit('open-listing')">
        <VehiclePhoto aria-hidden="true" :src="getVehicleImage(vehicle)" />
        <span>{{ name(vehicle) }}</span>
      </RouterLink>
      <v-btn
        :aria-label="removeLabel + ' · ' + name(vehicle)"
        icon="mdi-close"
        size="44"
        variant="text"
        @click="$emit('remove', vehicle.transportlidzeklis_id)"
      />
    </li>
  </ul>
</template>

<script setup>
  import { vehicleActionRoute } from '@/router/paths'
  import { useLocale } from '@/stores/locale'
  import { getVehicleImage } from '@/utils/vehicleVisuals'
  import VehiclePhoto from './VehiclePhoto.vue'

  defineProps({
    vehicles: { type: Array, required: true },
    removeLabel: { type: String, required: true },
  })
  defineEmits(['open-listing', 'remove'])
  const { t } = useLocale()
  const name = vehicle => [vehicle.marka, vehicle.modelis].filter(Boolean).join(' ') || t('listing.untitled')
</script>

<style scoped>
.selection-list { list-style: none; padding: 0; }
.selection-list li { display: flex; align-items: center; gap: 8px; min-height: 52px; border-bottom: 1px solid var(--er-stroke); }
.selection-list a { flex: 1; display: grid; grid-template-columns: 58px minmax(0, 1fr); align-items: center; gap: 10px; min-width: 0; padding-block: 6px; color: var(--er-text); font-weight: 700; text-decoration: none; overflow-wrap: anywhere; }
.selection-list a:hover { color: var(--er-primary-strong); text-decoration: underline; }
.selection-list .vehicle-photo { --vehicle-photo-ratio: 16 / 10; border-radius: 6px; }
.selection-list .vehicle-photo :deep(.vehicle-photo__placeholder span) { display: none; }
.selection-list .v-btn { flex: none; }
</style>
