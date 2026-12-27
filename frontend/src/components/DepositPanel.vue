<template>
  <section class="deposit-panel">
    <div class="top">
      <strong><v-icon icon="mdi-cash-refund" size="19" /> {{ t('deposit.title') }}</strong>
      <v-chip :color="stateColor" size="small" variant="tonal">{{ copy[record.statuss] }}</v-chip>
    </div>
    <p v-if="record.error_code" class="text-error" role="alert">{{ copy[record.error_code] }}</p>
    <div v-if="record.requested_cents" class="claim">
      <strong>{{ copy.requested }} · {{ money(record.requested_cents) }}</strong>
      <p>{{ requestInfo?.reason }}</p>
      <div class="actions">
        <v-btn
          v-for="(file, i) in record.evidence"
          :key="file.id"
          :disabled="busy"
          prepend-icon="mdi-paperclip"
          size="small"
          variant="outlined"
          @click="download(file)"
        >{{ copy.file }} {{ i + 1 }}</v-btn>
      </div>
      <p v-if="dispute?.reason">{{ copy.disputed }} · {{ dispute.reason }}</p>
      <p v-if="decision">{{ copy.resolve }} · {{ decision.reason }}</p>
    </div>
    <p v-if="record.retained_cents">{{ copy.kept }} · {{ money(record.retained_cents) }}</p>
    <p v-if="record.refunded_cents">{{ copy.returned }} · {{ money(record.refunded_cents) }}</p>
    <p v-else-if="record.statuss === 'refunding'">{{ copy.toReturn }} · {{ money(record.amount_cents - record.retained_cents) }}</p>
    <details class="timeline">
      <summary>{{ copy.history }}</summary>
      <ol>
        <li v-for="item in record.history" :key="item.id">
          <small>{{ formatDateTime(item.created_at) }} · {{ copy[item.role] }}</small>
          <div>{{ copy[activity[item.event] || item.event] }} <b v-if="item.amount_cents != null">· {{ money(item.amount_cents) }}</b></div>
          <small v-if="item.stripe_refund_id">{{ item.stripe_refund_id }}</small>
        </li>
      </ol>
    </details>
    <div v-if="!action && actions.length > 0" class="actions">
      <v-btn
        v-for="(name, index) in actions"
        :key="name"
        :color="name === 'accept' ? 'warning' : 'primary'"
        :data-action="name"
        :disabled="busy"
        rounded="pill"
        :variant="index ? 'outlined' : 'tonal'"
        @click="begin(name)"
      >{{ copy[name] }}</v-btn>
    </div>
    <form v-if="action" @submit.prevent="submit">
      <strong>{{ copy[action] }}</strong>
      <p v-if="action === 'complete'">{{ copy.demo }}</p>
      <p v-if="action === 'request'">{{ copy.approval }}</p>
      <p v-if="action === 'resolve'">{{ copy.review }}</p>
      <v-text-field
        v-if="enterAmount"
        v-model="amount"
        :disabled="busy"
        hide-details
        inputmode="decimal"
        :label="copy.deduction"
        maxlength="9"
        suffix="€"
        variant="outlined"
      />
      <v-textarea
        v-if="enterAmount || action === 'dispute'"
        v-model="reason"
        auto-grow
        :disabled="busy"
        hide-details
        :label="action === 'dispute' ? copy.comment : copy.reason"
        max-rows="5"
        maxlength="2000"
        rows="2"
        variant="outlined"
      />
      <v-file-input
        v-if="action === 'request'"
        v-model="files"
        accept="image/jpeg,image/png,image/webp"
        :disabled="busy"
        :hint="copy.files"
        :label="copy.evidence"
        multiple
        persistent-hint
        prepend-icon=""
        prepend-inner-icon="mdi-paperclip"
        variant="outlined"
      />
      <p v-if="invalid" class="text-error">{{ invalid }}</p>
      <div v-else-if="deduction != null && !['complete', 'dispute'].includes(action)" class="preview">
        <span>{{ copy.deduction }} <b>{{ money(deduction) }}</b></span>
        <span>{{ copy.toReturn }} <b>{{ money(record.amount_cents - deduction) }}</b></span>
      </div>
      <div class="actions">
        <v-btn :disabled="busy" type="button" variant="text" @click="cancel">{{ t('map.cancel') }}</v-btn>
        <v-btn color="primary" :disabled="!valid" :loading="busy" type="submit">{{ copy.confirm }}</v-btn>
      </div>
    </form>
    <p v-if="error" class="text-error" role="alert">{{ error }}</p>
  </section>
</template>
<script setup>
  import { computed, ref, watch } from 'vue'
  import { apiFetch } from '@/services/auth'
  import { useUnsavedChanges } from './useUnsavedChanges'
  import { useLocale } from '@/stores/locale'
  import { depositActions, inputCents } from '@/utils/deposit'
  import { actTime as formatDateTime } from './handover/return'

  const props = defineProps({ record: { type: Object, required: true }, role: { type: String, required: true }, returnRequired: Boolean, readOnly: Boolean })
  const emit = defineEmits(['changed'])
  const { t, formatPrice } = useLocale()
  const copy = computed(() => t('deposit'))
  const money = cents => formatPrice(cents / 100)
  const activity = { accept: 'agreed', retry: 'retried' }
  const stateColor = computed(() => {
    if (props.record.statuss === 'refund_failed') return 'error'
    return ['disputed', 'requested', 'retained'].includes(props.record.statuss) ? 'warning' : 'primary'
  })
  const actions = computed(() => props.readOnly ? [] : depositActions(props.record, props.role, props.returnRequired))
  const event = name => computed(() => props.record.history?.find(item => item.event === name))
  const requestInfo = event('requested')
  const dispute = event('disputed')
  const decision = event('resolve')
  const action = ref('')
  const amount = ref('')
  const reason = ref('')
  const files = ref([])
  const busy = ref(false)
  const error = ref('')
  const confirmDiscard = useUnsavedChanges(() => Boolean(action.value && (amount.value || reason.value || files.value.length)), {
    leaves: (to, from) => to.fullPath !== from.fullPath,
  })
  async function cancel () {
    if (!busy.value && await confirmDiscard()) begin('')
  }
  const enterAmount = computed(() => ['request', 'resolve'].includes(action.value))
  const deduction = computed(() => {
    if (enterAmount.value) return inputCents(amount.value)
    return action.value === 'accept' ? props.record.requested_cents : props.record.retained_cents
  })
  const invalid = computed(() => {
    if (!enterAmount.value) return ''
    const limit = action.value === 'resolve' ? props.record.requested_cents : props.record.amount_cents
    if (amount.value && (deduction.value == null || deduction.value > limit || (!deduction.value && action.value === 'request'))) return copy.value.limit
    if (files.value.length > 3 || files.value.some(file => file.size > 1536 * 1024)) return copy.value.files
    return ''
  })
  const valid = computed(() => !invalid.value && (!enterAmount.value || (reason.value.trim().length > 0 && deduction.value != null))
    && (action.value !== 'request' || files.value.length > 0))
  const path = computed(() => '/api/rezervacijas/' + props.record.rezervacija_id + '/deposit')

  watch(() => [props.record.statuss, props.record.rezervacija_id], (next, prev) => {
    if (next[0] !== prev[0] || next[1] !== prev[1]) begin('')
  })
  function begin (name) {
    error.value = ''
    action.value = name
    files.value = []
    reason.value = ''
    amount.value = ''
  }
  async function submit () {
    if (!valid.value || busy.value || !actions.value.includes(action.value)) return
    const base = props.role === 'admin' ? '/api/admin/deposits/' + props.record.rezervacija_id : path.value
    const body = new FormData()
    if (enterAmount.value) body.append('amount', amount.value.trim().replace(',', '.'))
    if (reason.value.trim()) body.append('reason', reason.value.trim())
    for (const file of files.value) body.append('evidence[]', file)
    busy.value = true
    error.value = ''
    try {
      const response = await apiFetch(base + '/' + action.value, { method: 'POST', body })
      const data = await response.json()
      if (response.ok) {
        begin('')
        emit('changed', data)
      } else {
        error.value = response.status < 500 && data.message ? data.message : copy.value.error
        if (response.status === 409) emit('changed')
      }
    } catch {
      error.value = copy.value.error
    } finally {
      busy.value = false
    }
  }
  async function download (file) {
    busy.value = true
    error.value = ''
    try {
      const response = await apiFetch(path.value + '/evidence/' + file.id, { cache: 'no-store' })
      if (!response.ok) throw new Error(copy.value.error)
      const link = document.createElement('a')
      const url = URL.createObjectURL(await response.blob())
      link.href = url
      link.download = 'EasyRent-' + file.id + '.' + file.mime_type.split('/')[1]
      link.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch {
      error.value = copy.value.error
    } finally {
      busy.value = false
    }
  }
</script>
<style scoped>
.deposit-panel, form, .claim, .preview { display: grid; grid-template-columns: minmax(0, 1fr); gap: 10px; }
.deposit-panel { min-width: 0; padding: 14px; border: 1px solid var(--er-stroke); border-radius: var(--er-radius-md); background: var(--er-panel-soft); font-size: .88rem; line-height: 1.5; overflow-wrap: anywhere; }
.top, .actions, .preview span { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.top, .preview span { justify-content: space-between; }
.deposit-panel .v-chip { height: auto; min-height: 28px; padding-block: 4px; white-space: normal; font-weight: 750; }
form { gap: 16px; }
form, .claim { padding-top: 12px; border-top: 1px solid var(--er-stroke); }
p { white-space: pre-line; }
small, p { color: var(--er-text-muted); }
summary { cursor: pointer; font-weight: 700; padding-block: 6px; }
ol { list-style: none; padding: 0 0 0 8px; }
li { border-inline-start: 2px solid var(--er-stroke-strong); padding: 4px 12px; }
.deposit-panel .v-btn { max-width: 100%; min-height: 42px; height: auto; padding-block: 8px; }
.deposit-panel :deep(.v-btn__content) { white-space: normal; }
.deposit-panel :deep(.v-messages__message) { line-height: 1.4; }
</style>
