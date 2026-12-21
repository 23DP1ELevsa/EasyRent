<template>
  <v-select
    v-model="vehicle.veids_id"
    density="compact"
    item-title="title"
    item-value="value"
    :items="typeOptions"
    :label="copy.vehicleFields.type"
    variant="outlined"
  />
  <v-text-field v-model="vehicle.marka" density="compact" :label="copy.vehicleFields.brand" variant="outlined" />
  <v-text-field v-model="vehicle.modelis" density="compact" :label="copy.vehicleFields.model" variant="outlined" />
  <DrivingLicenceSelect v-model="vehicle.vaditaja_apliecibas_kategorija" persistent-placeholder />
  <v-select
    v-model="vehicle.atrumkarba"
    density="compact"
    :items="gearboxOptions"
    :label="copy.vehicleFields.gearbox"
    variant="outlined"
  />
  <v-select
    v-model="vehicle.degvielas_veids"
    density="compact"
    :items="fuelOptions"
    :label="copy.vehicleFields.fuel"
    variant="outlined"
  />

  <RentalPricingFields v-model="vehicle" />
  <v-select
    v-model="vehicle.statuss"
    density="compact"
    :items="statusOptions"
    :label="copy.vehicleFields.status"
    variant="outlined"
  />
  <v-text-field
    v-model="vehicle.registracijas_numurs"
    density="compact"
    :label="copy.vehicleFields.registrationNumber"
    variant="outlined"
  />
  <InsuranceFields v-model="vehicle.insurance" :category="typeOptions.find(type => type.value === vehicle.veids_id)" />
</template>
<script setup>
  import { computed } from 'vue'
  import DrivingLicenceSelect from '@/components/DrivingLicenceSelect.vue'
  import InsuranceFields from '@/components/InsuranceFields.vue'
  import RentalPricingFields from '@/components/RentalPricingFields.vue'
  import { useLocale } from '@/stores/locale'
  import { useVehicleLabels } from '@/utils/vehicleLabels'

  defineProps({ typeOptions: { type: Array, required: true } })
  const vehicle = defineModel({ type: Object, required: true })
  const { t } = useLocale()
  const { attributeOptions } = useVehicleLabels()
  const copy = computed(() => t('map'))
  const statusOptions = computed(() => attributeOptions(['pieejams', 'aiznemts', 'neaktivs']))
  const gearboxOptions = computed(() => attributeOptions(['Automāts', 'Mehānika', '-']))
  const fuelOptions = computed(() => attributeOptions(['Benzīns', 'Dīzelis', 'Elektro', '-']))
</script>
