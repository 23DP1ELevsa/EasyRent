<template>
  <form class="claim-form" @submit.prevent="submit">
    <strong>{{ title }}</strong>
    <v-alert v-if="cancelAction" density="compact" type="warning" variant="tonal">
      <span class="cancel-warning">{{ c[cancelAction] }}</span>
    </v-alert>
    <div v-if="fullRefund" class="estimate">
      <p>{{ t('deposit.rental') }} <b>{{ money(total - deposit) }}</b></p>
      <p>{{ t('deposit.title') }} <b>{{ money(deposit) }}</b></p>
      <p>{{ c.estimated }} <b>{{ money(total) }}</b></p>
    </div>
    <template v-if="action === 'request'">
      <v-select
        v-model="selected"
        chips
        closable-chips
        hide-details
        :items="categories.map(value => ({ value, title: c[value] }))"
        :label="c.category"
        multiple
        variant="outlined"
      />
      <v-select
        v-model="clause"
        hide-details
        :items="Object.entries(state.comparison.clauses).map(([key, text]) => ({ value: Number(key), title: text[locale] }))"
        :label="c.clause"
        variant="outlined"
      />
    </template>
    <v-text-field
      v-if="mixed"
      v-model="damageAmount"
      :error-messages="damageAmount && invalidDamage ? t('deposit.damageLimit') : ''"
      hide-details="auto"
      inputmode="decimal"
      :label="t('deposit.damagePart')"
      maxlength="9"
      suffix="EUR"
      variant="outlined"
    />
    <div v-if="action === 'resolve'" class="choices">
      <v-btn size="small" variant="tonal" @click="setAmount(limit)">{{ c.full }}</v-btn>
      <v-btn size="small" variant="tonal" @click="setAmount(0)">{{ c.reject }}</v-btn>
      <v-btn v-if="state.claim.proposed_cents" size="small" variant="tonal" @click="setAmount(state.claim.proposed_cents)">{{ c.proposed }}</v-btn>
    </div>
    <v-text-field
      v-if="needsAmount"
      v-model="amount"
      :error-messages="amountError"
      hide-details="auto"
      inputmode="decimal"
      :label="action === 'partial' ? c.proposed : (action === 'resolve' ? c.awarded : c.amount)"
      maxlength="9"
      suffix="EUR"
      variant="outlined"
    />
    <v-textarea
      v-if="adjusted"
      v-model="adjustment"
      auto-grow
      hide-details
      :label="c.adjustment + ' *'"
      maxlength="2000"
      rows="2"
      variant="outlined"
    />
    <v-textarea
      v-if="needsText"
      v-model="reason"
      auto-grow
      hide-details
      :label="action === 'accept' ? t('deposit.comment') : (cancelAction ? c.reason : c.explain) + ' *'"
      maxlength="2000"
      rows="3"
      variant="outlined"
    />
    <label v-if="needsText && !cancelAction && action !== 'resolve'" class="attachment">
      <span>{{ t('deposit.evidence') }} · {{ c.optional }}</span>
      <v-file-input
        v-model="files"
        accept="image/jpeg,image/png,image/webp"
        :aria-label="t('deposit.evidence')"
        :error-messages="fileError ? c.files : ''"
        :hint="c.files"
        multiple
        persistent-hint
        prepend-icon=""
        prepend-inner-icon="mdi-paperclip"
        variant="outlined"
      />
    </label>
    <div v-if="result" class="estimate">
      <p>{{ noShow ? t('deposit.rental') : t('deposit.title') }} · {{ t('deposit.deduction') }} <b>{{ money(result.retained) }}</b></p>
      <p>{{ c.totalRefund }} <b>{{ money(result.refund) }}</b></p>
      <p v-if="result.balance">{{ c.balance }} <b>{{ money(result.balance) }}</b></p>
    </div>
    <div class="choices">
      <v-btn :disabled="busy" type="button" variant="text" @click="cancel">{{ t('map.cancel') }}</v-btn>
      <v-btn color="primary" :disabled="!valid" :loading="busy" type="submit">{{ t('deposit.confirm') }}</v-btn>
    </div>
  </form>
</template>

<script setup>
  import { computed, ref } from 'vue'
  import { useUnsavedChanges } from '../useUnsavedChanges'
  import { useLocale } from '@/stores/locale'
  import { inputCents } from '@/utils/deposit'
  import { categories, preview } from './claims'

  const props = defineProps({
    action: { type: String, required: true },
    title: { type: String, required: true },
    state: { type: Object, required: true },
    busy: Boolean,
  })
  const emit = defineEmits(['cancel', 'submit'])
  const { t, formatPrice, locale } = useLocale()
  const c = computed(() => t('claims'))
  const money = value => formatPrice(value / 100)
  const initial = props.action === 'request' ? props.state.comparison.inspection.owner : {}
  const selected = ref([])
  const clause = ref(initial.clause)
  const reason = ref(initial.claimReason || '')
  const adjustment = ref('')
  const files = ref([])
  const amount = ref(initial.claimAmount || '')
  const cancelAction = {
    withdraw_cancel: 'withdrawHint',
    request_cancel: 'cancelTerms', cancel_booking: 'cancelWarning', approve_cancel: 'cancelWarning',
    grant_cancel: 'cancelWarning', contest_cancel: 'contestHint', deny_cancel: 'denyHint',
  }[props.action]
  const fullRefund = ['request_cancel', 'cancel_booking', 'approve_cancel', 'grant_cancel'].includes(props.action)
  const total = Math.round(Number(props.state.booking.kopa_summa) * 100)
  const deposit = props.state.booking.pricing_snapshot?.deposit_cents || 0
  const needsText = !['review', 'retry', 'request_cancel', 'withdraw_cancel', 'approve_cancel'].includes(props.action)
  const needsAmount = ['request', 'partial', 'resolve'].includes(props.action)
  const noShow = props.state.claim?.kind === 'no_show' || props.action === 'no_show'
  const limit = props.action === 'no_show' ? props.state.booking.pricing_snapshot.no_show.fee_cents : props.state.claim?.amount_cents
  const cents = computed(() => needsAmount ? inputCents(amount.value) : limit)
  const deductible = props.state.booking.pricing_snapshot?.deductible_cents
  const damageAmount = ref('')
  const confirmDiscard = useUnsavedChanges(() => Boolean(selected.value.length || files.value.length || damageAmount.value
    || adjustment.value || clause.value !== initial.clause || reason.value !== (initial.claimReason || '')
    || amount.value !== (initial.claimAmount || '')), {
    leaves: (to, from) => to.fullPath !== from.fullPath,
  })
  defineExpose({ confirmDiscard })
  async function cancel () {
    if (!props.busy && await confirmDiscard()) emit('cancel')
  }
  const capped = computed(() => deductible != null && selected.value.includes('damage'))
  const mixed = computed(() => capped.value && selected.value.length > 1)
  const invalidDamage = computed(() => {
    if (!capped.value) return false
    const damage = mixed.value ? inputCents(damageAmount.value) : cents.value
    return damage == null || damage <= 0 || damage > deductible || (mixed.value && damage >= cents.value)
  })
  const adjusted = computed(() => initial.claimAmount && inputCents(initial.claimAmount) !== cents.value)
  const fileError = computed(() => files.value.length > 3 || files.value.some(file => file.size > 1536 * 1024))
  const invalidAmount = computed(() => needsAmount && (cents.value == null || invalidDamage.value
    || (props.action !== 'resolve' && cents.value <= 0)
    || (props.action === 'partial' && cents.value >= limit)
    || (props.action === 'resolve' && cents.value > limit)))
  const amountError = computed(() => {
    if (invalidDamage.value && !mixed.value) return t('deposit.damageLimit')
    return amount.value && invalidAmount.value && !invalidDamage.value ? c.value.limit : ''
  })
  const valid = computed(() => !fileError.value && !invalidAmount.value
    && (!needsText || props.action === 'accept' || reason.value.trim())
    && (!adjusted.value || adjustment.value.trim())
    && (props.action !== 'request' || (clause.value && selected.value.length > 0)))
  const result = computed(() => !invalidAmount.value && ['request', 'no_show', 'resolve', 'accept'].includes(props.action)
    ? preview(props.state.booking, noShow, cents.value)
    : null)

  function setAmount (value) {
    amount.value = (value / 100).toFixed(2)
  }

  function submit () {
    if (!valid.value || props.busy) return
    const body = new FormData()
    body.append('revision', props.state.claim?.revision || 0)
    if (needsAmount) body.append('amount', amount.value.trim().replace(',', '.'))
    if (reason.value.trim()) body.append('reason', reason.value.trim())
    if (adjusted.value) body.append('adjustment', adjustment.value.trim())
    if (props.action === 'request') {
      body.append('clause', clause.value)
      if (mixed.value) body.append('damage_amount', damageAmount.value.trim().replace(',', '.'))
      for (const value of selected.value) body.append('categories[]', value)
    }
    for (const file of files.value) body.append('evidence[]', file)
    emit('submit', body)
  }
</script>

<style scoped>
.claim-form { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; border-top: 1px solid var(--er-stroke); padding-top: 16px; }
.choices, .estimate p { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
.estimate { background: var(--er-bg-soft); padding: 14px; border-radius: var(--er-radius-md); }
.estimate p { justify-content: space-between; }
.cancel-warning { color: var(--er-text); }
.attachment { display: grid; grid-template-columns: minmax(0, 1fr); gap: 6px; font-size: .85rem; }
.claim-form :deep(.v-messages__message) { line-height: 1.4; }
</style>
