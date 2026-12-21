<template>
  <section class="pricing mb-5">
    <v-text-field
      v-model="vehicle.dienas_nomas_cena"
      density="compact"
      hide-details
      inputmode="decimal"
      :label="t('map.pricePerDay')"
      required
      suffix="€"
      variant="outlined"
    />
    <v-switch
      v-model="vehicle.hourly_rental_enabled"
      color="primary"
      density="compact"
      hide-details
      :label="t('rental.enabled')"
    />
    <template v-if="vehicle.hourly_rental_enabled">
      <v-text-field
        v-model="vehicle.hourly_price"
        density="compact"
        hide-details
        inputmode="decimal"
        :label="t('rental.hourPrice')"
        required
        suffix="€"
        variant="outlined"
      />
      <label class="text-body-2">{{ t('rental.max') }}
        <v-text-field
          v-model="vehicle.max_hourly_duration"
          :aria-label="t('rental.max')"
          class="mt-1"
          density="compact"
          hide-details
          inputmode="numeric"
          required
          variant="outlined"
        />
      </label>
      <small>{{ t('rental.round') }}</small>
    </template>
    <v-radio-group
      v-model="vehicle.daily_pricing_type"
      color="primary"
      density="compact"
      hide-details
      :label="t('rental.mode')"
    >
      <v-radio :label="t('rental.rolling')" value="24h" />
      <v-radio :label="t('rental.fixed')" value="fixed" />
    </v-radio-group>
    <TimeField
      v-if="vehicle.daily_pricing_type === 'fixed'"
      v-model="vehicle.daily_return_time"
      density="compact"
      hide-details
      :label="t('rental.returnTime') + ' · Europe/Riga'"
      variant="outlined"
    />
    <v-alert
      v-if="error && vehicle.dienas_nomas_cena !== ''"
      density="compact"
      role="alert"
      type="error"
      variant="tonal"
    >{{ t(error) }}</v-alert>
    <div v-if="!error" aria-live="polite" class="examples">
      <strong>{{ t(vehicle.discounts_enabled ? 'rental.baseExamples' : 'rental.preview') }}</strong>
      <div v-for="[hours, amount] in priceExamples(vehicle)" :key="hours">{{ hours }} {{ t('rental.h') }} · {{ formatPrice(amount / 100) }}</div>
      <div v-if="vehicle.hourly_rental_enabled && vehicle.daily_pricing_type === '24h'">{{ vehicle.max_hourly_duration }} {{ t('rental.h') }} + 1 {{ t('rental.min') }} · {{ formatPrice(cents(vehicle.dienas_nomas_cena) / 100) }}</div>
      <div v-if="vehicle.daily_pricing_type === '24h'">24 {{ t('rental.h') }} + 1 {{ t('rental.min') }} · {{ formatPrice(cents(vehicle.dienas_nomas_cena) * 2 / 100) }}</div>
      <small v-else>{{ formatPrice(cents(vehicle.dienas_nomas_cena) / 100) }} · {{ t('rental.fixedHint', { time: vehicle.daily_return_time }) }}</small>
    </div>
    <DurationDiscountFields v-model="vehicle" />
    <DateField
      v-model="blockedDay"
      append-inner-icon="mdi-plus-circle-outline"
      density="compact"
      hide-details
      :label="t('rental.block')"
      variant="outlined"
      @click:append-inner="addDate"
      @keydown.enter.prevent="addDate"
    />
    <div v-if="vehicle.blocked_dates?.length" class="d-flex flex-wrap ga-1">
      <v-chip v-for="(date, i) in vehicle.blocked_dates" :key="date" closable @click:close="vehicle.blocked_dates.splice(i, 1)">{{ formatDate(date) }}</v-chip>
    </div>
  </section>
</template>
<script setup>
  import { computed, ref } from 'vue'
  import { useLocale } from '@/stores/locale'
  import { formatDate } from '@/utils/calendar'
  import { cents, priceExamples, rateError } from '@/utils/rentalPricing'
  import DateField from './DateField.vue'
  import DurationDiscountFields from './DurationDiscountFields.vue'
  import TimeField from './TimeField.vue'

  const vehicle = defineModel({ type: Object, required: true })
  const { t, formatPrice } = useLocale()
  const error = computed(() => rateError(vehicle.value))
  const blockedDay = ref('')
  function addDate () {
    const dates = vehicle.value.blocked_dates
    if (blockedDay.value && !dates.includes(blockedDay.value)) dates.push(blockedDay.value)
    blockedDay.value = ''
  }
</script>
<style scoped>
.pricing { display: grid; gap: 12px; min-width: 0; grid-template-columns: minmax(0, 1fr); }
.pricing :deep(.v-label) { white-space: normal; overflow-wrap: anywhere; }
.examples { padding: 14px; background: var(--er-primary-soft); border-radius: 14px; display: flex; flex-wrap: wrap; gap: 6px 16px; font-size: .875rem; }
.examples strong, .examples small { width: 100%; }
</style>
