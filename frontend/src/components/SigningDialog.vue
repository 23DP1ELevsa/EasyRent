<template>
  <v-dialog
    :aria-label="t('signing.sign')"
    max-width="460"
    model-value
    :persistent="busy"
    scrollable
    @update:model-value="emit('close')"
  >
    <v-card class="sign-dialog">
      <v-card-text>
        <div class="heading">
          <strong>DEMO · {{ t('identity.mode') }}<template v-if="session"> · {{ smart ? 'Smart-ID' : 'eID' }}</template></strong>
          <v-btn
            :aria-label="t('map.close')"
            :disabled="busy"
            icon="mdi-close"
            size="small"
            variant="text"
            @click="emit('close')"
          />
        </div>
        <h2>{{ agreement.title || t('documents.contract') }}</h2>
        <p>{{ agreement.numurs }} · v{{ agreement.versija }} · LV</p>
        <details>
          <summary>SHA-256</summary>
          <code>{{ sha256 }}</code>
        </details>
        <p class="notice">{{ t('signing.demo') }}</p>
        <template v-if="!session">
          <b>{{ t('signing.choose') }}</b>
          <div class="choices">
            <v-btn
              class="smart-id"
              color="primary"
              :disabled="busy"
              prepend-icon="mdi-cellphone"
              @click="emit('start', 'smart_id')"
            >Smart-ID</v-btn>
            <v-btn
              class="eid"
              color="primary"
              :disabled="busy"
              prepend-icon="mdi-card-account-details-outline"
              variant="outlined"
              @click="emit('start', 'eid')"
            >eID</v-btn>
          </div>
          <v-btn :disabled="busy" variant="text" @click="emit('close')">{{ t('identity.cancel') }}</v-btn>
        </template>
        <template v-else>
          <p>{{ t(smart ? 'identity.smart_id' : 'identity.eid') }}</p>
          <div class="challenge">
            <span v-if="smart">{{ t('identity.code') }}</span>
            <span v-else-if="session.step === 'ready'"><v-icon color="success" icon="mdi-check-circle" /> {{ t('signing.ready') }}</span>
            <strong :class="{ digits: smart }">{{ session.challenge }}</strong>
            <div>{{ t('signing.remaining') }} · <b :class="{ 'text-error': left.seconds < 30 }" role="timer">{{ left.text }}</b></div>
          </div>
          <v-btn
            class="sign-next"
            color="primary"
            :disabled="busy || !left.seconds"
            :loading="busy"
            @click="emit('action', next)"
          >
            {{ t('signing.' + next) }}
          </v-btn>
          <div class="choices">
            <v-btn
              class="sign-reject"
              color="error"
              :disabled="busy || !left.seconds"
              variant="tonal"
              @click="emit('action', 'reject')"
            >
              {{ t('identity.reject') }}
            </v-btn>
            <v-btn class="sign-cancel" :disabled="busy || !left.seconds" variant="outlined" @click="emit('action', 'cancel')">
              {{ t('identity.cancel') }}
            </v-btn>
          </div>
          <v-btn :disabled="busy || !left.seconds" size="small" variant="text" @click="emit('action', 'simulate_error')">
            {{ t('identity.simulate') }}
          </v-btn>
        </template>
      </v-card-text>
    </v-card>
  </v-dialog>
</template>

<script setup>
  import { computed, ref, watch } from 'vue'
  import { useLocale } from '@/stores/locale'
  import { remainingTime } from '@/utils/paymentTime'

  const props = defineProps({
    agreement: { type: Object, required: true },
    session: { type: Object, default: null },
    busy: Boolean,
    sha256: { type: String, required: true },
  })
  const emit = defineEmits(['start', 'action', 'close', 'expired'])
  const { t } = useLocale()
  const smart = computed(() => props.session?.method === 'smart_id')
  const next = computed(() => ({ insert: 'connect', connected: 'check', ready: 'confirm' })[props.session?.step])
  const left = ref(remainingTime(0))

  watch(() => props.session, (session, _, cleanup) => {
    if (!session) return
    const deadline = session.deadline
    left.value = remainingTime(deadline)
    const timer = setInterval(() => {
      left.value = remainingTime(deadline)
      if (!left.value.seconds && !props.busy) {
        clearInterval(timer)
        emit('expired')
      }
    }, 250)
    cleanup(() => clearInterval(timer))
  }, { immediate: true })
</script>

<style scoped>
.sign-dialog .v-card-text { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; font-size: .9rem; color: var(--er-text); overflow-wrap: anywhere; padding: clamp(14px, 4vw, 24px); }
.heading, .choices { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.heading, summary { color: var(--er-primary-strong); }
h2 { font-size: 1.2rem; line-height: 1.25; }
summary { cursor: pointer; }
p, details { color: var(--er-text-muted); }
.notice { padding-inline-start: 10px; border-inline-start: 3px solid rgb(var(--v-theme-warning)); font-size: .83rem; }
.choices { flex-wrap: wrap; }
.choices .v-btn { flex: 1 1 auto; }
.sign-dialog .v-btn:not(.v-btn--icon) { min-height: 40px; height: auto; padding: 10px; }
.sign-dialog :deep(.v-btn__content) { white-space: normal; }
.challenge { background: var(--er-bg-soft); text-align: center; padding: 12px; border-radius: var(--er-radius-md); font-variant-numeric: tabular-nums; }
.challenge strong { display: block; font-size: 1.15rem; margin-block: 4px; }
.challenge .digits { font-size: 2rem; letter-spacing: .2em; }
@media (max-height: 700px), (max-width: 380px) {
  .sign-dialog.v-card > .v-card-text { font-size: .86rem; line-height: 1.35; gap: 7px; padding: 12px 14px; }
  h2 { font-size: 1.02rem; }
  .challenge { padding: 7px; }
  .challenge .digits { font-size: 1.7rem; margin-block: 0; }
  .sign-dialog .v-btn:not(.v-btn--icon) { padding: 8px; }
}
</style>
