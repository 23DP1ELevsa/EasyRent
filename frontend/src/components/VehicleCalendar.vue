<template>
  <RentalDialog
    class="vehicle-calendar"
    :class="{ 'rental-picker': !owner }"
    :is-mobile="mobile"
    :model-value="!event"
    :style="viewportStyle"
    :title="t(owner ? 'calendar.owner' : 'calendar.public')"
    width="1040"
    @update:model-value="close"
  >
    <div class="schedule" @touchmove.stop @wheel.stop>
      <header class="identity">
        <VehicleListingPhoto :alt="name(item)" compact :vehicle="item" />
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
        <small><v-icon icon="mdi-clock-outline" size="15" /> {{ t('calendar.local') }} · {{ zone }}</small>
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
          <div v-if="!owner" ref="steps" class="endpoints">
            <button
              v-for="(field,i) in fields"
              :key="i"
              :aria-pressed="target === i"
              :disabled="i === 1 && (!start || (!target && !valid))"
              type="button"
              @click="focusField(i)"
            >
              <span><i>{{ i + 1 }}</i> {{ t(i ? 'payment.return' : 'payment.pickup') }}</span>
              <strong>{{ field.date ? formatDate(field.date) + (field.time ? ' · ' + field.time : '') : t('calendar.chooseDate') }}</strong>
            </button>
          </div>
          <div v-if="!owner" class="instruction">
            <b aria-live="polite">{{ quote ? t('calendar.selected') : hint }}</b>
            <button class="reset" :disabled="!fields[0].date" type="button" @click="reset"><v-icon icon="mdi-refresh" size="16" />{{ t('calendar.reset') }}</button>
          </div>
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
          <ContentSkeleton v-if="!data && !failed && mode === 'month'" class="calendar-status-skeleton" :count="1" />
          <div v-if="mode === 'month'" class="month-grid">
            <small v-for="weekday in weekdays" :key="weekday" :title="weekday">{{ mobile ? weekday.slice(0, 3) : weekday }}</small>
            <button
              v-for="(day,index) in cells"
              :key="day.date"
              :aria-current="day.date === today ? 'date' : undefined"
              :aria-label="day.description"
              :aria-pressed="owner ? day.date === date : day.pickup || day.dropoff"
              :class="[day.status, { range: day.selected, pickup: day.pickup, dropoff: day.dropoff }]"
              :data-date="day.date"
              :disabled="!data || (!owner && (!ready || choices(day.date).length === 0))"
              :style="index === 0 ? { gridColumnStart: mondayIndex(day.date) + 1 } : null"
              type="button"
              @click="selectDay(day.date)"
            >
              {{ Number(day.date.slice(-2)) }}
              <span v-if="owner" class="marks">
                <i v-for="status in day.marks" :key="status" :class="status" />
              </span>
              <span v-else-if="day.pickup || day.dropoff" class="flags">
                <v-icon v-if="day.pickup" icon="mdi-arrow-right" size="13" />
                <v-icon v-if="day.dropoff" icon="mdi-flag-checkered" size="12" />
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

        <ContentSkeleton v-if="!owner && !data && !failed" class="calendar-selection-skeleton" :count="2" />
        <CalendarSelection
          v-else-if="!owner"
          ref="selection"
          v-model="fields[target]"
          :active="active"
          :date="date"
          :day="data?.days[date]"
          :earliest="earliest"
          :end="end"
          :hint="hint"
          :lead="data?.lead_minutes"
          :now="now"
          :problem="problem"
          :returning="!!target"
          :start="start"
          :windows="choices(date)"
          @back="reveal(steps)"
          @retry="retry++"
          @suggest="suggest"
        />
        <section v-else-if="mode === 'week'" class="week">
          <div v-for="day in cells" :key="day.date">
            <button class="week-heading" type="button" @click="date = day.date; mode = 'day'">{{ label(day.date) }}</button>
            <ContentSkeleton v-if="!data && !failed" :count="1" kind="card" />
            <button
              v-for="(entry,i) in day.events"
              :key="i"
              class="entry"
              :class="entry.status"
              type="button"
              @click="event = entry"
            >
              <b>{{ entry.start < day.start ? '00:00' : clock(entry.start) }} – {{ entry.end >= day.end ? '00:00 (+1)' : clock(entry.end) }}</b>
              {{ t('calendar.' + entry.status) }}
              <span v-if="entry.conflict" class="text-error">{{ t('calendar.returnConflict') }}</span>
              <span v-if="entry.client">{{ entry.client }}</span>
            </button>
          </div>
        </section>
        <section v-else class="agenda">
          <h3 v-if="mode === 'month'">{{ label(date) }}</h3>
          <template v-if="mode === 'day'">
            <div class="day-axis">
              <button
                v-for="(entry,i) in agenda"
                :key="i"
                :aria-label="t('calendar.' + entry.status) + ' ' + stamp(entry.start) + ' – ' + (entry.status === 'overdue' ? '…' : stamp(entry.end))"
                :class="entry.status"
                :style="position(entry)"
                type="button"
                @click="event = entry"
              />
            </div>
            <div class="day-ticks">
              <span v-for="tick in dayTicks" :key="tick" :style="{ left: percent(tick) }">{{ clock(tick).slice(0,5) }}</span>
            </div>
          </template>
          <ContentSkeleton v-if="!data && !failed" :count="2" />
          <EmptyState v-else-if="data && agenda.length === 0" icon="mdi-calendar-blank-outline" :title="t('calendar.empty')" />
          <button
            v-for="(entry,i) in agenda"
            :key="i"
            class="entry"
            :class="entry.status"
            type="button"
            @click="event = entry"
          >
            <strong>{{ t('calendar.' + entry.status) }} {{ entry.total ? '#' + entry.id : '' }}</strong>
            <b>{{ stamp(entry.start) }} – {{ entry.status === 'overdue' ? '…' : stamp(entry.end) }}</b>
            <span v-if="entry.conflict" class="text-error">{{ t('calendar.returnConflict') }}</span>
            <span v-if="entry.reason || entry.client">{{ entry.reason || entry.client }}</span>
          </button>
        </section>
      </div>
    </div>
    <template #footer>
      <v-btn v-if="owner" color="primary" prepend-icon="mdi-calendar-remove-outline" @click="newBlock">{{ t('calendar.block') }}</v-btn>
      <div v-else class="period-footer" :class="{ complete: quote }">
        <div v-if="quote" aria-live="polite" class="preview">
          <div class="summary-period">
            <span><span class="period-label">{{ t('payment.pickup') }}</span> <b>{{ formatDateTime(start) }}</b></span>
            <v-icon class="period-arrow" icon="mdi-arrow-right" size="14" />
            <span><span class="period-label">{{ t('payment.return') }}</span> <b>{{ formatDateTime(end) }}</b></span>
          </div>
          <span>{{ durationLabel(quote.duration_seconds, t) }} · {{ t('rental.' + quote.unit) }} · {{ quote.units }} × {{ formatPrice(quote.unit_price) }}</span>
          <DiscountBreakdown compact :pricing="quote" />
          <span v-if="quote.deposit_cents">{{ t('deposit.rental') }} {{ formatPrice(quote.rental_total) }} · {{ t('deposit.title') }} {{ formatPrice(quote.deposit_cents / 100) }}</span>
        </div>
        <span v-else aria-live="polite" class="feedback">{{ failed ? t('calendar.error') : checking || loading ? t('calendar.check') : problem || hint }}</span>
        <strong v-if="quote" class="price"><small v-if="quote.discount_percent || quote.deposit_cents">{{ t('payment.total') }}</small> {{ formatPrice(quote.total) }}</strong>
        <v-btn
          v-if="!target"
          class="confirm-pickup"
          color="primary"
          :disabled="!valid"
          @click="advance"
        >{{ t('calendar.confirmPickup') }}</v-btn>
        <v-btn
          v-else
          class="apply"
          color="primary"
          :disabled="!valid || !quote"
          @click="apply"
        >{{ t(guest ? 'map.login' : 'calendar.nextStep') }}</v-btn>
      </div>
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
  import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
  import { useDisplay } from 'vuetify'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { clock, dateRange, durationLabel, formatDate, formatDateTime, instant, localFields, midnight, mondayIndex, shift, zone } from '@/utils/calendar'
  import ContentSkeleton from './ContentSkeleton.vue'
  import EmptyState from './EmptyState.vue'
  import { useUnsavedChanges } from './useUnsavedChanges'
  import CalendarEvent from './CalendarEvent.vue'
  import CalendarSelection from './CalendarSelection.vue'
  import DiscountBreakdown from './DiscountBreakdown.vue'
  import RentalDialog from './RentalDialog.vue'
  import { useRentalPeriod } from './useRentalPeriod'
  import VehicleListingPhoto from './VehicleListingPhoto.vue'

  const props = defineProps({
    vehicle: { type: Object, required: true }, fleet: { type: Array, default: () => [] }, guest: Boolean, initial: Array, conflict: Boolean,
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
  const date = ref(props.initial?.[1]?.date || today.value)
  const range = computed(() => dateRange(date.value, mode.value))
  const filter = ref('all')
  const statuses = ['confirmed', 'pending_payment', 'processing', 'blocked', 'completed', 'inUse', 'received', 'overdue', 'uncollected', 'no_show_pending', 'cancelled', 'expired']
  const legend = computed(() => owner ? (filter.value === 'all' ? statuses.slice(0, -2) : [filter.value]) : ['free', 'partial', 'busy', 'past'])
  const event = ref(null)
  const data = ref(null)
  const failed = ref(false)
  const revision = ref(0)
  const url = computed(() => '/api/transport/' + id.value + (owner ? '/calendar' : '/availability') + '?from=' + range.value.from + '&until=' + range.value.until + (owner ? '' : '&timeline=1'))
  const steps = ref(null)
  const selection = ref(null)
  const { fields, target, active, start, end, earliest, valid, ready, quote, loading, checking, hint, problem, retry,
          choices, focusField, select, confirmPickup, reset, suggest } = useRentalPeriod({ initial: props.initial, conflict: props.conflict, data, now, date, today, id, refresh })

  const originalPeriod = ref(JSON.stringify(fields.value))
  const dirtyPeriod = computed(() => !owner && JSON.stringify(fields.value) !== originalPeriod.value)
  const confirmDiscard = useUnsavedChanges(() => dirtyPeriod.value)
  async function close () {
    const changed = dirtyPeriod.value
    if (await confirmDiscard()) emit('close', changed)
  }
  function apply () {
    originalPeriod.value = JSON.stringify(fields.value)
    emit('apply', fields.value)
  }

  // The server sample continues to advance even if the device clock is changed.
  let sample
  function updateClock () {
    now.value = sample ? sample.time + performance.now() - sample.received : Date.now()
  }
  watch(today, (current, previous) => {
    if (date.value === previous && !fields.value[0].date) date.value = current
    if (data.value) refresh()
  })
  function refresh () {
    if (!document.hidden) {
      updateClock()
      revision.value++
    }
  }
  const viewportStyle = ref({})
  const viewport = window.visualViewport
  function fitKeyboard (event) {
    const reduced = viewport?.scale === 1 && viewport.height < window.innerHeight - 1
    viewportStyle.value = reduced
      ? { '--rental-dialog-height': viewport.height + 'px', '--rental-dialog-top': viewport.offsetTop + 'px' }
      : {}
    if (reduced && event?.type === 'resize' && document.activeElement?.matches('.vehicle-calendar .manual-time input')) {
      nextTick(() => document.activeElement?.scrollIntoView({ block: 'center' }))
    }
  }
  let timer, clockTimer
  onMounted(() => {
    fitKeyboard()
    viewport?.addEventListener('resize', fitKeyboard)
    viewport?.addEventListener('scroll', fitKeyboard)
    timer = setInterval(refresh, 45_000)
    clockTimer = setInterval(updateClock, 10_000)
    window.addEventListener('focus', refresh)
    document.addEventListener('visibilitychange', refresh)
  })
  onUnmounted(() => {
    viewport?.removeEventListener('resize', fitKeyboard)
    viewport?.removeEventListener('scroll', fitKeyboard)
    clearInterval(timer)
    clearInterval(clockTimer)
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
      if (controller.signal.aborted) return
      if (result.server_time) {
        sample = { time: result.server_time, received: performance.now() }
        updateClock()
      }
      data.value = result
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
    const selected = fields.value[target.value].date
    if (!owner && selected.startsWith(date.value.slice(0, 7))) date.value = selected
  }
  function reveal (element) {
    if (width.value >= 960 || !element) return
    const body = element.closest('.rental-panel-body')
    if (body) body.scrollTop += element.getBoundingClientRect().top - body.getBoundingClientRect().top - 10
  }
  async function selectDay (day) {
    if (owner) {
      date.value = day
      return
    }
    select(day)
    await nextTick()
    reveal(selection.value?.$el)
  }
  async function advance () {
    confirmPickup()
    await nextTick()
    reveal(steps.value)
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
  const label = formatDate
  const stamp = formatDateTime
  const heading = computed(() => {
    if (mode.value === 'day') return formatDate(date.value)
    if (mode.value === 'week') return formatDate(range.value.from) + ' – ' + formatDate(range.value.days.at(-1))
    return new Intl.DateTimeFormat(getIntlLocale(), { timeZone: 'UTC', year: 'numeric', month: 'long' }).format(new Date(range.value.from))
  })
  const visible = computed(() => (data.value?.events || []).filter(entry => legend.value.includes(entry.status)))
  const cells = computed(() => range.value.days.map(day => {
    const status = data.value?.days?.[day]?.status
    const start = midnight(day)
    const end = midnight(shift(day, 1))
    const events = visible.value.filter(entry => entry.start < end && entry.end > start)
    const marks = [...new Set(events.map(entry => entry.status))]
    const pickup = !owner && fields.value[0].date === day
    const dropoff = !owner && fields.value[1].date === day
    const selected = !owner && day > fields.value[0].date && day < fields.value[1].date
    const description = [label(day), ...marks.map(key => t('calendar.' + key)), status && t('calendar.' + status), pickup && t('payment.pickup'), dropoff && t('payment.return'), selected && t('calendar.selected')].filter(Boolean).join(', ')
    return { date: day, start, end, status, events, marks, pickup, dropoff, selected, description }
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
    const paid = data.value.events.filter(e => ['confirmed', 'completed', 'inUse', 'received', 'overdue', 'uncollected', 'no_show_pending'].includes(e.status))
    // Count overlapping reservations only once. The API sorts events by start time.
    let cursor = start
    let occupied = 0
    for (const event of paid) {
      const until = Math.min(end, event.end)
      occupied += Math.max(0, until - Math.max(cursor, event.start))
      cursor = Math.max(cursor, until)
    }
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
.identity .listing-photo { width: 64px; --vehicle-photo-height: 46px; border-radius: 10px; }
.identity :deep(.vehicle-photo__placeholder span) { display: none; }
.identity strong, .identity .v-select { flex: 1; min-width: 0; overflow-wrap: anywhere; font-size: 1rem; }
.identity small { color: var(--er-text-muted); }
.vehicle-name { white-space: normal; overflow-wrap: anywhere; font-size: .88rem; font-weight: 700; }
.tools .v-select { flex: 1 1 230px; max-width: 100%; }
.modes { display: flex; flex: 2 1 350px; background: var(--er-bg-soft); padding: 4px; border-radius: var(--er-radius-md); }
.modes button { flex: 1; padding: 8px; border-radius: var(--er-radius-sm); font-weight: 700; min-height: 40px; }
.modes [aria-pressed=true] { color: var(--er-primary-strong); background: var(--er-surface); box-shadow: var(--er-shadow-sm); }
.endpoints { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
.endpoints button { display: grid; justify-items: start; text-align: left; gap: 5px; padding: 10px 14px; border-radius: var(--er-radius-md); border: 1px solid var(--er-stroke-strong); min-width: 0; }
.endpoints span { display: flex; align-items: center; gap: 6px; font-size: .79rem; font-weight: 750; color: var(--er-text-muted); }
.endpoints i { display: grid; place-items: center; width: 20px; height: 20px; border-radius: 50%; font-style: normal; background: var(--er-bg-soft); }
.endpoints [aria-pressed=true] { border-color: var(--er-primary-strong); background: var(--er-primary-soft); box-shadow: inset 0 0 0 1px var(--er-primary-strong); }
.endpoints [aria-pressed=true] span { color: var(--er-primary-strong); }
.endpoints [aria-pressed=true] i { background: var(--er-primary-strong); color: var(--er-on-primary); }
.endpoints strong { font-weight: 800; font-variant-numeric: tabular-nums; }
.endpoints :disabled { color: var(--er-text-muted); cursor: default; }
.instruction { display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-block: 4px; font-size: .85rem; }
.reset { min-height: 36px; display: flex; gap: 3px; align-items: center; color: var(--er-primary-strong); font-size: .79rem; font-weight: 700; }
.reset:disabled { visibility: hidden; }
.flags { display: flex; justify-content: center; align-items: center; height: 7px; }
.month-grid button:disabled:not(.past,.pickup,.dropoff,.range) { color: var(--er-text-muted); background-color: var(--er-bg-soft); }
.month-grid button:disabled:not(.busy,.past) .mark { background: var(--er-stroke-strong); }
.month-grid button[aria-current] { text-decoration: none; box-shadow: inset 0 0 0 2px var(--er-primary-strong); }
.month-grid button[aria-current][aria-pressed=true] { box-shadow: inset 0 0 0 2px var(--er-on-primary); }
.period-footer { display: flex; align-items: center; gap: 12px; width: 100%; font-size: .83rem; }
.period-footer .v-btn { flex: 0 1 auto !important; min-width: 164px !important; }
.feedback, .preview { margin-right: auto; }
.preview { display: grid; gap: 4px; }
.summary-period { display: flex; flex-wrap: wrap; gap: 3px 14px; }
.summary-period .period-arrow { display: none; }
.price { font-size: 1.15rem; }
.price small { display: block; font-size: .75rem; color: var(--er-text-muted); }
@media (max-width: 959px) {
  .period-footer { display: grid; grid-template-columns: minmax(0,1fr) minmax(0,1fr); gap: 6px; }
  .period-footer.complete { grid-template-columns: 1fr auto; }
  .period-footer .v-btn { min-width: 0 !important; max-width: 100%; width: 100%; }
  .period-footer .preview { grid-column: 1 / -1; font-size: .76rem; }
  .summary-period { align-items: center; gap: 2px 6px; }
  .summary-period .period-arrow { display: inline-flex; }
  .period-label { position: absolute; clip-path: inset(50%); width: 1px; height: 1px; overflow: hidden; }
  .price { font-size: 1.02rem; }
  .feedback { font-size: .76rem; }
  .selection { min-height: 100px; }
}
@media (max-width: 479px) {
  .endpoints { gap: 5px; }
  .endpoints button { font-size: clamp(.74rem,3.55vw,.9rem); padding: 8px; }
  .endpoints span, .instruction { font-size: .77rem; }
  .period-footer .v-btn { font-size: .79rem; }
  .identity small { max-width: 38%; text-align: end; }
  .identity .v-select + small { max-width: 100%; }
}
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
.month-grid button.range { background: var(--er-primary-soft); border-color: var(--er-primary); }
.month-grid button[aria-pressed=true] { color: var(--er-on-primary); background: var(--er-primary-strong); border-color: transparent; }
.month-grid button[aria-pressed=true] .mark { background: currentColor; }
.free, .confirmed { --accent: var(--er-primary-strong); }
.partial, .pending_payment { --accent: #e48b22; }
.inUse { --accent: var(--er-secondary); }
.received, .no_show_pending { --accent: #c18a21; }
.busy, .blocked, .overdue { --accent: rgb(var(--v-theme-error)); }
.processing { --accent: #9474e1; }
.completed { --accent: #5294cf; }
.past, .cancelled, .expired, .uncollected { --accent: var(--er-text-muted); }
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
.day-ticks { position: relative; margin: 4px 18px 0; height: 28px; font-size: .78rem; }
.day-ticks span { position: absolute; transform: translateX(-50%); }
.calendar-status-skeleton { margin-block: 6px; }
.calendar-selection-skeleton { align-content: start; }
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
  .identity .listing-photo { width: 48px; --vehicle-photo-height: 38px; }
  .identity small { font-size: .66rem; }
  .identity .v-select + small { flex: 1 0 100%; text-align: end; }
  .modes button { padding: 6px 3px; font-size: .8rem; }
  .workspace { margin-top: 8px; gap: 12px; }
  nav h3 { font-size: .92rem; }
  nav .v-btn { padding-inline: 8px; }
}
</style>

<style>
.rental-picker .rental-panel-body { padding-block: 14px; scroll-padding-block: 10px; }
.rental-picker .rental-panel-header { padding-block: 10px; }
.rental-picker .rental-panel-footer { padding-block-start: 10px; padding-block-end: max(10px, env(safe-area-inset-bottom)); }
@media (min-width: 960px) and (max-height: 820px) {
  .rental-picker .rental-panel-header { padding-block: 5px; }
  .rental-picker .identity { margin-bottom: 6px; }
  .rental-picker .identity .listing-photo { --vehicle-photo-height: 36px; width: 52px; }
  .rental-picker .workspace { margin-top: 6px; }
  .rental-picker .month-grid button { height: 42px; }
  .rental-picker .month-grid { gap: 4px; }
  .rental-picker .legend { margin-top: 8px; }
  .rental-picker .selection { gap: 7px; padding-block: 10px; }
}
.vehicle-calendar .rental-panel-footer .v-btn:only-child { max-width: 100%; }
@media (max-width: 599px) {
  .vehicle-calendar .rental-panel-body { padding-block: 12px; }
  .vehicle-calendar .rental-panel-header h2 { font-size: 1.1rem; }
}
</style>
