<template>
  <div class="activity">
    <article v-for="act in acts" :key="act.key">
      <strong>{{ act.copy.title }}</strong>
      <p v-if="act.data">
        {{ act.data.numurs }} · v{{ act.data.versija }} · {{ act.copy[act.data.statuss] }}
      </p>
      <p v-else>—</p>
      <v-btn
        v-if="act.data?.downloadable"
        :loading="busy === act.path"
        prepend-icon="mdi-file-pdf-box"
        size="small"
        variant="tonal"
        @click="download(act)"
      >{{ t('documents.download') }}</v-btn>
      <small v-else-if="act.data?.statuss === 'completed'">{{ label('actAccess') }}</small>
    </article>
    <details @toggle="expanded = $event.target.open">
      <summary>{{ t('claims.timeline') }}</summary>
      <v-progress-linear v-if="loading" color="primary" indeterminate />
      <v-alert v-else-if="error" type="error" variant="tonal">{{ label('error') }}</v-alert>
      <template v-else-if="events">
        <ol>
          <li v-for="(row, index) in events.data" :key="index">
            <time :datetime="row.at">{{ date(row.at) }}</time>
            <span>{{ eventName(row) }}</span>
          </li>
        </ol>
        <v-pagination
          v-if="events.last_page > 1"
          v-model="page"
          density="compact"
          :length="events.last_page"
          :total-visible="4"
        />
      </template>
    </details>
  </div>
</template>

<script setup>
  import { computed, onUnmounted, ref, watch } from 'vue'
  import { privateFile, read } from '@/components/handover/api'
  import { useHandoverLocale } from '@/components/handover/locale'
  import { useNotifications } from '@/stores/notifications'
  import { useAdminFormat } from './format'

  const props = defineProps({ booking: { type: Object, required: true } })
  const { t, h: handover } = useHandoverLocale()
  const { h: returned } = useHandoverLocale(true)
  const { format, date, label } = useAdminFormat()
  const { notifyError } = useNotifications()
  const expanded = ref(false)
  const loading = ref(false)
  const busy = ref('')
  const error = ref(false)
  const page = ref(1)
  const events = ref(null)
  const acts = computed(() => [
    { key: 'handover', data: props.booking.handover, copy: handover.value, path: 'nodosana' },
    { key: 'return', data: props.booking.return, copy: returned.value, path: 'atdosana' },
  ])

  function eventName ({ source, event }) {
    switch (source) {
      case 'booking': { return event === 'created' ? t('claims.recorded') : format(event, 'lifecycle') }
      case 'contract': { return t('documents.contract') + ' · ' + label('created') }
      case 'payment': { return label('payments') + ' · ' + format(event, 'state') }
      case 'refund': { return t('payment.refund') + ' · ' + format(event, 'refund') }
      case 'signing': { return 'DEMO · ' + handover.value.sign + ' · ' + t('signing.' + event) }
      case 'handover': { return t('claims.before') + ' · ' + (handover.value.activity[event] || handover.value[event]) }
      case 'return': { return t('claims.after') + ' · ' + (returned.value.activity[event] || returned.value[event]) }
      case 'deposit': { return t('deposit.title') + ' · ' + t('deposit.' + ({ accept: 'agreed', retry: 'retried' }[event] || event)) }
      default: {
        if (event === 'retry') return t('deposit.retried')
        return t('claims.' + ({ accept: 'accepted', resolve: 'decision', supplement: 'added', no_show: 'no_show_pending' }[event] || event))
      }
    }
  }

  const controller = new AbortController()
  onUnmounted(() => controller.abort())
  async function download (act) {
    if (busy.value) return
    busy.value = act.path
    try {
      const link = document.createElement('a')
      link.href = await privateFile('/api/rezervacijas/' + props.booking.rezervacija_id + '/' + act.path + '/paraksti/pdf', 'application/pdf', null, controller.signal)
      link.download = act.data.numurs + '-lv-demo.pdf'
      link.click()
      setTimeout(() => URL.revokeObjectURL(link.href), 30_000)
    } catch {
      if (!controller.signal.aborted) notifyError(t('documents.unavailable'))
    } finally {
      busy.value = ''
    }
  }

  watch([expanded, page], async ([open, current], _, cleanup) => {
    if (!open) return
    const request = new AbortController()
    cleanup(() => request.abort())
    error.value = false
    loading.value = true
    try {
      const result = await read('/api/admin/bookings/' + props.booking.rezervacija_id + '/history?page=' + current, { signal: request.signal })
      if (!request.signal.aborted) events.value = result
    } catch {
      if (!request.signal.aborted) error.value = true
    } finally {
      if (!request.signal.aborted) loading.value = false
    }
  })
</script>

<style scoped>
.activity { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(230px, 100%), 1fr)); gap: 10px; margin-top: 12px; }
article, details { padding: 14px; border-radius: 12px; border: 1px solid var(--er-stroke); overflow-wrap: anywhere; font-size: .88rem; }
article p, time, small { color: var(--er-text-muted); margin: 5px 0; }
details { grid-column: 1 / -1; }
summary { font-weight: 700; cursor: pointer; }
ol { padding: 0; margin-top: 10px; }
li { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 14px; border-top: 1px solid var(--er-stroke); padding: 6px 0; }
time { font-variant-numeric: tabular-nums; }
</style>
