<template>
  <details class="insurance-fields mb-4">
    <summary>
      <v-icon icon="mdi-shield-outline" size="20" />
      {{ copy.title }}
      <v-icon class="chevron" icon="mdi-chevron-down" size="20" />
    </summary>
    <div class="fields">
      <p class="text-caption text-medium-emphasis">{{ copy.hint }}</p>
      <template v-for="group in groups" :key="group.keys.join()">
        <component
          :is="group.optional ? 'details' : 'div'"
          v-if="group.keys.length > 0"
          :open="group.optional && group.keys.some(key => form.terms[key] !== 'unknown')"
        >
          <summary v-if="group.optional">{{ group.keys.join(' / ').toUpperCase() }} · {{ copy.optional }}</summary>
          <div class="pair">
            <v-select
              v-for="key in group.keys"
              :key="key"
              v-model="form.terms[key]"
              density="compact"
              hide-details
              :items="options"
              :label="key.toUpperCase()"
              variant="outlined"
            />
          </div>
        </component>
      </template>
      <div class="pair">
        <v-text-field
          v-model="form.terms.deductible"
          density="compact"
          hide-details
          inputmode="decimal"
          :label="copy.deductible"
          suffix="€"
          variant="outlined"
        />
        <DateField
          :key="dateKey"
          v-model="form.terms.valid_until"
          density="compact"
          hide-details
          :label="copy.valid_until"
          variant="outlined"
          @invalid-date="form.invalidDate = $event"
        />
      </div>
      <v-text-field
        v-model="form.terms.insurer"
        density="compact"
        hide-details
        :label="copy.insurer"
        maxlength="150"
        variant="outlined"
      />
      <v-textarea
        v-for="key in descriptions"
        :key="key"
        v-model="form.terms[key]"
        auto-grow
        density="compact"
        hide-details
        :label="copy[key]"
        max-rows="6"
        maxlength="2000"
        rows="2"
        variant="outlined"
      />
      <v-checkbox
        v-if="payload"
        v-model="form.confirmed"
        color="primary"
        density="compact"
        hide-details
        :label="copy.confirm"
      />
      <p v-else-if="payload === null" class="text-body-2">{{ copy.clearing }}</p>
      <p v-else-if="expired" class="text-body-2">{{ copy.expired }}</p>
      <p v-if="error && error !== 'insurance.confirmError'" class="text-error text-body-2" role="alert">{{ t(error) }}</p>
      <v-btn v-if="hasTerms(form.terms) || form.invalidDate" size="small" variant="text" @click="clear">{{ copy.clear }}</v-btn>
    </div>
  </details>
</template>

<script setup>
  import { computed, ref, watch } from 'vue'
  import { useLocale } from '@/stores/locale'
  import { localFields } from '@/utils/calendar'
  import { descriptions, hasTerms, insuranceError, insuranceFields, insurancePayload, optionalPolicies, policyStatuses } from '@/utils/insurance'
  import DateField from './DateField.vue'

  const props = defineProps({ category: Object })
  const form = defineModel({ type: Object, required: true })
  const { t } = useLocale()
  const dateKey = ref(0)
  const copy = computed(() => t('insurance'))
  const options = computed(() => policyStatuses.map(value => ({ value, title: copy.value[value] })))
  const groups = computed(() => {
    const optional = optionalPolicies(props.category)
    return [
      { keys: ['octa', 'kasko'].filter(key => !optional.includes(key)) },
      { keys: optional, optional: true },
    ]
  })
  const payload = computed(() => insurancePayload(form.value))
  const error = computed(() => insuranceError(form.value))
  const expired = computed(() => form.value.terms.valid_until && form.value.terms.valid_until < localFields(Date.now()).date)
  watch(() => form.value.terms, () => {
    form.value.confirmed = false
  }, { deep: true })

  function clear () {
    dateKey.value++
    form.value = { ...insuranceFields(), original: form.value.original }
  }
</script>

<style scoped>
.insurance-fields { grid-column: 1 / -1; min-width: 0; border: 1px solid var(--er-stroke); border-radius: var(--er-radius-md); background: var(--er-panel-soft); }
summary { display: flex; align-items: center; min-height: 46px; gap: 8px; padding: 10px 14px; cursor: pointer; list-style: none; font-weight: 750; font-size: .94rem; }
summary::-webkit-details-marker { display: none; }
.chevron { margin-left: auto; }
.insurance-fields[open] > summary .chevron { transform: rotate(180deg); }
.fields { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; padding: 0 14px 14px; }
.fields summary { display: list-item; list-style: revert; color: var(--er-primary-strong); padding-inline: 0; font-size: .82rem; }
.pair { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 188px), 1fr)); gap: 16px; }
.fields :deep(.v-input) { min-width: 0; }
.fields :deep(.v-checkbox .v-label) { white-space: normal; font-size: .875rem; line-height: 1.45; }
</style>
