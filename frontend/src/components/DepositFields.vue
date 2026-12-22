<template>
  <section class="deposit-fields mb-4">
    <v-switch
      v-model="form.enabled"
      color="primary"
      density="compact"
      hide-details
      :label="t('deposit.title')"
    />
    <template v-if="form.enabled">
      <p>{{ t('deposit.fixed') }}</p>
      <v-text-field
        v-model="form.amount"
        density="compact"
        :error-messages="form.amount && !(inputCents(form.amount) > 0) ? t('deposit.invalid') : []"
        hide-details="auto"
        inputmode="decimal"
        :label="t('deposit.amount')"
        maxlength="9"
        suffix="€"
        variant="outlined"
      />
      <v-textarea
        v-model="form.terms"
        auto-grow
        density="compact"
        hide-details
        :label="t('deposit.terms')"
        max-rows="5"
        maxlength="2000"
        rows="2"
        variant="outlined"
      />
    </template>
    <v-divider />
    <v-text-field
      v-model="form.deductible"
      density="compact"
      :error-messages="form.deductible?.trim() && inputCents(form.deductible) == null ? t('deposit.deductibleInvalid') : []"
      :hint="t('deposit.deductibleInfo') + ' ' + t('deposit.deductibleHint')"
      inputmode="decimal"
      :label="t('deposit.deductible')"
      maxlength="9"
      persistent-hint
      suffix="€"
      variant="outlined"
    />
  </section>
</template>
<script setup>
  import { useLocale } from '@/stores/locale'
  import { inputCents } from '@/utils/deposit'

  const form = defineModel({ type: Object, required: true })
  const { t } = useLocale()
</script>
<style scoped>
.deposit-fields { grid-column: 1 / -1; display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; padding: 10px 14px; border-radius: var(--er-radius-md); border: 1px solid var(--er-stroke); background: var(--er-panel-soft); }
.deposit-fields :deep(.v-switch .v-label) { font-weight: 750; white-space: normal; opacity: 1; }
p { color: var(--er-text-muted); font-size: .82rem; margin-top: -8px; }
</style>
