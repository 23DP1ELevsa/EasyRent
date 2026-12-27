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
    :label="t('availability.publication')"
    variant="outlined"
  />
  <v-text-field
    v-model="vehicle.registracijas_numurs"
    density="compact"
    :label="copy.vehicleFields.registrationNumber"
    variant="outlined"
  />
  <DepositFields v-model="vehicle.deposit" />
  <section class="contract-rates">
    <strong>{{ t('documents.rates') }}</strong>
    <p>{{ t('documents.hint') }}</p>
    <v-text-field
      v-for="key in rateKeys"
      :key="key"
      v-model="vehicle.papildu_tarifi[key]"
      density="compact"
      :error-messages="rateError({ [key]: vehicle.papildu_tarifi[key] }) ? t('documents.invalid') : []"
      hide-details="auto"
      inputmode="decimal"
      :label="t('documents.' + key)"
      maxlength="9"
      suffix="€"
      variant="outlined"
    />
  </section>
</template>
<script setup>
  import { computed } from 'vue'
  import DepositFields from '@/components/DepositFields.vue'
  import DrivingLicenceSelect from '@/components/DrivingLicenceSelect.vue'
  import RentalPricingFields from '@/components/RentalPricingFields.vue'
  import { useLocale } from '@/stores/locale'
  import { rateError, rateKeys } from '@/utils/contractRates'
  import { useVehicleLabels } from '@/utils/vehicleLabels'

  defineProps({ typeOptions: { type: Array, required: true } })
  const vehicle = defineModel({ type: Object, required: true })
  const { t } = useLocale()
  const { attributeOptions } = useVehicleLabels()
  const copy = computed(() => t('map'))
  const statusOptions = computed(() => [
    { title: t('availability.published'), value: 'pieejams' },
    { title: t('availability.unpublished'), value: 'neaktivs' },
  ])
  const gearboxOptions = computed(() => attributeOptions(['Automāts', 'Mehānika', '-']))
  const fuelOptions = computed(() => attributeOptions(['Benzīns', 'Dīzelis', 'Elektro', '-']))
</script>
<style scoped>
.contract-rates { grid-column: 1 / -1; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 170px), 1fr)); gap: 12px; padding: 14px; border-radius: var(--er-radius-md); border: 1px solid var(--er-stroke); }
.contract-rates > strong, .contract-rates > p { grid-column: 1 / -1; }
.contract-rates p { font-size: .82rem; color: var(--er-text-muted); }
</style>
