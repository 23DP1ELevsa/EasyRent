<template>
  <v-dialog
    :aria-label="t('availability.next')"
    max-width="480"
    :model-value="true"
    scrollable
    @update:model-value="emit('close')"
  >
    <v-card class="rental-dialog__card">
      <v-card-title>{{ t('availability.next') }}</v-card-title>
      <v-card-text>
        <v-select
          v-if="vehicles.length > 1"
          v-model="id"
          :item-title="name"
          item-value="transportlidzeklis_id"
          :items="vehicles"
          :label="t('availability.vehicle')"
          variant="outlined"
        />
        <strong v-else-if="vehicle">{{ name(vehicle) }}</strong>
        <p v-if="!id">{{ t('availability.choose') }}</p>
        <div v-else aria-live="polite">
          <v-progress-linear v-if="busy" class="mt-3" color="primary" indeterminate />
          <v-alert
            v-else-if="error"
            class="mt-3"
            density="compact"
            type="error"
            variant="tonal"
          >
            {{ t('availability.error') }}
            <v-btn size="small" variant="text" @click="retry++">{{ t('map.retry') }}</v-btn>
          </v-alert>
          <p v-else-if="result && !result.period" class="mt-3">{{ t('availability.noSlot', { days: result.lookahead_days }) }}</p>
          <div v-else-if="result?.period" class="mt-3">
            <div>{{ t('payment.pickup') }} · <strong>{{ formatDateTime(result.period.start) }}</strong></div>
            <div>{{ t('payment.return') }} · <strong>{{ formatDateTime(result.period.end) }}</strong></div>
            <div>{{ t('rental.rate') }} · {{ t('rental.' + result.period.unit) }}</div>
            <div class="text-caption">{{ t('map.timezone') }} · {{ zone }}</div>
          </div>
        </div>
      </v-card-text>
      <v-card-actions class="flex-wrap">
        <v-spacer />
        <v-btn @click="emit('close')">{{ t('map.close') }}</v-btn>
        <v-btn
          v-if="canSelect && result?.period"
          color="primary"
          variant="flat"
          @click="emit('select', vehicle, [result.period.start, result.period.end].map(localFields))"
        >{{ t('availability.usePeriod') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
  import { computed, ref, watch } from 'vue'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { formatDateTime, localFields, zone } from '@/utils/calendar'

  const props = defineProps({
    vehicles: { type: Array, required: true },
    period: { type: Array, default: null },
    canSelect: Boolean,
  })
  const emit = defineEmits(['close', 'select'])
  const { t } = useLocale()
  const id = ref(props.vehicles.length === 1 ? props.vehicles[0].transportlidzeklis_id : null)
  const vehicle = computed(() => props.vehicles.find(item => item.transportlidzeklis_id === id.value))
  const result = ref(null)
  const busy = ref(false)
  const error = ref(false)
  const retry = ref(0)
  const name = item => [item.marka, item.modelis].join(' ')

  watch([id, retry], async (_, __, cleanup) => {
    result.value = null
    error.value = false
    if (!id.value) return
    const controller = new AbortController()
    cleanup(() => controller.abort())
    busy.value = true
    const query = props.period ? new URLSearchParams({ start: props.period[0], end: props.period[1] }) : ''
    try {
      const response = await apiFetch('/api/transport/' + id.value + '/next-availability?' + query, { signal: controller.signal, cache: 'no-store' })
      if (!response.ok) throw new Error('Availability request failed')
      const data = await response.json()
      if (!controller.signal.aborted) result.value = data
    } catch {
      if (!controller.signal.aborted) error.value = true
    } finally {
      if (!controller.signal.aborted) busy.value = false
    }
  }, { immediate: true })
</script>
