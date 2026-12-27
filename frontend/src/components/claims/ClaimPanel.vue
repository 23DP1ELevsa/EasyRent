<template>
  <section ref="panel" class="case">
    <header>
      <div>
        <h3><v-icon :icon="cancellation ? 'mdi-calendar-remove-outline' : 'mdi-scale-balance'" size="20" /> {{ summary ? c[summary.kind] : cancellation ? c.cancellation : c.title }}</h3>
        <p v-if="summary">{{ c[claimStatus(current, summary)] }} · <b>{{ money(summary.amount_cents) }}</b></p>
        <p v-if="summary?.priority_at" class="text-warning">{{ c.cancel_priority }}</p>
        <p v-if="role === 'provider' && cancellation && summary?.statuss === 'waiting'">{{ c.respondPrompt }}</p>
        <p v-if="current.cancelled_at && cancellation" role="status">
          {{ t('payment.refund') }} · {{ refundState }}
        </p>
      </div>
      <v-btn v-if="!admin" color="primary" variant="tonal" @click="toggle()">
        {{ open ? t('map.close') : buttonTitle }}
      </v-btn>
      <v-btn v-if="!open && !summary && cancellation && canReport && role === 'provider'" variant="outlined" @click="toggle('no_show')">{{ c.report }}</v-btn>
      <v-btn
        v-if="open"
        :aria-label="c.refresh"
        :disabled="busy"
        icon="mdi-refresh"
        size="small"
        variant="text"
        @click="load"
      />
    </header>
    <template v-if="open">
      <v-progress-linear v-if="busy" color="primary" indeterminate />
      <template v-if="state">
        <div v-if="admin" class="info">
          <p v-for="person in people" :key="person?.persona_id">
            {{ person?.vards }} {{ person?.uzvards }} · {{ person?.epasts }}
          </p>
          <b>{{ vehicle?.marka }} {{ vehicle?.modelis }}</b>
          <p>{{ actTime(record.sakuma_laiks) }} – {{ actTime(record.beigu_laiks) }}</p>
          <p v-if="record.faktiskais_sakums">{{ h.started }} · {{ actTime(record.faktiskais_sakums) }}</p>
          <p v-if="record.returned_at">{{ h.actual }} · {{ actTime(record.returned_at) }}</p>
          <p v-if="record.return_signed_at">{{ h.signedAt }} · {{ actTime(record.return_signed_at) }}</p>
          <p v-for="payment in record.maksajumi" :key="payment.maksajums_id">
            {{ payment.rekins }} · {{ t(payment.is_test == null ? 'payment.legacy' : payment.is_test ? 'payment.testMode' : 'admin.live') }} · {{ formatPrice(payment.summa) }} · {{ payment.stripe_status }}
            <template v-if="payment.refund_status"> · {{ refundLabel(payment.refund_status) }}</template>
          </p>
          <DepositSummary v-if="record.pricing_snapshot" :pricing="record.pricing_snapshot" total />
          <DepositPanel v-if="record.deposit" read-only :record="record.deposit" role="admin" />
        </div>
        <p v-if="!admin && record.pricing_snapshot?.deductible_terms">{{ record.pricing_snapshot.deductible_terms[locale] }}</p>
        <div v-if="claim && !cancellation" class="amounts">
          <div v-for="item in amounts" :key="item.key">
            <small>{{ c[item.key] }}</small>
            <strong>{{ money(item.value) }}</strong>
          </div>
        </div>
        <p v-if="claim?.awarded_cents === 0 && claim.amount_cents > 0" class="text-medium-emphasis">{{ c.rejected }}</p>
        <v-alert v-if="claim?.error_code" density="compact" type="warning" variant="tonal">{{ t('deposit.' + claim.error_code) }}</v-alert>
        <p v-if="claim?.categories">{{ claim.categories.map(key => c[key]).join(' · ') }}</p>
        <b v-if="claim?.clause">{{ comparison?.contract }} · {{ comparison?.clauses[claim.clause]?.[locale] }}</b>
        <div v-for="entry in statements" :key="entry.id" class="statement">
          <small>{{ t('deposit.' + entry.role) }} · {{ actTime(entry.created_at) }}</small>
          <b>{{ eventName(entry) }}</b>
          <p v-if="entry.details.reason">{{ entry.details.reason }}</p>
          <p v-if="entry.details.damage_cents != null">{{ t('deposit.damagePart') }} · {{ money(entry.details.damage_cents) }}</p>
          <p v-if="entry.details.adjustment">{{ c.adjustment }} · {{ entry.details.adjustment }}</p>
          <div v-if="entry.evidence.length > 0" class="buttons">
            <v-btn
              v-for="(file, index) in entry.evidence"
              :key="file.id"
              prepend-icon="mdi-paperclip"
              size="small"
              variant="tonal"
              @click="download('/claim/evidence/' + file.id, file.mime_type)"
            >{{ t('deposit.file') }} {{ index + 1 }}</v-btn>
          </div>
        </div>
        <div class="buttons">
          <v-btn v-if="record.ligums" prepend-icon="mdi-file-pdf-box" variant="outlined" @click="download(state.signed ? '/ligums/paraksti/pdf' : '/ligums/lv/pdf')">
            {{ t('documents.contract') }} · {{ t(state.signed ? 'signing.final' : 'signing.original') }}
          </v-btn>
          <template v-if="comparison">
            <v-btn variant="outlined" @click="download('/nodosana/paraksti/pdf')">{{ c.before }} · PDF</v-btn>
            <v-btn variant="outlined" @click="download('/atdosana/paraksti/pdf')">{{ c.after }} · PDF</v-btn>
          </template>
        </div>
        <template v-if="comparison">
          <details :open="!claim">
            <summary>{{ h.comparison }} · {{ comparison.number }}</summary>
            <ReturnComparison :client="comparison.inspection.client" :fields="comparison.inspection.owner" :state="comparison" />
          </details>
          <details v-for="side in ['before', 'after']" :key="side" @toggle="photos[side] = $event.target.open">
            <summary>{{ h.photos }} · {{ c[side] }} ({{ inspection(side).photos.length }})</summary>
            <PhotoPanel
              v-if="photos[side]"
              :base="base + (side === 'before' ? '/nodosana' : '/atdosana')"
              :state="{ ...comparison, inspection: inspection(side) }"
            />
          </details>
        </template>
        <details v-if="claim">
          <summary>{{ c.timeline }}</summary>
          <ol>
            <li v-for="(entry, index) in timeline(state)" :key="index">
              <small>{{ actTime(entry.created_at) }} · {{ author(entry.role) }} <template v-if="admin && entry.persona_id">#{{ entry.persona_id }}</template></small>
              <p>
                <template v-if="entry.document">{{ documentName(entry.document) }} v{{ entry.version }} · </template>
                {{ eventName(entry) }}
                <template v-if="entry.amount_cents != null || entry.details?.amount_cents != null"> · {{ money(entry.amount_cents ?? entry.details.amount_cents) }}</template>
                <template v-if="entry.payment && entry.status"> · {{ refundLabel(entry.status) }}</template>
              </p>
              <p v-if="entry.reason">{{ entry.reason }}</p>
            </li>
          </ol>
        </details>
        <template v-if="actions.length > 0">
          <v-alert v-if="!['retry', 'review'].includes(action) && (!cancellation || action === 'no_show' || action === 'request')" density="compact" type="info" variant="tonal">
            {{ noShow ? c.noShowHint : c.noCharge }}
            <p v-if="!admin">{{ c.actionHint }}</p>
          </v-alert>
          <ClaimForm
            ref="claimForm"
            v-if="action"
            :key="action"
            :action="action"
            :busy="busy"
            :state="state"
            :title="actionTitle(action)"
            @cancel="action = ''"
            @submit="submit"
          />
          <div v-else class="buttons">
            <v-btn
              v-for="(name, index) in actions"
              :key="name"
              :color="name === 'dispute' ? 'warning' : 'primary'"
              :data-claim-action="name"
              :disabled="busy"
              :variant="index ? 'outlined' : 'tonal'"
              @click="action = name"
            >{{ actionTitle(name) }}</v-btn>
          </div>
        </template>
      </template>
      <v-alert
        v-if="error"
        density="compact"
        role="alert"
        type="error"
        variant="tonal"
      >
        {{ error }}
        <v-btn :disabled="busy" variant="text" @click="refresh">{{ c.refresh }}</v-btn>
      </v-alert>
    </template>
  </section>
</template>

<script setup>
  import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import DepositPanel from '../DepositPanel.vue'
  import DepositSummary from '../DepositSummary.vue'
  import { privateFile, read } from '../handover/api'
  import { useHandoverLocale } from '../handover/locale'
  import PhotoPanel from '../handover/PhotoPanel.vue'
  import { actTime } from '../handover/return'
  import ReturnComparison from '../handover/ReturnComparison.vue'
  import ClaimForm from './ClaimForm.vue'
  import { actionsFor, claimStatus, timeline } from './claims'

  const props = defineProps({ booking: { type: Object, required: true }, role: { type: String, required: true }, canReport: Boolean, initialOpen: Boolean })
  const emit = defineEmits(['changed'])
  const { h, t, locale } = useHandoverLocale(true)
  const { h: handover } = useHandoverLocale()
  const { formatPrice } = useLocale()
  const { notifySuccess, notifyError } = useNotifications()
  const c = computed(() => t('claims'))
  const money = value => formatPrice(value / 100)
  const admin = props.role === 'admin'
  const id = props.booking.rezervacija_id
  const base = '/api/rezervacijas/' + id
  const panel = ref(null)
  const open = ref(admin || props.initialOpen)
  const busy = ref(false)
  const error = ref('')
  const state = ref(null)
  const action = ref('')
  const claimForm = ref(null)
  const photos = reactive({ before: false, after: false })
  const claim = computed(() => state.value?.claim)
  const summary = computed(() => claim.value || props.booking.claim)
  const record = computed(() => state.value.booking)
  const current = computed(() => state.value?.booking || props.booking)
  const cancellation = computed(() => summary.value ? summary.value.kind === 'cancellation' : current.value.can_cancel_paid)
  const buttonTitle = computed(() => {
    if (summary.value) return cancellation.value ? c.value.viewCancel : c.value.view
    if (cancellation.value) return props.role === 'provider' ? c.value.cancel_booking : c.value.request_cancel
    return props.booking.return_signed_at ? c.value.create : c.value.report
  })
  const refundState = computed(() => {
    if (summary.value.error_code) return t('deposit.' + summary.value.error_code)
    const status = current.value.maksajumi?.[0]?.refund_status
    return status && (summary.value.stripe_refund_id || status === 'succeeded') ? refundLabel(status) : c.value.awaitingStripe
  })
  const vehicle = computed(() => record.value.transporta_snapshot || record.value.transportlidzeklis)
  const people = computed(() => [record.value.klients?.persona, record.value.transportlidzeklis?.sniedzejs?.persona])
  const comparison = computed(() => state.value.comparison)
  const noShow = computed(() => action.value === 'no_show' || claim.value?.kind === 'no_show' || (!claim.value && !record.value.return_signed_at))
  const inspection = side => side === 'before' ? comparison.value.before : comparison.value.inspection
  const actions = computed(() => actionsFor(props.role, state.value, props.canReport))
  const statements = computed(() => claim.value?.history.filter(entry => entry.role !== 'system' && entry.event !== 'review') || [])
  const amounts = computed(() => [
    { key: 'amount', value: claim.value.amount_cents },
    { key: 'proposed', value: claim.value.proposed_cents },
    { key: 'awarded', value: claim.value.awarded_cents },
    { key: 'totalRefund', value: claim.value.awarded_cents == null ? null : claim.value.refund_cents },
    { key: 'balance', value: claim.value.balance_cents || null },
  ].filter(item => item.value != null))
  const author = role => t((['nomnieks', 'iznomatajs'].includes(role) ? 'signing.' : 'deposit.') + role)
  const documentName = type => ({ nomas_ligums: t('documents.contract'), nodosanas_akts: c.value.before, atdosanas_akts: c.value.after })[type]
  const refundLabel = status => t('payment.' + ({ pending: 'pendingRefund', requires_action: 'pendingRefund', failed: 'refundFailed', canceled: 'refundFailed' }[status] || status))

  function eventName (row) {
    const key = row.event
    if (row.method) return t('signing.' + key) + ' · ' + (row.method === 'eid' ? 'eID' : 'Smart-ID')
    if (row.document) return (row.document === 'nodosanas_akts' ? handover : h).value.activity[key]
    if (row.deposit || row.payment) return t('deposit.' + ({ accept: 'agreed', retry: 'retried' }[key] || key))
    if (key === 'retry') return t('deposit.retried')
    return c.value[{ accept: 'accepted', resolve: 'decision', supplement: 'added', no_show: 'no_show_pending' }[key] || key]
  }
  function actionTitle (name) {
    if (name === 'retry') return t('deposit.retry')
    return c.value[{ request: 'create', partial: 'offer', no_show: 'report', review: 'start' }[name] || name]
  }

  const lifetime = new AbortController()
  onUnmounted(() => lifetime.abort())
  onMounted(() => {
    if (open.value) load().then(() => {
      if (props.initialOpen) panel.value?.scrollIntoView({ block: 'start' })
    })
  })
  watch(() => props.booking.claim?.revision, revision => {
    if (!admin && open.value && !busy.value && revision > (claim.value?.revision ?? 0)) {
      if (action.value) error.value = c.value.stale
      else load()
    }
  })
  async function toggle (initial) {
    if (busy.value || (open.value && claimForm.value && !await claimForm.value.confirmDiscard())) return
    if (busy.value) return
    open.value = !open.value
    if (open.value) load(initial)
    else state.value = null
  }
  async function refresh () {
    if (!claimForm.value || await claimForm.value.confirmDiscard()) await load()
  }

  async function load (initial) {
    if (busy.value) return
    state.value = null
    error.value = ''
    busy.value = true
    try {
      state.value = await read(base + '/claim', { signal: lifetime.signal })
      action.value = claim.value ? '' : (actions.value.includes(initial) ? initial : actions.value[0])
    } catch {
      error.value = t('deposit.error')
    } finally {
      busy.value = false
    }
  }
  async function submit (body) {
    if (busy.value || !actions.value.includes(action.value)) return
    busy.value = true
    error.value = ''
    const path = admin ? '/api/admin/claims/' + id : base + '/claim'
    try {
      state.value = await read(path + '/' + action.value, { method: 'POST', body, signal: lifetime.signal, singleAttempt: true })
      action.value = ''
      emit('changed', state.value.claim)
      notifySuccess(c.value.saved)
    } catch (error_) {
      if (error_.status === 422) error.value = (await error_.json().catch(() => null))?.message
      if (!error.value) error.value = error_.status === 409 ? c.value.stale : t('deposit.error')
    } finally {
      busy.value = false
    }
  }
  async function download (path, mime = 'application/pdf') {
    try {
      const url = await privateFile(base + path, mime, null, lifetime.signal)
      const link = document.createElement('a')
      link.href = url
      link.download = 'EasyRent-' + id + '-' + path.split('/').filter(Boolean).join('-') + '.' + mime.split('/')[1]
      link.click()
      setTimeout(() => URL.revokeObjectURL(url), 30_000)
    } catch {
      notifyError(t('documents.unavailable'))
    }
  }
</script>

<style scoped>
.case { scroll-margin-top: 86px; }
.case, .info, .statement { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; }
.case { margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--er-stroke); color: var(--er-text); font-size: .9rem; line-height: 1.5; overflow-wrap: anywhere; }
header, .buttons { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
header > div { flex: 1 1 190px; }
h3 { font-size: 1rem; }
h3 i, strong { color: var(--er-primary-strong); }
.info, .statement, .amounts div { border-radius: var(--er-radius-md); padding: 12px; background: var(--er-bg-soft); gap: 4px; }
.statement { border-inline-start: 3px solid var(--er-primary-strong); }
p { white-space: pre-line; }
.amounts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(150px, 100%), 1fr)); gap: 8px; }
.amounts div { background: var(--er-primary-soft); }
strong, small { display: block; }
small { color: var(--er-text-muted); }
details { min-width: 0; border-top: 1px solid var(--er-stroke); }
summary { padding: 10px 0; cursor: pointer; font-weight: 700; }
ol { list-style: none; padding-inline-start: 6px; }
li { padding: 5px 12px; border-inline-start: 2px solid var(--er-stroke-strong); }
.case :deep(.v-btn:not(.v-btn--icon)) { max-width: 100%; height: auto; min-height: 40px; padding-block: 9px; }
.case :deep(.v-btn__content) { white-space: normal; }
@media (max-width: 599px) {
  .buttons > *, .case :deep(.choices > *) { flex: 1 1 100%; }
}
</style>
