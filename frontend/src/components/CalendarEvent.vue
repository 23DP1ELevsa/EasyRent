<template>
  <v-dialog
    :aria-label="title"
    max-width="510"
    :model-value="true"
    :persistent="saving"
    scrollable
    @update:model-value="close"
  >
    <v-card class="calendar-event">
      <v-card-text>
        <h3 class="mb-4">{{ title }} <span v-if="event.total">#{{ event.id }}</span></h3>
        <template v-if="block">
          <p v-if="removing">{{ t('calendar.remove') }}</p>
          <template v-else>
            <RentalPeriodFields v-model="fields" :disabled="saving" />
            <v-textarea
              v-model="reason"
              class="mt-4"
              :disabled="saving"
              hide-details
              :label="t('calendar.reason')"
              maxlength="255"
              rows="2"
              variant="outlined"
            />
          </template>
        </template>
        <template v-else>
          <strong v-if="event.client">{{ event.client }}</strong>
          <v-alert v-if="event.conflict" type="warning" variant="tonal">{{ t('calendar.returnConflict') }}</v-alert>
          <p>{{ t('payment.pickup') }} · {{ format(event.plannedStart ?? event.start) }}</p>
          <p>{{ t('payment.return') }} · {{ format(event.plannedEnd ?? event.end) }}</p>
          <p v-if="event.actualStart">{{ t('calendar.actualStart') }} · {{ format(event.actualStart) }}</p>
          <p v-if="event.actualEnd">{{ t('calendar.actualEnd') }} · {{ format(event.actualEnd) }}</p>
          <p>{{ t('rental.duration') }} · {{ Math.floor(minutes / 60) }} {{ t('rental.h') }} {{ minutes % 60 }} {{ t('rental.min') }}</p>
          <template v-if="event.total">
            <BookingPrice v-if="event.pricing" class="my-4" :paid-until="format(event.pricing.paid_until)" :pricing="event.pricing" />
            <strong>{{ t('profile.reservations.paid') }} · {{ formatPrice(event.total) }}</strong>
            <p v-if="event.test">{{ t('calendar.test') }}</p>
            <v-btn
              v-if="event.invoice"
              class="mt-3"
              :loading="saving"
              size="small"
              variant="tonal"
              @click="invoice"
            >{{ t('profile.invoice.download') }}</v-btn>
          </template>
        </template>
        <p class="mt-2 text-caption">{{ zone }}</p>
        <p v-if="error" class="text-error" role="alert">{{ error }}</p>
      </v-card-text>
      <v-card-actions class="flex-wrap px-4 pb-4">
        <v-btn v-if="block && event.id && !removing" color="error" :disabled="saving" @click="removing = true">{{ t('map.delete') }}</v-btn>
        <v-spacer />
        <v-btn :disabled="saving" @click="close">{{ t(block ? 'map.cancel' : 'map.close') }}</v-btn>
        <v-btn
          v-if="block"
          :color="removing ? 'error' : 'primary'"
          :loading="saving"
          variant="flat"
          @click="save"
        >{{ t(removing ? 'map.delete' : 'map.save') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
<script setup>
  import { computed, ref } from 'vue'
  import { useUnsavedChanges } from './useUnsavedChanges'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { formatDateTime as format, instant, localFields, zone } from '@/utils/calendar'
  import BookingPrice from './BookingPrice.vue'
  import RentalPeriodFields from './RentalPeriodFields.vue'

  const props = defineProps({ event: { type: Object, required: true }, vehicleId: Number })
  const emit = defineEmits(['close', 'changed'])
  const { t, formatPrice } = useLocale()
  const block = props.event.status === 'blocked'
  const title = computed(() => t('calendar.' + (block && !props.event.id ? 'block' : props.event.status)))
  const fields = ref([localFields(props.event.start), localFields(props.event.end)])
  const reason = ref(props.event.reason || '')
  const minutes = Math.floor(((props.event.plannedEnd ?? props.event.end) - (props.event.plannedStart ?? props.event.start)) / 60_000)
  const saving = ref(false)
  const removing = ref(false)
  const error = ref('')
  const original = ref(JSON.stringify([fields.value, reason.value]))
  const formState = () => JSON.stringify([fields.value, reason.value])
  const confirmDiscard = useUnsavedChanges(() => block && formState() !== original.value)
  async function close () {
    if (!saving.value && await confirmDiscard()) emit('close')
  }
  async function save () {
    const [start, end] = fields.value.map(field => instant(field))
    if (!removing.value && (!start || !end || start >= end)) {
      error.value = t('booking.invalidPeriod')
      return
    }
    const id = props.event.id
    saving.value = true
    try {
      const response = await apiFetch('/api/transport/' + props.vehicleId + '/blocks' + (id ? '/' + id : ''), {
        method: removing.value ? 'DELETE' : (id ? 'PUT' : 'POST'),
        headers: { 'Content-Type': 'application/json' },
        body: removing.value ? undefined : JSON.stringify({ start: +start, end: +end, reason: reason.value }),
      })
      if (response.ok) {
        original.value = formState()
        emit('changed', removing.value ? null : fields.value[0].date)
      } else error.value = (await response.json()).message || t('map.messages.saveFailed')
    } catch {
      error.value = t('map.messages.saveError')
    } finally {
      saving.value = false
    }
  }
  async function invoice () {
    saving.value = true
    try {
      const response = await apiFetch('/api/rezervacijas/' + props.event.id + '/invoice', { cache: 'no-store' })
      if (!response.ok) throw new Error(t('profile.invoice.error'))
      const link = document.createElement('a')
      link.href = URL.createObjectURL(await response.blob())
      link.download = 'EasyRent-' + props.event.id + '.html'
      link.click()
      setTimeout(() => URL.revokeObjectURL(link.href), 1000)
    } catch {
      error.value = t('profile.invoice.error')
    } finally {
      saving.value = false
    }
  }
</script>
<style scoped>
.calendar-event { overflow-wrap: anywhere; }
.calendar-event p { margin-block: 6px; }
</style>
