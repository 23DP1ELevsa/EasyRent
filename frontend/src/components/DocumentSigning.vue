<template>
  <div ref="panel" class="signing">
    <v-alert
      v-if="error"
      density="compact"
      role="alert"
      type="error"
      variant="tonal"
    >
      {{ t(error) }}
      <v-btn variant="text" @click="refresh">{{ t('rental.retry') }}</v-btn>
    </v-alert>
    <v-progress-linear v-else-if="!state" color="primary" indeterminate />
    <template v-else>
      <div aria-live="polite" class="progress-label">
        <v-chip
          v-if="state.is_demo && (state.enabled || state.history.length)"
          color="warning"
          prepend-icon="mdi-flask-outline"
          size="small"
          variant="tonal"
        >DEMO · {{ t('identity.mode') }}</v-chip>
        <strong>{{ t('signing.' + state.status) }}</strong>
        <b>{{ state.count }}/2</b>
      </div>
      <v-progress-linear
        :aria-label="t('signing.' + state.status)"
        :color="state.count === 2 ? 'success' : 'primary'"
        height="5"
        :model-value="state.count * 50"
        rounded
      />
      <div class="signers">
        <div v-for="role in ['nomnieks', 'iznomatajs']" :key="role">
          <b>{{ t('signing.' + role) }}<template v-if="state.role === role"> · {{ t('signing.you') }}</template></b>
          <div v-if="state.signatures[role]">
            <v-icon color="success" icon="mdi-check-circle" size="16" />
            {{ state.signatures[role].name }}
            <div>{{ actTime(state.signatures[role].signed_at) }} · {{ methods[state.signatures[role].method] }}</div>
          </div>
          <span v-else>{{ t('signing.' + state.parties[role]) }}</span>
        </div>
      </div>
      <p v-if="state.status === 'rejected'" role="status">{{ t('signing.rejection') }}</p>
      <p v-if="!state.enabled">{{ t('signing.disabled') }}</p>
      <p v-if="state.name_required">
        {{ t('signing.name') }}
        <RouterLink to="/profile?section=personal">{{ t('dashboard.personal') }}</RouterLink>
      </p>
      <div class="sign-actions">
        <v-btn
          v-if="state.can_sign"
          class="review-sign"
          color="primary"
          prepend-icon="mdi-draw-pen"
          @click="session ? showSession() : emit('review')"
        >
          {{ t(session ? 'signing.resume' : 'signing.review') }}
        </v-btn>
        <v-btn
          v-if="state.final_sha256"
          class="final-pdf"
          color="primary"
          :loading="downloading"
          prepend-icon="mdi-file-pdf-box"
          @click="emit('download')"
        >
          {{ t('signing.final') }}
        </v-btn>
      </div>
      <details>
        <summary>{{ t('signing.history') }}</summary>
        <p v-if="state.history.length === 0">{{ t('signing.empty') }}</p>
        <ol v-else>
          <li v-for="(record, i) in state.history" :key="i">
            <span>{{ actTime(record.time) }} · {{ t('signing.' + record.role) }} · {{ methods[record.method] }}</span>
            <b>{{ t('signing.' + record.status) }}</b>
          </li>
        </ol>
        <p v-if="state.sha256">{{ t('signing.original') }} · SHA-256 <code>{{ state.sha256 }}</code></p>
        <p v-if="state.final_sha256">{{ t('signing.final') }} · SHA-256 <code>{{ state.final_sha256 }}</code></p>
      </details>
    </template>
    <SigningDialog
      v-if="active"
      :agreement="agreement"
      :busy="busy"
      :session="session"
      :sha256="review?.sha256 || state.sha256"
      @action="action => change({ action })"
      @close="close"
      @expired="refresh"
      @start="method => change({ method, consent: true, review: review.token })"
    />
  </div>
</template>

<script setup>
  import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import { paymentDeadline } from '@/utils/paymentTime'
  import { actTime } from './handover/return'
  import SigningDialog from './SigningDialog.vue'

  const props = defineProps({
    agreement: { type: Object, required: true },
    path: { type: String, required: true },
    downloading: Boolean,
  })
  const emit = defineEmits(['review', 'available', 'download', 'state'])
  const { t } = useLocale()
  const { notifySuccess, notifyError, notifyInfo } = useNotifications()
  const methods = { smart_id: 'Smart-ID', eid: 'eID' }
  const panel = ref(null)
  const state = ref(null)
  const busy = ref(false)
  const error = ref('')
  const session = computed(() => state.value?.session)
  const available = computed(() => Boolean(!error.value && state.value?.can_sign && !session.value))
  const active = ref(false)
  const review = ref(null)
  const lifetime = new AbortController()
  let reader
  let interval

  watch(available, value => emit('available', value))

  function showSession () {
    active.value = true
  }

  function choose (proof) {
    if (!available.value || !proof?.token) return
    review.value = proof
    showSession()
  }
  defineExpose({ choose })

  function close () {
    active.value = false
    review.value = null
  }

  function update (next) {
    const ended = session.value && session.value.id !== next.session?.id
    if (next.session) next.session.deadline = paymentDeadline(next.session)
    state.value = next
    emit('state', next)
    error.value = ''
    if (!active.value) return
    if (!next.enabled) {
      close()
      return
    }
    if (ended || (!next.can_sign && !next.session)) {
      close()
      const result = next.status === 'completed' ? 'completed' : next.parties[next.role]
      if (['signed', 'completed'].includes(result)) notifySuccess(t('signing.' + result))
      else if (result === 'failed') notifyError(t('signing.failed'))
      else notifyInfo(t('signing.' + result))
    } else if (next.session) {
      review.value = null
    }
  }

  async function refresh () {
    if (busy.value || reader) return
    const request = new AbortController()
    reader = request
    let response
    try {
      response = await apiFetch(props.path, { cache: 'no-store', signal: request.signal })
      if (!response.ok) throw new Error('Signing status unavailable')
      const next = await response.json()
      if (!request.signal.aborted) update(next)
    } catch {
      if (!request.signal.aborted) {
        close()
        error.value = response?.status === 409 ? 'documents.integrity' : 'signing.unavailable'
      }
    } finally {
      if (reader === request) reader = null
    }
  }

  async function change (payload) {
    if (busy.value) return
    busy.value = true
    reader?.abort()
    reader = null
    let failed = false
    try {
      const suffix = session.value ? '/' + session.value.id : ''
      const response = await apiFetch(props.path + '/sessions' + suffix, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload), signal: lifetime.signal, singleAttempt: true,
      })
      if (!response.ok) throw new Error('Signing request failed')
      const next = await response.json()
      if (!lifetime.signal.aborted) update(next)
    } catch {
      if (!lifetime.signal.aborted) {
        close()
        failed = true
        notifyError(t('signing.changed'))
      }
    } finally {
      busy.value = false
    }
    if (failed) await refresh()
  }

  function poll () {
    if (document.hidden || state.value?.status === 'completed' || !state.value?.enabled) return
    const box = panel.value.getBoundingClientRect()
    if (active.value || (box.height && box.bottom > 0 && box.top < window.innerHeight)) refresh()
  }

  onMounted(() => {
    refresh()
    interval = setInterval(poll, 25_000)
    window.addEventListener('focus', poll)
  })
  onBeforeUnmount(() => {
    reader?.abort()
    lifetime.abort()
    clearInterval(interval)
    window.removeEventListener('focus', poll)
  })
</script>

<style scoped>
.signing { display: grid; grid-template-columns: minmax(0, 1fr); gap: 10px; padding-top: 14px; margin-top: 14px; border-top: 1px solid var(--er-stroke); font-size: .86rem; }
.progress-label, li, .sign-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; }
.progress-label, li { justify-content: space-between; }
.progress-label b, summary, a { color: var(--er-primary-strong); }
.signers { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr)); gap: 8px; }
.signers > div { background: var(--er-bg-soft); padding: 10px 12px; border-radius: var(--er-radius-md); }
.signers b, code { display: block; }
.signers span, .signers div div div, li span, p { color: var(--er-text-muted); }
.sign-actions .v-btn { max-width: 100%; min-height: 40px; height: auto; padding: 10px 12px; }
.sign-actions :deep(.v-btn__content) { white-space: normal; }
summary { cursor: pointer; font-weight: 600; }
li, details p { margin-top: 6px; border-top: 1px solid var(--er-stroke); padding-top: 6px; font-size: .8rem; }
ol { max-height: 200px; overflow: auto; }
</style>
