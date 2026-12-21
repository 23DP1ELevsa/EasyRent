<template>
  <section class="discount-fields">
    <v-switch
      v-model="vehicle.discounts_enabled"
      color="primary"
      density="compact"
      hide-details
      :label="t('rental.discountTitle')"
    />
    <template v-if="vehicle.discounts_enabled || errors.some(Boolean)">
      <p>{{ t('rental.discountHelp') }}</p>
      <div v-for="(rule, i) in vehicle.discounts" :key="i" class="discount-rule">
        <label class="minimum">{{ t('rental.minimum') }}
          <v-text-field
            v-model="rule.minimum"
            :aria-label="t('rental.minimum')"
            class="mt-1"
            density="compact"
            hide-details
            inputmode="numeric"
            required
            variant="outlined"
          />
        </label>
        <v-select
          v-model="rule.unit"
          density="compact"
          hide-details
          :items="[{ value: 'hour', title: t('rental.hoursUnit') }, { value: 'day', title: t('rental.daysUnit') }]"
          :label="t('rental.discountUnit')"
          variant="outlined"
        />
        <v-text-field
          v-model="rule.percent"
          density="compact"
          hide-details
          inputmode="numeric"
          :label="t('rental.discount')"
          required
          suffix="%"
          variant="outlined"
        />
        <v-btn
          :aria-label="t('rental.discountRemove')"
          icon="mdi-trash-can-outline"
          size="small"
          variant="text"
          @click="vehicle.discounts.splice(i, 1)"
        />
        <small v-if="errors[i]" class="rule-error text-error" role="alert">{{ t(errors[i]) }}</small>
      </div>
      <v-btn
        color="primary"
        :disabled="vehicle.discounts.length >= discountLimit"
        prepend-icon="mdi-plus"
        variant="tonal"
        @click="vehicle.discounts.push({ minimum: '', unit: 'day', percent: '' })"
      >{{ t('rental.discountAdd') }}</v-btn>
      <small v-if="vehicle.discounts.length >= discountLimit">{{ t('rental.discount_limit') }}</small>
      <v-alert
        v-if="vehicle.discounts.length > 0 && !errors.some(Boolean)"
        density="compact"
        type="warning"
        variant="tonal"
      >
        <p v-if="hasLowerDiscount(vehicle.discounts)">{{ t('rental.lowerDiscount') }}</p>
        {{ t('rental.priceDrop') }}
      </v-alert>
    </template>
  </section>
</template>

<script setup>
  import { computed } from 'vue'
  import { useLocale } from '@/stores/locale'
  import { discountLimit, discountRuleErrors, hasLowerDiscount } from '@/utils/rentalPricing'

  const vehicle = defineModel({ type: Object, required: true })
  const errors = computed(() => discountRuleErrors(vehicle.value.discounts))
  const { t } = useLocale()
</script>

<style scoped>
.discount-fields { container-type: inline-size; display: grid; grid-template-columns: minmax(0,1fr); gap: 12px; font-size: .86rem; overflow-wrap: anywhere; }
.discount-fields > p { color: var(--er-text-muted); }
.discount-fields > .v-btn { height: auto; min-height: 42px; }
.discount-fields :deep(.v-btn__content) { white-space: normal; }
.discount-rule { display: grid; grid-template-columns: minmax(0,1.6fr) minmax(0,1fr) minmax(0,1fr) auto; align-items: end; gap: 8px; padding: 12px; background: var(--er-primary-soft); border-radius: var(--er-radius-md); }
.discount-rule > * { min-width: 0; }
.rule-error { grid-column: 1 / -1; font-size: .82rem; }
@container (max-width: 525px) {
  .discount-rule { grid-template-columns: minmax(0,1fr) minmax(0,1fr); }
  .minimum { grid-column: 1 / -1; padding-right: 44px; grid-row: 1; }
  .discount-rule .v-btn { grid-column: 2; grid-row: 1; justify-self: end; }
}
@container (max-width: 275px) {
  .discount-rule > .v-input { grid-column: 1 / -1; }
}
</style>
