<template>
  <div class="reservation-period-fields">
    <template v-for="(field, index) in fields" :key="index">
      <DateField
        v-model="field.date"
        density="comfortable"
        :disabled="disabled"
        hide-details
        :label="t(index ? 'map.endDate' : 'map.startDate')"
        variant="outlined"
      />
      <TimeField
        v-model="field.time"
        density="comfortable"
        :disabled="disabled"
        hide-details
        :label="t(index ? 'map.endTime' : 'map.startTime')"
        variant="outlined"
      />
      <v-checkbox
        v-if="repeated(field)"
        v-model="field.late"
        class="repeat"
        density="compact"
        :disabled="disabled"
        hide-details
        :label="t('rental.second')"
      />
    </template>
  </div>
</template>

<script setup>
  import { useLocale } from '@/stores/locale'
  import { repeated } from '@/utils/calendar'

  import DateField from './DateField.vue'
  import TimeField from './TimeField.vue'
  const fields = defineModel({ type: Array, required: true })
  defineProps({ disabled: Boolean })
  const { t } = useLocale()
</script>

<style scoped>
.reservation-period-fields { display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr); gap: 14px 8px; }
.reservation-period-fields :deep(input) { min-width: 0; width: 100%; font-size: 16px; }
.repeat { grid-column: 1 / -1; }
@media (max-width: 379px) {
  .reservation-period-fields { grid-template-columns: minmax(0, 1fr); }
}
</style>
