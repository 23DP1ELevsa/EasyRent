<template>
  <section class="selection">
    <h3>{{ title }}</h3>
    <div v-if="day">
      <div :aria-label="t('calendar.slots')" class="track">
        <span v-for="[a,b] in day.free" :key="a" :style="bar(a,b)" />
        <i v-if="start && end && end > start" :style="bar(+start,+end)" />
      </div>
      <div class="ticks"><span v-for="tick in ticks" :key="tick" :style="{ left: percent(tick) }">{{ tick === day.end ? '24' : clock(tick).slice(0,2) }}</span></div>
      <div class="d-flex flex-wrap ga-2 align-center">
        <b>{{ t(day.free.length > 0 ? 'calendar.slots' : 'calendar.busy') }}</b>
        <v-btn
          v-for="[a,b] in day.free"
          :key="a"
          class="slot"
          color="primary"
          rounded="pill"
          size="small"
          :variant="+start === a && +end === b ? 'flat' : 'tonal'"
          @click="choose(a,b)"
        >{{ clock(a) }} – {{ b === day.end ? '24:00' : clock(b) }}</v-btn>
      </div>
      <small v-if="date === today">{{ t('calendar.lead', { n: lead }) }}</small>
    </div>
    <div class="heading">{{ t('calendar.selected') }}</div>
    <RentalPeriodFields v-model="fields" :min="today" @date="emit('date', $event)" />
    <div aria-live="polite">
      <v-progress-linear v-if="loading" color="primary" indeterminate />
      <p v-else-if="problem || error" class="text-error">{{ problem || error }}</p>
      <div v-else-if="quote" class="preview">
        <b><v-icon icon="mdi-check-circle-outline" size="18" /> {{ t('calendar.free') }} · {{ t('rental.' + quote.unit) }}</b>
        <div>{{ quote.units }} × {{ formatPrice(quote.unit_price) }} · {{ t('map.total') }} <strong>{{ formatPrice(quote.total) }}</strong></div>
        <small v-if="quote.settings?.daily_pricing_type === 'fixed' && quote.unit === 'day'">{{ t('rental.until') }} · {{ format(quote.paid_until) }}</small>
      </div>
    </div>
  </section>
</template>
<script setup>
  import { computed, ref, watch } from 'vue'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { clock, instant, localFields, zone } from '@/utils/calendar'
  import RentalPeriodFields from './RentalPeriodFields.vue'

  const props = defineProps({
    day: Object, date: String, today: String, title: String, lead: Number, vehicleId: Number, revision: Number,
  })
  const fields = defineModel({ type: Array, required: true })
  const emit = defineEmits(['price', 'date'])
  const { t, formatPrice, getIntlLocale } = useLocale()
  const start = computed(() => instant(fields.value[0]))
  const end = computed(() => instant(fields.value[1]))
  const quote = ref(null)
  const error = ref('')
  const loading = ref(false)
  const problem = computed(() => {
    if (!start.value || !end.value) return t('booking.invalidPeriod')
    if (start.value >= end.value) return t('booking.endAfterStart')
    if (+start.value <= Date.now()) return t('booking.startInFuture')
    return ''
  })
  const ticks = computed(() => [props.day.start, ...['06:00', '12:00', '18:00'].map(time => +instant({ date: props.date, time })), props.day.end])
  function percent (ms) {
    return 100 * (ms - props.day.start) / (props.day.end - props.day.start) + '%'
  }
  function bar (a, b) {
    return { left: percent(a), width: 100 * (b - a) / (props.day.end - props.day.start) + '%' }
  }
  function choose (a, b) {
    fields.value = [localFields(Math.ceil(a / 60_000) * 60_000), localFields(b)]
  }
  function format (value) {
    return new Intl.DateTimeFormat(getIntlLocale(), { timeZone: zone, dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
  }

  watch([start, end, () => props.revision], (_, __, cleanup) => {
    emit('price', null)
    quote.value = null
    error.value = ''
    loading.value = !problem.value
    if (!loading.value) return
    const controller = new AbortController()
    const { signal } = controller
    const timer = setTimeout(async () => {
      try {
        const query = new URLSearchParams({ start: +start.value, end: +end.value })
        const response = await apiFetch('/api/transport/' + props.vehicleId + '/preview?' + query, { signal, cache: 'no-store' })
        const result = await response.json()
        if (signal.aborted) return
        if (response.ok) {
          quote.value = result
          emit('price', result.total)
        } else {
          error.value = result.message || t('calendar.error')
        }
      } catch {
        if (!signal.aborted) error.value = t('calendar.error')
      } finally {
        if (!signal.aborted) loading.value = false
      }
    }, 300)
    cleanup(() => {
      clearTimeout(timer)
      controller.abort()
    })
  }, { immediate: true })
</script>
<style scoped>
.selection { border-radius: var(--er-radius-md); padding: 18px; background: var(--er-bg-soft); display: grid; align-content: start; gap: 16px; grid-template-columns: minmax(0, 1fr); font-size: .88rem; }
.track { overflow: hidden; position: relative; border-radius: 6px; height: 24px; background: repeating-linear-gradient(120deg, var(--er-stroke-strong) 0 4px, var(--er-surface) 4px 7px); }
.track span, .track i { position: absolute; inset-block: 0; background: var(--er-primary); }
.track i { background: var(--er-text); inset-block: 8px; border: 2px solid var(--er-surface); border-radius: 8px; }
.ticks { position: relative; height: 28px; margin: 3px 7px 0; font-size: .74rem; color: var(--er-text-muted); }
.ticks span { position: absolute; transform: translateX(-50%); }
.heading { font-weight: 800; border-top: 1px solid var(--er-stroke-strong); padding-top: 12px; }
.slot { min-height: 38px; max-width: 100%; }
.preview { display: grid; gap: 4px; }
.preview b { color: var(--er-primary-strong); }
@media (max-width: 479px) { .selection { padding: 14px 10px; } }
</style>
