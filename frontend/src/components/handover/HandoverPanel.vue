<template>
  <div ref="panel" class="handover-panel">
    <div>
      <b><v-icon icon="mdi-clipboard-check-outline" size="20" /> {{ h.handover }}</b>
      <p v-if="error" role="alert">{{ h[error] }}</p>
      <template v-else-if="state">
        <p v-if="state.available || state.number">{{ h[state.status] }}</p>
        <strong v-if="state.actual">{{ returning ? h.received : h.started }} · {{ actTime(state.actual) }}</strong>
        <p v-else-if="returning && state.overdue" class="text-error">{{ t('calendar.overdue') }}</p>
        <p v-else-if="!state.available">{{ state.early ? h.opens.replace('{time}', actTime(state.opens)) : h.unavailable }}</p>
      </template>
    </div>
    <div class="d-flex align-center ga-1">
      <v-btn
        v-if="canOpen"
        class="open-handover"
        color="primary"
        variant="tonal"
        @click="open = true"
      >
        {{ h[label] }}
      </v-btn>
      <v-btn
        :aria-label="h.refresh"
        icon="mdi-refresh"
        :loading="loading"
        size="small"
        variant="text"
        @click="reload"
      />
    </div>
    <HandoverDialog
      v-if="open && canOpen"
      :base="base"
      :state="state"
      @change="state = $event"
      @close="close"
    />
  </div>
</template>

<script setup>
  import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
  import { message, read } from './api'
  import HandoverDialog from './HandoverDialog.vue'
  import { useHandoverLocale } from './locale'
  import { actTime } from './return'

  const props = defineProps({ booking: { type: Object, required: true }, returning: Boolean, initialOpen: Boolean })
  const emit = defineEmits(['handed', 'sync'])
  const { h, t } = useHandoverLocale(props.returning)
  const base = '/api/rezervacijas/' + props.booking.rezervacija_id + (props.returning ? '/atdosana' : '/nodosana')
  const state = ref(null)
  const open = ref(false)
  const panel = ref(null)
  const error = ref('')
  const loading = ref(false)
  const lifetime = new AbortController()
  const canOpen = computed(() => !error.value && !!state.value?.schema)
  const label = computed(() => {
    if (!state.value?.available || state.value.role === 'nomnieks') return 'open'
    if (state.value.status === 'waiting') return 'start'
    return ['draft', 'corrections'].includes(state.value.status) ? 'resume' : 'open'
  })
  watch([state, open], ([value, active]) => {
    if (!value) return
    if (!props.returning && value.status === 'completed') emit('handed')
    if (active) return
    if (props.returning
      ? (Boolean(value.actual) !== Boolean(props.booking.returned_at) || Boolean(value.signedAt) !== Boolean(props.booking.return_signed_at))
      : (value.actual && !props.booking.faktiskais_sakums)) emit('sync')
  })
  let timer

  async function reload () {
    if (open.value || loading.value) return
    loading.value = true
    try {
      const result = await read(base, { signal: lifetime.signal })
      if (open.value) return
      state.value = result
      error.value = ''
    } catch (error_) {
      if (!open.value) error.value = message(error_)
    } finally {
      loading.value = false
    }
  }

  function close () {
    open.value = false
    reload()
  }

  onMounted(() => {
    reload().then(() => {
      if (!props.initialOpen || lifetime.signal.aborted) return
      if (canOpen.value) open.value = true
      else panel.value?.scrollIntoView({ block: 'center' })
    })
    timer = setInterval(() => {
      if (document.hidden || state.value?.status === 'completed' || open.value) return
      const box = panel.value.getBoundingClientRect()
      if (box.height && box.bottom > 0 && box.top < innerHeight) reload()
    }, 30_000)
  })
  onBeforeUnmount(() => {
    clearInterval(timer)
    lifetime.abort()
  })
</script>

<style scoped>
.handover-panel { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; padding-top:16px; margin-top:16px; border-top:1px solid var(--er-stroke); font-size:.9rem; }
p { color:var(--er-text-muted); margin-top:4px; }
strong, i { color:var(--er-primary-strong); }
.handover-panel > div { max-width:100%; min-width:0; }
.open-handover { min-height:42px; height:auto; padding:10px; max-width:calc(100% - 45px); }
.open-handover :deep(.v-btn__content) { white-space:normal; }
</style>
