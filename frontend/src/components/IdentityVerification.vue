<template>
  <section aria-live="polite" class="identity-panel">
    <div class="d-flex align-center ga-2 flex-wrap">
      <v-chip color="primary" prepend-icon="mdi-flask-outline" size="small" variant="tonal">DEMO · {{ copy.mode }}</v-chip>
      <strong v-if="state && !error">{{ copy[state.status] }}</strong>
    </div>
    <p v-if="context && !verified">{{ copy[context] }}</p>
    <p class="notice">{{ copy.notice }}</p>
    <v-alert v-if="error" type="error" variant="tonal">
      {{ copy.unavailable }}
      <v-btn :loading="busy" variant="text" @click="load()">{{ copy.retry }}</v-btn>
    </v-alert>
    <v-progress-linear v-else-if="!state" color="primary" indeterminate />
    <div v-else-if="verified" class="challenge">
      <v-icon color="primary" icon="mdi-account-check-outline" size="40" />
      <strong>{{ methodName(state.method) }} (DEMO)</strong>
      <span>{{ formatDateTime(state.verified_at) }}</span>
      <v-btn v-if="context" color="primary" rounded="pill" @click="emit('back')">
        {{ context === 'booking' ? copy.backBooking : copy.backListing }}
      </v-btn>
    </div>
    <template v-else-if="state.status === 'pending'">
      <div class="challenge">
        <strong>{{ methodName(state.method) }} (DEMO)</strong>
        <template v-if="smart">
          <span>{{ copy.code }}</span>
          <b class="control-code">{{ state.challenge }}</b>
        </template>
        <template v-else>
          <v-icon color="primary" icon="mdi-card-account-details-outline" size="44" />
          <span>{{ connecting ? copy.connecting : copy.card }}</span>
          <b v-if="!connecting">{{ state.challenge }}</b>
        </template>
        <v-progress-linear v-if="connecting" color="primary" indeterminate />
        <span v-else>{{ copy.waiting }} · <span role="timer">{{ countdown }}</span></span>
      </div>
      <p v-if="smart" class="notice">{{ copy.smart_id }}</p>
      <div class="actions">
        <v-btn color="primary" :disabled="busy || connecting || !seconds" rounded="pill" @click="decide('confirm')">DEMO · {{ copy.confirm }}</v-btn>
        <v-btn
          v-if="smart"
          color="error"
          :disabled="busy"
          rounded="pill"
          variant="tonal"
          @click="decide('reject')"
        >DEMO · {{ copy.reject }}</v-btn>
        <v-btn :disabled="busy" variant="text" @click="decide('cancel')">{{ copy.cancel }}</v-btn>
        <v-btn :disabled="busy" variant="text" @click="decide('simulate_error')">{{ copy.simulate }}</v-btn>
      </div>
    </template>
    <template v-else>
      <v-alert v-if="state.failure_reason" type="warning" variant="tonal">{{ copy[state.failure_reason] }}</v-alert>
      <h2>{{ state.status === 'failed' ? copy.retry : copy.choose }}</h2>
      <button
        v-for="[method, icon] in methods"
        :key="method"
        class="identity-method"
        :data-method="method"
        :disabled="busy"
        type="button"
        @click="load('/sessions', { method })"
      >
        <v-avatar color="primary" :icon="icon" size="44" variant="tonal" />
        <span><strong>{{ methodName(method) }} (DEMO)</strong><small>{{ copy[method] }}</small></span>
        <v-icon icon="mdi-chevron-right" />
      </button>
    </template>
  </section>
</template>

<script setup>
  import { computed, onMounted, onUnmounted, ref } from 'vue'
  import { apiFetch, getStoredUser, setAuthSession } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { formatDateTime } from '@/utils/calendar'

  defineProps({ context: { type: String, default: '' } })
  const emit = defineEmits(['back'])
  const { t } = useLocale()
  const copy = computed(() => t('identity'))
  const methods = [['smart_id', 'mdi-cellphone-check'], ['eid', 'mdi-card-account-details-outline']]
  const methodName = method => method === 'smart_id' ? 'Smart-ID' : 'eID'
  const state = ref(null)
  const verified = computed(() => state.value?.status === 'verified')
  const smart = computed(() => state.value?.method === 'smart_id')
  const seconds = ref(0)
  const countdown = computed(() => [Math.floor(seconds.value / 60), seconds.value % 60].map(n => String(n).padStart(2, '0')).join(':'))
  const busy = ref(false)
  const connecting = ref(false)
  const error = ref(false)
  const owner = getStoredUser()?.persona_id
  const controller = new AbortController()
  let timer
  let connection

  function decide (action) {
    load('/sessions/' + state.value.session_id + '/decision', { action })
  }

  function startTimer (session) {
    const deadline = Date.now() + Date.parse(session.expires_at) - Date.parse(session.server_time)
    function tick () {
      seconds.value = Math.max(0, Math.ceil((deadline - Date.now()) / 1000))
      timer = setTimeout(() => seconds.value ? tick() : load(), seconds.value ? 500 : 250)
    }
    tick()
  }

  async function load (path = '', payload) {
    if (busy.value || controller.signal.aborted) return
    busy.value = true
    clearTimeout(timer)
    clearTimeout(connection)
    const base = '/api/profile/identity'
    const options = { signal: controller.signal, cache: 'no-store' }
    try {
      if (getStoredUser()?.persona_id !== owner) throw new Error('Account changed')
      let response = await apiFetch(base + path, payload
        ? {
          ...options, method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload),
        }
        : options)
      if (payload && [404, 409].includes(response.status)) response = await apiFetch(base, options)
      const user = getStoredUser()
      if (response.status === 404 && user && user.persona_id === owner && !controller.signal.aborted) {
        state.value = null
        setAuthSession({ persona: { ...user, identity: null } })
        emit('back')
        return
      }
      if (!response.ok) throw new Error('Identity request failed')
      const data = await response.json()
      const current = getStoredUser()
      if (!current || owner !== current.persona_id || !data.is_demo || controller.signal.aborted) throw new Error('Invalid identity response')
      state.value = data
      error.value = false
      connecting.value = payload?.method === 'eid' && data.status === 'pending'
      if (connecting.value) connection = setTimeout(() => {
        connecting.value = false
      }, 1100)
      if (data.status === 'pending') startTimer(data)
      // Keep session IDs and challenges out of the stored account.
      const { method, status, verified_at, is_demo, expires_at, server_time } = data
      setAuthSession({ persona: { ...current, identity: { method, status, verified_at, is_demo, expires_at, server_time } } })
    } catch {
      if (!controller.signal.aborted) error.value = true
    } finally {
      busy.value = false
    }
  }

  onMounted(() => load())
  onUnmounted(() => {
    controller.abort()
    clearTimeout(timer)
    clearTimeout(connection)
  })
</script>

<style scoped>
.identity-panel { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; overflow-wrap: anywhere; color: var(--er-text); }
.notice, small { color: var(--er-text-muted); font-size: .9rem; }
h2 { font-size: 1.15rem; }
.identity-method { display: grid; grid-template-columns: auto 1fr auto; align-items: center; gap: 12px; text-align: left; padding: 16px; border: 1px solid var(--er-stroke); border-radius: var(--er-radius-md); }
.identity-method:hover, .identity-method:focus-visible { background: var(--er-primary-soft); border-color: var(--er-primary-strong); }
small { display: block; margin-top: 4px; }
.challenge { display: grid; justify-items: center; gap: 10px; text-align: center; background: var(--er-primary-soft); border-radius: var(--er-radius-md); padding: 20px 12px; }
.control-code { color: var(--er-primary-strong); font: 800 2.6rem var(--er-display-font); letter-spacing: .18em; padding-left: .18em; }
.actions { display: flex; flex-wrap: wrap; gap: 6px; }
.actions .v-btn { flex: 1 1 42%; }
.identity-panel .v-btn { max-width: 100%; height: auto; min-height: 44px; padding-block: 8px; }
.identity-panel :deep(.v-btn__content) { white-space: normal; }
@media (max-width: 520px) {
  .identity-method { padding: 12px 8px; gap: 8px; }
  .actions .v-btn { flex-basis: 100%; }
}
</style>
