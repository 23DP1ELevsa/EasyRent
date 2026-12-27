<template>
  <v-dialog
    :aria-label="h.title"
    :fullscreen="xs"
    :max-width="returning ? 920 : 780"
    model-value
    :persistent="busy"
    scrollable
    @update:model-value="close"
  >
    <v-card class="handover-dialog">
      <header>
        <div class="row">
          <small>{{ state.number || state.contract }} · v{{ state.version }} · {{ h[state.status] }}</small>
          <v-btn
            :aria-label="t('map.close')"
            :disabled="busy"
            icon="mdi-close"
            size="small"
            variant="text"
            @click="close"
          />
        </div>
        <div class="row">
          <h2>{{ completed ? h.completed : h[steps[step]] }}</h2>
          <b v-if="owner && !completed">{{ step + 1 }} / 7</b>
        </div>
        <v-progress-linear
          v-if="owner && !completed"
          :aria-label="h[steps[step]]"
          color="primary"
          height="5"
          :model-value="(step + 1) / 7 * 100"
          rounded
        />
      </header>
      <v-card-text ref="body" class="handover-body">
        <div class="stack">
          <v-alert v-if="reasonEvent && state.status === 'corrections'" density="compact" type="warning" variant="tonal">
            <b>{{ h.reason }}</b><p>{{ reasonEvent.reason }}</p>
          </v-alert>
          <template v-if="step === 0 || step >= 5">
            <p v-if="step === 5 && editingNow">{{ owner ? h.ready : h.waitingClient }}</p>
            <HandoverSummary
              :client="clientEdit ? null : state.inspection?.client"
              :fields="ownerEdit ? fields : state.inspection?.owner || {}"
              :general="step === 0"
              :state="state"
            />
            <v-text-field
              v-if="step === 0"
              v-model="fields.location"
              :disabled="busy"
              hide-details
              :label="h.location + ' *'"
              maxlength="250"
              variant="outlined"
            />
          </template>
          <div v-if="returning && ownerEdit && !state.actual && (step === 0 || step === 5)" class="stack receipt">
            <b v-if="state.overdue">{{ t('calendar.overdue') }}</b>
            <p>{{ h.receiveHint }}</p>
            <v-btn color="primary" :disabled="busy" prepend-icon="mdi-key-check" @click="receive">{{ h.receive }}</v-btn>
          </div>
          <template v-if="step === 1">
            <div v-if="returning" class="receipt">
              <b>{{ h.before }} · {{ state.handover }}</b>
              <p v-for="name in schema.readings" :key="name">{{ h[name] }} · {{ before[name] ?? h.missing }}</p>
              <p>{{ h.oldDamage }} · {{ before.damage }}</p>
              <p v-if="state.before.client?.damage">{{ t('signing.nomnieks') }} · {{ state.before.client.damage }}</p>
            </div>
            <small v-if="schema.readings.length > 0">{{ h.readings }}</small>
            <div class="numbers">
              <v-text-field
                v-for="name in schema.readings"
                :key="name"
                v-model="fields[name]"
                :disabled="busy"
                hide-details
                inputmode="numeric"
                :label="h[name] + (before?.[name] != null ? ' *' : '')"
                :max="name === 'km' ? 9999999 : 100"
                min="0"
                type="number"
                variant="outlined"
              />
            </div>
            <label v-for="name in schema.conditions" :key="name" class="condition">
              {{ h[name] }} *
              <small v-if="returning">{{ h.before }} · {{ before[name] }}</small>
              <v-textarea
                v-model="fields[name]"
                :aria-label="h[name]"
                auto-grow
                :disabled="busy"
                hide-details
                maxlength="1000"
                rows="2"
                variant="outlined"
              />
            </label>
          </template>
          <template v-if="step === 3">
            <div v-if="returning" class="receipt">
              <b>{{ h.before }}</b>
              <p v-for="key in schema.equipment" :key="key">{{ h[key] }} · {{ key === 'keys' ? before[key] : h[before[key]] }}</p>
              <p v-if="before.extras?.length">{{ h.extras }} · {{ before.extras.join(' · ') }}</p>
            </div>
            <template v-for="item in schema.equipment" :key="item">
              <v-text-field
                v-if="item === 'keys'"
                v-model="fields.keys"
                :disabled="busy"
                hide-details
                inputmode="numeric"
                :label="h.keys + ' *'"
                max="100"
                min="0"
                type="number"
                variant="outlined"
              />
              <div v-else class="row equipment">
                <span>{{ h[item] }} *</span>
                <v-btn-toggle
                  v-model="fields[item]"
                  :aria-label="h[item]"
                  color="primary"
                  :disabled="busy"
                  variant="outlined"
                >
                  <v-btn v-for="value in ['yes', 'no']" :key="value" :value="value">{{ h[value] }}</v-btn>
                </v-btn-toggle>
              </div>
            </template>
            <h3>{{ h.extras }}</h3>
            <div v-if="returning && before.extras?.length" class="d-flex flex-wrap ga-2">
              <v-btn
                v-for="name in before.extras.filter(value => !fields.extras.includes(value))"
                :key="name"
                :disabled="busy || fields.extras.length >= 20"
                prepend-icon="mdi-plus"
                variant="tonal"
                @click="fields.extras.push(name)"
              >{{ name }}</v-btn>
            </div>
            <div v-for="(item, i) in fields.extras" :key="i" class="row">
              <span>{{ item }}</span>
              <v-btn
                :aria-label="h.remove"
                :disabled="busy"
                icon="mdi-delete-outline"
                variant="text"
                @click="fields.extras.splice(i, 1)"
              />
            </div>
            <v-text-field
              v-if="fields.extras.length < 20"
              v-model="extra"
              append-inner-icon="mdi-plus-circle-outline"
              :disabled="busy"
              hide-details
              :label="h.add"
              maxlength="120"
              variant="outlined"
              @click:append-inner="addExtra"
              @keydown.enter.prevent="addExtra"
            />
          </template>
          <template v-if="returning && step === 4">
            <v-textarea
              v-for="key in ['wear', 'excessDirt', 'violation']"
              :key="key"
              v-model="fields[key]"
              auto-grow
              :disabled="busy"
              hide-details
              :label="h[key]"
              maxlength="1000"
              rows="2"
              variant="outlined"
            />
            <h3>{{ h.claim }} · {{ h.optional }}</h3>
            <p>{{ h.separate }}</p>
            <v-text-field
              v-model="fields.claimAmount"
              :disabled="busy"
              hide-details
              inputmode="decimal"
              :label="h.claimAmount"
              maxlength="9"
              variant="outlined"
            />
            <v-select
              v-model="fields.clause"
              clearable
              :disabled="busy"
              hide-details
              :items="Object.entries(state.clauses).map(([id, names]) => ({ value: Number(id), title: names[locale] }))"
              :label="h.clause + ' · ' + state.contract"
              variant="outlined"
            />
            <v-textarea
              v-model="fields.claimReason"
              auto-grow
              :disabled="busy"
              hide-details
              :label="h.claimReason"
              maxlength="1000"
              rows="2"
              variant="outlined"
            />
          </template>
          <template v-if="step === 4 || clientEdit">
            <h3 v-if="clientEdit">{{ t('signing.nomnieks') }}</h3>
            <v-checkbox
              v-if="clientEdit && returning"
              v-model="fields.objection"
              color="primary"
              :disabled="busy"
              hide-details
              :label="h.objection"
            />
            <v-textarea
              v-if="clientEdit"
              v-model="fields.damage"
              auto-grow
              :disabled="busy"
              hide-details
              :label="h.clientDamage"
              maxlength="1000"
              rows="2"
              variant="outlined"
            />
            <v-textarea
              v-model="fields.notes"
              auto-grow
              :disabled="busy"
              hide-details
              :label="h.notes + ' · ' + h.optional"
              maxlength="2000"
              rows="4"
              variant="outlined"
            />
          </template>
          <template v-if="step >= 5 || step === 2">
            <h3 v-if="step !== 2">{{ h.photos }}</h3>
            <div :class="{ 'photo-pair': returning }">
              <section v-if="returning">
                <h3>{{ h.before }}</h3>
                <PhotoPanel
                  :base="'/api/rezervacijas/' + state.booking + '/nodosana'"
                  :change="change"
                  :state="{ ...state, inspection: state.before }"
                />
              </section>
              <section>
                <h3 v-if="returning">{{ h.after }}</h3>
                <PhotoPanel
                  :base="base"
                  :busy="busy"
                  :change="change"
                  :editable="step === 2 || clientEdit"
                  :state="state"
                />
              </section>
            </div>
          </template>
          <template v-if="step === 5 && editingNow">
            <v-checkbox
              v-if="state.early"
              v-model="early"
              color="primary"
              :disabled="busy"
              hide-details
              :label="h.early"
            />
            <small v-if="returning && !state.actual">{{ h.receiveFirst }}</small>
            <v-btn
              class="send-report"
              color="primary"
              :disabled="busy || (state.early && !early) || (returning && !state.actual)"
              prepend-icon="mdi-check-circle-outline"
              @click="send"
            >{{ owner ? h.submit : h.approve }}</v-btn>
          </template>
          <template v-if="step === 6">
            <b v-if="completed" class="text-success">{{ h.completed }} · {{ actTime(state.signedAt || state.actual) }}</b>
            <v-btn
              color="primary"
              :loading="downloading"
              prepend-icon="mdi-file-pdf-box"
              variant="tonal"
              @click="download(state.version)"
            >
              {{ t('signing.original') }} · v{{ state.version }}
            </v-btn>
            <DocumentSigning
              :key="state.version"
              ref="signatures"
              :agreement="{ title: h.title, numurs: state.number, versija: state.version }"
              :downloading="downloading"
              :path="base + '/paraksti'"
              @download="download()"
              @review="review"
              @state="updateSigning"
            />
            <div v-if="proof" ref="consent" class="stack consent">
              <ContractPreview :content="proof.document" />
              <div v-for="item in proof.document.photos" :key="item.title">
                <b>{{ item.title }}</b> {{ item.caption }}
                <code>SHA-256 · {{ item.hash }}</code>
              </div>
              <code>SHA-256 · {{ proof.review.sha256 }}</code>
              <v-checkbox v-model="agreed" color="primary" hide-details :label="h.consent" />
              <v-btn color="primary" :disabled="!agreed" @click="choose">{{ t('signing.sign') }}</v-btn>
              <small>{{ t('signing.demo') }}</small>
            </div>
          </template>
          <details v-if="canRevise || clientEdit" class="revision">
            <summary>{{ clientEdit ? h.reject : h.revise }}</summary>
            <div class="stack">
              <p v-if="step === 6">{{ h.revisionWarning }}</p>
              <v-textarea
                v-model="reason"
                hide-details
                :label="h.reason"
                maxlength="1000"
                rows="3"
                variant="outlined"
              />
              <v-btn color="error" :disabled="!reason.trim() || busy" variant="tonal" @click="revise">{{ clientEdit ? h.reject : h.revise }}</v-btn>
            </div>
          </details>
          <details v-if="state.history?.length">
            <summary>{{ h.history }}</summary>
            <div v-for="version in state.versions" :key="version.versija" class="version">
              <v-btn color="primary" :loading="downloading" variant="text" @click="download(version.versija)">
                {{ t('signing.original') }} · v{{ version.versija }}
              </v-btn>
              <code>SHA-256 · {{ version.pdf_sha256 }}</code>
              <p v-for="(attempt, index) in state.previous?.[version.versija]" :key="index">
                DEMO · {{ actTime(attempt.time) }} · {{ t('signing.' + attempt.role) }} · {{ t('signing.' + attempt.status) }}
              </p>
            </div>
            <div v-for="(event, i) in state.history" :key="i" class="event">
              <small>{{ actTime(event.time) }} · v{{ event.version }} · {{ t('signing.' + event.role) }}</small>
              <div>{{ h.activity[event.event] }}</div>
              <p v-if="event.reason">{{ event.reason }}</p>
            </div>
          </details>
        </div>
      </v-card-text>
      <div v-if="error" class="error-row" role="alert">
        {{ h[error] }}
        <v-btn
          v-if="error === 'conflict'"
          color="primary"
          size="small"
          variant="text"
          @click="reload"
        >{{ h.refresh }}</v-btn>
      </div>
      <footer>
        <v-btn
          v-if="ownerEdit && step"
          :aria-label="h.back"
          :disabled="busy"
          icon="mdi-arrow-left"
          variant="text"
          @click="go(step - 1)"
        />
        <v-btn
          v-if="editingNow"
          class="save-draft"
          color="primary"
          :disabled="busy"
          variant="tonal"
          @click="save(true)"
        >{{ h.save }}</v-btn>
        <v-btn
          v-if="ownerEdit && step < 5"
          class="next-step"
          color="primary"
          :loading="busy"
          @click="next"
        >{{ h.next }}</v-btn>
        <v-btn
          v-if="!editingNow && !completed"
          color="primary"
          :loading="busy"
          prepend-icon="mdi-refresh"
          variant="tonal"
          @click="reload"
        >{{ h.refresh }}</v-btn>
        <v-btn v-if="!editingNow" :disabled="busy" variant="text" @click="close">{{ t('map.close') }}</v-btn>
      </footer>
    </v-card>
  </v-dialog>
</template>

<script setup>
  import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
  import { useDisplay } from 'vuetify'
  import { useUnsavedChanges } from '../useUnsavedChanges'
  import { useNotifications } from '@/stores/notifications'
  import ContractPreview from '../ContractPreview.vue'
  import DocumentSigning from '../DocumentSigning.vue'
  import { message, privateFile, read } from './api'
  import HandoverSummary from './HandoverSummary.vue'
  import { useHandoverLocale } from './locale'
  import PhotoPanel from './PhotoPanel.vue'
  import { actTime, returnError } from './return'
  import { editing, firstInvalid, initialFields, steps } from './steps'

  const props = defineProps({ state: { type: Object, required: true }, base: { type: String, required: true } })
  const emit = defineEmits(['change', 'close'])
  const returning = Boolean(props.state.returning)
  const { t, h, locale } = useHandoverLocale(returning)
  const completed = computed(() => props.state.status === 'completed')
  const before = computed(() => props.state.before?.owner)
  const { xs } = useDisplay()
  const { notifySuccess } = useNotifications()
  const owner = props.state.role === 'iznomatajs'
  const schema = computed(() => props.state.schema)
  const editingNow = computed(() => editing(props.state))
  const ownerEdit = computed(() => editingNow.value && owner)
  const clientEdit = computed(() => editingNow.value && !owner)
  const canRevise = computed(() => props.state.available && (props.state.status === 'signing' || (owner && props.state.status === 'review')))
  const reasonEvent = computed(() => props.state.history?.find(event => event.reason))
  const fields = ref(initialFields(props.state))
  const extra = ref('')
  const reason = ref('')
  const early = ref(false)
  const step = ref(startStep())
  const busy = ref(false)
  const error = ref('')
  const body = ref(null)
  const consent = ref(null)
  const agreed = ref(false)
  const proof = ref(null)
  const signatures = ref(null)
  const downloading = ref(false)
  const lifetime = new AbortController()
  const dirty = computed(() => editingNow.value && (extra.value?.trim() || JSON.stringify(initialFields(props.state)) !== JSON.stringify(fields.value)))

  function startStep () {
    return ownerEdit.value ? 0 : (['completed', 'signing'].includes(props.state.status) ? 6 : 5)
  }

  function go (index) {
    step.value = index
    error.value = ''
    nextTick(() => body.value?.$el.scrollTo(0, 0))
  }

  watch(() => props.state.status, (status, before) => {
    if (before === 'waiting' && status === 'draft') return
    fields.value = initialFields(props.state)
    proof.value = null
    early.value = false
    reason.value = ''
    go(startStep())
  })

  function addExtra () {
    const value = extra.value?.trim()
    if (!value) return
    if (!fields.value.extras.includes(value)) fields.value.extras.push(value)
    extra.value = ''
  }

  const confirmDiscard = useUnsavedChanges(() => Boolean(dirty.value || reason.value))

  async function close () {
    if (!busy.value && await confirmDiscard()) emit('close')
  }

  async function request (operation) {
    if (busy.value) return false
    busy.value = true
    error.value = ''
    try {
      await operation(lifetime.signal)
      await nextTick()
      return true
    } catch (error_) {
      error.value = message(error_)
      return false
    } finally {
      busy.value = false
    }
  }

  async function reload () {
    if (busy.value || !await confirmDiscard()) return
    return request(async signal => {
      const result = await read(props.base, { signal })
      if (!result.schema) return emit('close')
      emit('change', result)
      fields.value = initialFields(result)
      proof.value = null
      early.value = false
      extra.value = ''
      reason.value = ''
    })
  }

  function change (action, data, onUploadProgress) {
    return request(async signal => {
      const options = { method: 'POST', singleAttempt: true, signal, onUploadProgress }
      const revision = props.state.revision
      if (data instanceof FormData) {
        data.set('revision', revision)
        data.set('action', action)
        options.body = data
      } else {
        options.headers = { 'Content-Type': 'application/json' }
        options.body = JSON.stringify({ action, revision, ...data })
      }
      const result = await read(props.base, options)
      if (!result.schema) return emit('close')
      emit('change', result)
      if (action === 'save') fields.value = initialFields(result)
    })
  }

  async function receive () {
    if (window.confirm(h.value.receiveHint)) await change('receive', {})
  }

  function payload () {
    const data = { ...fields.value }
    if (returning && data.claimAmount) data.claimAmount = data.claimAmount.trim().replace(',', '.')
    return data
  }

  async function save (announce) {
    if (owner) addExtra()
    const ok = await change('save', { fields: payload() })
    if (ok && announce) notifySuccess(h.value.saved)
    return ok
  }

  async function next () {
    const target = step.value + 1
    if (!dirty.value || await save(false)) go(target)
  }

  async function send () {
    if (owner) {
      const issue = returning && returnError(before.value, fields.value, schema.value)
      if (issue) {
        go(issue[0])
        error.value = issue[1]
        return
      }
      const index = firstInvalid(schema.value, fields.value)
      if (index >= 0) {
        go(index)
        error.value = 'invalid'
        return
      }
    }
    await change(owner ? 'submit' : 'approve', { fields: payload(), ...(returning ? {} : { early: early.value }) })
  }

  async function revise () {
    if (clientEdit.value && dirty.value && !await save(false)) return
    await change(clientEdit.value ? 'reject' : 'revise', { reason: reason.value })
  }

  function updateSigning (value) {
    if (value.status === 'completed' && !completed.value) reload()
    if (!value.can_sign || value.session) proof.value = null
  }

  function review () {
    request(async signal => {
      const result = await read(props.base + '/review', { signal })
      if (!result.review || result.version !== props.state.version) throw new Error('integrity')
      proof.value = result
      agreed.value = false
      await nextTick()
      consent.value?.scrollIntoView({ block: 'start' })
    })
  }

  function choose () {
    if (!agreed.value || !proof.value) return
    signatures.value.choose(proof.value.review)
    proof.value = null
  }

  async function download (version) {
    if (downloading.value) return
    downloading.value = true
    try {
      const path = version ? '/versions/' + version + '/pdf' : '/paraksti/pdf'
      const hash = version && props.state.versions.find(v => v.versija === version)?.pdf_sha256
      const url = await privateFile(props.base + path, 'application/pdf', hash, lifetime.signal)
      const link = document.createElement('a')
      link.href = url
      link.download = props.state.number + (version ? '-v' + version : '-demo') + '-lv.pdf'
      link.click()
      setTimeout(() => URL.revokeObjectURL(url), 30_000)
    } catch (error_) {
      error.value = message(error_)
    } finally {
      downloading.value = false
    }
  }

  onBeforeUnmount(() => lifetime.abort())
</script>

<style scoped>
.handover-dialog { color:var(--er-text); background:var(--er-surface); overflow-wrap:anywhere; }
header, footer, .error-row { padding:12px clamp(14px,4vw,28px); }
header { padding-top:max(8px,env(safe-area-inset-top)); border-bottom:1px solid var(--er-stroke); }
header .row:first-child { flex-wrap:nowrap; }
header b, summary, h3 { color:var(--er-primary-strong); }
h2 { font-size:clamp(1.04rem,3vw,1.35rem); flex:1; line-height:1.3; }
h3 { font-size:1rem; }
header .v-progress-linear { margin-top:12px; }
small, code { color:var(--er-text-muted); display:block; font-size:.8rem; }
.row, footer { display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap; }
.handover-dialog .handover-body { padding:20px clamp(14px,4vw,28px); }
.stack { display:grid; grid-template-columns:minmax(0,1fr); gap:16px; }
.receipt { background:var(--er-primary-soft); padding:16px; border-radius:var(--er-radius-md); font-size:.92rem; }
.photo-pair { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,310px),1fr)); gap:16px; }
.photo-pair h3 { margin-bottom:8px; }
.numbers { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,190px),1fr)); gap:14px; }
.equipment, .event, .version { border-bottom:1px solid var(--er-stroke); padding-bottom:8px; }
.condition { display:grid; gap:6px; font-size:.87rem; font-weight:600; }
.event { padding-top:8px; font-size:.86rem; }
summary { font-size:.9rem; font-weight:600; cursor:pointer; padding:10px 0; }
.revision summary, .error-row { color:rgb(var(--v-theme-error)); }
.error-row { font-size:.86rem; }
footer { justify-content:center; flex-wrap:nowrap; border-top:1px solid var(--er-stroke); padding-bottom:max(12px,env(safe-area-inset-bottom)); }
.handover-dialog :deep(.v-btn:not(.v-btn--icon)) { max-width:100%; min-width:0; height:auto; min-height:42px; padding:9px 12px; }
.handover-dialog :deep(.v-btn__content) { white-space:normal; line-height:1.25; }
.handover-dialog :deep(.v-label) { opacity:1; font-size:.9rem; }
.handover-dialog :deep(.v-field-label--floating) { font-size:.78rem; }
.handover-dialog :deep(.v-btn-toggle .v-btn) { min-width:60px; }
.handover-dialog :deep(.contract p) { white-space:pre-line; }
.consent { border-top:1px solid var(--er-stroke); padding:12px 0; }
@media (max-width:380px) {
  footer { gap:4px; padding-inline:8px; }
  footer .v-btn { font-size:.8rem; }
}
</style>
