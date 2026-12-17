<template>
  <RentalDialog
    class="vehicle-calendar"
    :is-mobile="mobile"
    :model-value="true"
    :title="t(owner ? 'calendar.owner' : 'calendar.public')"
    width="1040"
    @update:model-value="emit('close')"
  >
    <div class="schedule" @touchmove.stop @wheel.stop>
      <header class="identity">
        <VehiclePhoto :alt="name(item)" :src="item.primary_photo_url" />
        <v-select
          v-if="owner && fleet.length > 1"
          v-model="item"
          density="compact"
          hide-details
          :item-title="name"
          item-value="transportlidzeklis_id"
          :items="fleet"
          :label="t('calendar.vehicle')"
          return-object
          variant="outlined"
        >
          <template #selection="{ item: selected }"><span class="vehicle-name">{{ selected.title }}</span></template>
        </v-select>
        <strong v-else>{{ name(item) }}</strong>
        <small>{{ zone }}</small>
      </header>
      <div v-if="owner" class="tools">
        <div class="modes">
          <button
            v-for="view in modes"
            :key="view"
            :aria-pressed="mode === view"
            type="button"
            @click="mode = view"
          >{{ t('calendar.' + view) }}</button>
        </div>
        <v-select
          v-model="filter"
          density="compact"
          hide-details
          :items="['all', ...statuses].map(value => ({ value, title: t('calendar.' + value) }))"
          :label="t('calendar.filter')"
          variant="outlined"
        />
      </div>
      <div v-else class="modes endpoints">
        <button
          v-for="(field,i) in fields"
          :key="i"
          :aria-pressed="target === i"
          type="button"
          @click="focusField(i)"
        >
          {{ t(i ? 'payment.return' : 'payment.pickup') }}
          <strong>{{ field.date ? label(field.date) : '—' }} · {{ field.time }}</strong>
        </button>
      </div>
      <v-alert
        v-if="failed"
        class="my-3"
        density="compact"
        type="error"
        variant="tonal"
      >
        {{ t('calendar.error') }}
        <v-btn size="small" variant="text" @click="refresh">{{ t('rental.retry') }}</v-btn>
      </v-alert>
      <div class="workspace" :class="{ split: mode === 'month' }">
        <section>
          <nav>
            <v-btn
              :aria-label="t('calendar.previous')"
              icon="mdi-chevron-left"
              size="small"
              variant="text"
              @click="move(-1)"
            />
            <h3 aria-live="polite">{{ heading }}</h3>
            <v-btn
              :aria-label="t('calendar.next')"
              icon="mdi-chevron-right"
              size="small"
              variant="text"
              @click="move(1)"
            />
            <v-btn
              color="primary"
              rounded="pill"
              size="small"
              variant="tonal"
              @click="date = today"
            >{{ t('calendar.today') }}</v-btn>
          </nav>
          <v-progress-linear v-if="!data && !failed" color="primary" indeterminate />
          <div v-if="mode === 'month'" class="month-grid">
            <small v-for="weekday in weekdays" :key="weekday" :title="weekday">{{ mobile ? weekday.slice(0, 3) : weekday }}</small>
            <button
              v-for="(day,index) in cells"
              :key="day.date"
              :aria-current="day.date === today ? 'date' : undefined"
              :aria-label="day.description"
              :aria-pressed="day.date === date"
              :class="[day.status, { range: day.selected }]"
              :data-date="day.date"
              :disabled="!data || day.status === 'past' || (day.status === 'busy' && !target)"
              :style="index === 0 ? { gridColumnStart: mondayIndex(day.date) + 1 } : null"
              type="button"
              @click="selectDay(day.date)"
            >
              {{ Number(day.date.slice(-2)) }}
              <span v-if="owner" class="marks">
                <i v-for="status in day.marks" :key="status" :class="status" />
              </span>
              <span v-else class="mark" />
            </button>
          </div>
          <div v-if="mode === 'month' || owner" class="legend">
            <span v-for="status in legend" :key="status" :class="status">
              <i class="mark" />{{ t('calendar.' + status) }}
            </span>
          </div>
          <div v-if="summary" class="stats">
            <span>{{ t('calendar.confirmed') }} <b>{{ summary.count }}</b></span>
            <span>{{ t('calendar.upcoming') }} <b>{{ summary.upcoming }}</b></span>
            <span>{{ t('calendar.occupancy') }} <b>{{ summary.percent }}%</b></span>
            <span v-if="summary.test">{{ t('calendar.test') }} <b>{{ formatPrice(summary.test) }}</b></span>
          </div>
        </section>

        <CalendarSelection
          v-if="!owner"
          v-model="fields"
          :date="date"
          :day="data?.days[date]"
          :lead="data?.lead_minutes"
          :revision="revision"
          :title="label(date, 'long')"
          :today="today"
          :vehicle-id="id"
          @date="focusField"
          @price="price = $event"
        />
        <section v-else-if="mode === 'week'" class="week">
          <div v-for="day in cells" :key="day.date">
            <button class="week-heading" type="button" @click="date = day.date; mode = 'day'">{{ label(day.date) }}</button>
            <button
              v-for="(entry,i) in day.events"
              :key="i"
              class="entry"
              :class="entry.status"
              type="button"
              @click="event = entry"
            >
              <b>{{ entry.start < day.start ? '00:00' : clock(entry.start) }} – {{ entry.end >= day.end ? '24:00' : clock(entry.end) }}</b>
              {{ t('calendar.' + entry.status) }}
              <span v-if="entry.client">{{ entry.client }}</span>
            </button>
          </div>
        </section>
        <section v-else class="agenda">
          <h3 v-if="mode === 'month'">{{ label(date, 'long') }}</h3>
          <template v-if="mode === 'day'">
            <div class="day-axis">
              <button
                v-for="(entry,i) in agenda"
                :key="i"
                :aria-label="t('calendar.' + entry.status) + ' ' + stamp(entry.start) + ' – ' + stamp(entry.end)"
                :class="entry.status"
                :style="position(entry)"
                type="button"
                @click="event = entry"
              />
            </div>
            <div class="day-ticks">
              <span v-for="tick in dayTicks" :key="tick" :style="{ left: percent(tick) }">{{ tick === cells[0].end ? '24' : clock(tick).slice(0,2) }}</span>
            </div>
          </template>
          <p v-if="data && agenda.length === 0" class="empty">{{ t('calendar.empty') }}</p>
          <button
            v-for="(entry,i) in agenda"
            :key="i"
            class="entry"
            :class="entry.status"
            type="button"
            @click="event = entry"
          >
            <strong>{{ t('calendar.' + entry.status) }} {{ entry.total ? '#' + entry.id : '' }}</strong>
            <b>{{ stamp(entry.start) }} – {{ stamp(entry.end) }}</b>
            <span v-if="entry.reason || entry.client">{{ entry.reason || entry.client }}</span>
          </button>
        </section>
      </div>
    </div>
    <template #footer>
      <v-btn v-if="owner" color="primary" prepend-icon="mdi-calendar-remove-outline" @click="newBlock">{{ t('calendar.block') }}</v-btn>
      <template v-else>
        <strong v-if="price" class="price">{{ formatPrice(price) }}</strong>
        <v-btn class="apply" color="primary" :disabled="!price || !data" @click="emit('apply', fields)">{{ t(guest ? 'map.login' : 'calendar.apply') }}</v-btn>
      </template>
    </template>
  </RentalDialog>
  <CalendarEvent
    v-if="event"
    :event="event"
    :vehicle-id="id"
    @changed="changed"
    @close="event = null"
  />
</template>
<script setup>
  import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
  import { useDisplay } from 'vuetify'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { clock, dateRange, hour, instant, localFields, midnight, mondayIndex, shift, zone } from '@/utils/calendar'
  import CalendarEvent from './CalendarEvent.vue'
  import CalendarSelection from './CalendarSelection.vue'
  import RentalDialog from './RentalDialog.vue'
  import VehiclePhoto from './VehiclePhoto.vue'

  const props = defineProps({
    vehicle: { type: Object, required: true }, fleet: { type: Array, default: () => [] }, guest: Boolean, initial: Array,
  })
  const emit = defineEmits(['close', 'apply', 'changed'])
  const { t, getIntlLocale, formatPrice } = useLocale()
  const { width } = useDisplay()
  const mobile = computed(() => width.value < 768)
  const owner = props.fleet.length > 0
  const item = ref(props.vehicle)
  const id = computed(() => item.value.transportlidzeklis_id)
  const name = v => [v.marka, v.modelis, owner && v.registracijas_numurs].filter(Boolean).join(' ')
  const mode = ref('month')
  const modes = computed(() => mobile.value ? ['month', 'day', 'list'] : ['month', 'week', 'day', 'list'])
  watch(mobile, small => {
    if (small && mode.value === 'week') mode.value = 'day'
  })
  const now = ref(Date.now())
  const today = computed(() => localFields(now.value).date)
  const defaultStart = Math.ceil((now.value + hour / 2) / 900_000) * 900_000
  const fields = ref(props.initial?.map(field => ({ ...field })) || [localFields(defaultStart), localFields(defaultStart + 24 * hour)])
  const date = ref(!owner && instant(fields.value[0]) ? fields.value[0].date : today.value)
  const target = ref(0)
  const price = ref(null)
  const range = computed(() => dateRange(date.value, mode.value))
  const filter = ref('all')
  const statuses = ['confirmed', 'pending_payment', 'processing', 'blocked', 'completed', 'cancelled', 'expired']
  const legend = computed(() => owner ? (filter.value === 'all' ? statuses.slice(0, 5) : [filter.value]) : ['free', 'partial', 'busy', 'past'])
  const event = ref(null)
  const data = ref(null)
  const failed = ref(false)
  const revision = ref(0)
  const url = computed(() => '/api/transport/' + id.value + (owner ? '/calendar' : '/availability') + '?from=' + range.value.from + '&until=' + range.value.until)
  function refresh () {
    if (!document.hidden) {
      now.value = Date.now()
      revision.value++
    }
  }
  let timer
  onMounted(() => {
    timer = setInterval(refresh, 45_000)
    window.addEventListener('focus', refresh)
    document.addEventListener('visibilitychange', refresh)
  })
  onUnmounted(() => {
    clearInterval(timer)
    window.removeEventListener('focus', refresh)
    document.removeEventListener('visibilitychange', refresh)
  })
  watch([url, revision], async ([path], previous, cleanup) => {
    const controller = new AbortController()
    cleanup(() => controller.abort())
    if (path !== previous?.[0]) data.value = null
    failed.value = false
    try {
      const response = await apiFetch(path, { signal: controller.signal, cache: 'no-store' })
      if (!response.ok) throw new Error(t('calendar.error'))
      const result = await response.json()
      if (!controller.signal.aborted) data.value = result
    } catch {
      if (!controller.signal.aborted) {
        data.value = null
        failed.value = true
      }
    }
  }, { immediate: true })

  function move (direction) {
    date.value = mode.value === 'week' || mode.value === 'day'
      ? shift(date.value, direction * range.value.days.length)
      : shift(range.value.from, 0, direction)
  }
  function focusField (i) {
    target.value = i
    const field = fields.value[i]
    if (instant(field) && field.date >= '1001-01-01' && field.date < '9999-01-01') date.value = field.date
  }
  function selectDay (day) {
    date.value = day
    if (owner) return
    const windows = data.value.days[day].free
    const start = +instant(fields.value[0])
    if (target.value && start && midnight(shift(day, 1)) > start) {
      fields.value[1].date = day
      if (windows.length === 0) fields.value[1] = localFields(midnight(day))
      if (+instant(fields.value[1]) <= start) fields.value[1] = localFields(start + hour)
      target.value = 0
    } else if (windows.length > 0) {
      const sameTime = +instant({ ...fields.value[0], date: day })
      const slot = windows.find(([a, b]) => a <= sameTime && sameTime < b) || windows[0]
      const pickup = slot[0] <= sameTime && sameTime < slot[1] ? sameTime : Math.ceil(slot[0] / 60_000) * 60_000
      const duration = Math.max(hour, +instant(fields.value[1]) - start)
      fields.value = [localFields(pickup), localFields(Math.min(pickup + duration, slot[1]))]
      target.value = 1
    }
  }
  function newBlock () {
    event.value = { status: 'blocked', start: midnight(date.value), end: midnight(shift(date.value, 1)) }
  }
  function changed (day) {
    event.value = null
    if (day) date.value = day
    refresh()
    emit('changed')
  }
  const weekdays = computed(() => Array.from({ length: 7 }, (_, i) =>
    new Intl.DateTimeFormat(getIntlLocale(), { weekday: 'short', timeZone: 'UTC' }).format(Date.UTC(2024, 0, 1 + i))))
  function label (day, month = 'short') {
    return new Intl.DateTimeFormat(getIntlLocale(), { timeZone: 'UTC', day: 'numeric', month }).format(new Date(day))
  }
  function stamp (ms) {
    return label(localFields(ms).date) + ' ' + clock(ms)
  }
  const heading = computed(() => {
    const fmt = new Intl.DateTimeFormat(getIntlLocale(), { timeZone: 'UTC', year: 'numeric', month: 'long', day: ['week', 'day'].includes(mode.value) ? 'numeric' : undefined })
    return fmt.formatRange(new Date(range.value.from), new Date(range.value.days.at(-1)))
  })
  const visible = computed(() => (data.value?.events || []).filter(entry => legend.value.includes(entry.status)))
  const cells = computed(() => range.value.days.map(day => {
    const status = data.value?.days?.[day]?.status
    const start = midnight(day)
    const end = midnight(shift(day, 1))
    const events = visible.value.filter(entry => entry.start < end && entry.end > start)
    const marks = [...new Set(events.map(entry => entry.status))]
    const selected = !owner && +instant(fields.value[0]) < end && +instant(fields.value[1]) > start
    const description = [label(day, 'long'), ...marks.map(key => t('calendar.' + key)), status && t('calendar.' + status), selected && t('calendar.selected')].filter(Boolean).join(', ')
    return { date: day, start, end, status, events, marks, selected, description }
  }))
  const dayTicks = computed(() => [cells.value[0].start, ...['06:00', '12:00', '18:00'].map(time => +instant({ date: date.value, time })), cells.value[0].end])
  function percent (ms) {
    const { start, end } = cells.value[0]
    return 100 * (ms - start) / (end - start) + '%'
  }
  function position (entry) {
    const { start, end } = cells.value[0]
    const a = Math.max(entry.start, start)
    const b = Math.min(entry.end, end)
    return { left: percent(a), width: 100 * (b - a) / (end - start) + '%' }
  }
  const agenda = computed(() => mode.value === 'list' ? visible.value : cells.value.find(day => day.date === date.value)?.events || [])
  const summary = computed(() => {
    if (!owner || !data.value || !['month', 'list'].includes(mode.value)) return null
    const start = midnight(range.value.from)
    const end = midnight(range.value.until)
    const paid = data.value.events.filter(e => ['confirmed', 'completed'].includes(e.status))
    const occupied = paid.reduce((sum, e) => sum + Math.min(e.end, end) - Math.max(e.start, start), 0)
    const arrivals = paid.filter(e => e.start >= start)
    return {
      count: arrivals.length, upcoming: arrivals.filter(e => e.start > now.value).length,
      percent: Math.round(1000 * occupied / (end - start)) / 10,
      test: arrivals.filter(e => e.test).reduce((sum, e) => sum + Number(e.total), 0),
    }
  })
</script>
<style scoped>
.schedule { color: var(--er-text); font-size: .9rem; }
.schedule button { cursor: pointer; }
.schedule button:focus-visible { outline: 3px solid var(--er-text); outline-offset: 1px; }
.identity, .tools, nav, .legend, .stats { display: flex; align-items: center; gap: 12px; }
.identity, .tools, .legend, .stats { flex-wrap: wrap; }
.identity { margin-bottom: 16px; }
.identity .vehicle-photo { width: 64px; --vehicle-photo-height: 46px; border-radius: 10px; }
.identity :deep(.vehicle-photo__placeholder span) { display: none; }
.identity strong, .identity .v-select { flex: 1; min-width: 0; overflow-wrap: anywhere; font-size: 1rem; }
.identity small { color: var(--er-text-muted); }
.vehicle-name { white-space: normal; overflow-wrap: anywhere; font-size: .88rem; font-weight: 700; }
.tools .v-select { flex: 1 1 230px; max-width: 100%; }
.modes { display: flex; flex: 2 1 350px; background: var(--er-bg-soft); padding: 4px; border-radius: var(--er-radius-md); }
.modes button { flex: 1; padding: 8px; border-radius: var(--er-radius-sm); font-weight: 700; min-height: 40px; }
.modes [aria-pressed=true] { color: var(--er-primary-strong); background: var(--er-surface); box-shadow: var(--er-shadow-sm); }
.endpoints strong { display: block; }
.workspace { display: grid; gap: 20px; margin-top: 16px; }
.split { grid-template-columns: minmax(0, 1.24fr) minmax(0, 1fr); }
.workspace > * { min-width: 0; }
nav { gap: 4px; margin-bottom: 10px; }
nav h3 { flex: 1; text-align: center; font-weight: 800; font-size: 1.1rem; }
nav .v-btn { min-height: 40px; min-width: 40px; }
.month-grid, .week { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; text-align: center; }
.month-grid small { padding-block: 4px; font-weight: 700; color: var(--er-text-muted); }
.month-grid button { display: grid; justify-items: center; align-content: center; gap: 6px; border: 1px solid var(--er-stroke); border-radius: 12px; font-weight: 750; height: clamp(48px, 6.6vh, 68px); font-variant-numeric: tabular-nums; }
.month-grid button:hover { border-color: var(--er-primary); }
.month-grid [aria-current] { text-decoration: underline; text-underline-offset: 3px; }
.month-grid button.range { background: var(--er-primary-soft); border-color: var(--er-primary); }
.month-grid button[aria-pressed=true] { color: var(--er-on-primary); background: var(--er-primary-strong); border-color: transparent; }
.month-grid button[aria-pressed=true] .mark { background: currentColor; }
.free, .confirmed { --accent: var(--er-primary-strong); }
.partial, .pending_payment { --accent: #e48b22; }
.busy, .blocked { --accent: rgb(var(--v-theme-error)); }
.processing { --accent: #9474e1; }
.completed { --accent: #5294cf; }
.past, .cancelled, .expired { --accent: var(--er-text-muted); }
.month-grid button:disabled { cursor: default; }
.month-grid button.past { opacity: .48; }
.mark, .marks i { display: inline-block; height: 6px; width: 14px; border-radius: 4px; background: var(--accent); }
.partial .mark { width: 8px; }
.busy .mark { width: 10px; height: 3px; border-radius: 0; }
.past .mark { background: none; border-top: 1px dashed var(--accent); }
.marks { display: flex; gap: 2px; min-height: 6px; }
.marks i { width: 6px; }
.legend, .stats { gap: 6px 14px; font-size: .78rem; margin-top: 14px; }
.legend span { display: inline-flex; gap: 6px; align-items: center; }
.stats { border-top: 1px solid var(--er-stroke); padding-top: 12px; }
.stats b { margin-inline-start: 4px; }
.agenda { background: var(--er-bg-soft); border-radius: var(--er-radius-md); padding: 16px; }
.agenda h3 { margin-bottom: 12px; }
.day-axis { position: relative; height: 40px; border-radius: 8px; overflow: hidden; background: var(--er-stroke); }
.day-axis button { position: absolute; inset-block: 0; min-width: 2px; background: var(--accent); border-inline-end: 1px solid var(--er-surface); }
.day-ticks { position: relative; margin: 4px 8px 0; height: 28px; font-size: .78rem; }
.day-ticks span { position: absolute; transform: translateX(-50%); }
.empty { padding-block: 24px; text-align: center; color: var(--er-text-muted); }
.entry { display: grid; text-align: start; width: 100%; gap: 4px; border-radius: 10px; margin-block: 6px; padding: 12px; background: var(--er-surface); border-inline-start: 4px solid var(--accent); overflow-wrap: anywhere; }
.entry b { font-size: .82rem; font-weight: 600; }
.entry:hover, .week-heading:hover { box-shadow: var(--er-shadow-md); }
.week > div { background: var(--er-bg-soft); border-radius: 10px; padding: 4px; min-height: 260px; }
.week .entry { padding: 6px; font-size: .8rem; }
.week-heading { font-weight: 800; min-height: 44px; width: 100%; }
.price { align-self: center; white-space: nowrap; }
.month-grid [aria-pressed=true] .marks i { box-shadow: 0 0 0 1px var(--er-on-primary); }
@media (max-width: 959px) {
  .split { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 599px) {
  .month-grid { gap: 3px; }
  .month-grid button { height: 44px; border-radius: 9px; }
  .identity { gap: 6px; margin-bottom: 10px; }
  .identity .vehicle-photo { width: 48px; --vehicle-photo-height: 38px; }
  .identity small { font-size: .66rem; }
  .identity .v-select + small { flex: 1 0 100%; text-align: end; }
  .modes button { padding: 6px 3px; font-size: .8rem; }
  .workspace { margin-top: 8px; gap: 12px; }
  nav h3 { font-size: .92rem; }
  nav .v-btn { padding-inline: 8px; }
}
</style>

<style>
.vehicle-calendar .rental-panel-footer .v-btn:only-child { max-width: 100%; }
@media (max-width: 599px) {
  .vehicle-calendar .rental-panel-body { padding-block: 12px; }
  .vehicle-calendar .rental-panel-header h2 { font-size: 1.1rem; }
}
</style>
