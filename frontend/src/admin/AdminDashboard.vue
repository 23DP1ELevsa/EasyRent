<template>
  <div v-if="data" class="admin-dashboard">
    <div class="metric-grid">
      <section v-for="group in metrics" :key="group.key" class="metric">
        <div class="metric-top">
          <v-icon color="primary" :icon="group.icon" size="19" />
          {{ label(group.key) }}
        </div>
        <RouterLink v-for="item in group.items" :key="item.title" class="metric-row" :to="item.to">
          <span>{{ item.title }}</span><strong>{{ number(item.count) }}</strong>
        </RouterLink>
      </section>
    </div>

    <section class="dashboard-panel attention">
      <div class="dashboard-panel__head">
        <h2><v-icon icon="mdi-bell-badge-outline" size="20" /> {{ label('attention') }}</h2>
      </div>
      <div class="attention-grid">
        <RouterLink v-for="item in attention" :key="item.title" class="attention-item" :to="item.to">
          <b :class="{ flagged: item.count > 0 }">{{ number(item.count) }}</b>
          <span>{{ item.title }}</span>
          <v-icon icon="mdi-chevron-right" size="17" />
        </RouterLink>
      </div>
    </section>

    <div class="dashboard-columns trends">
      <section v-for="chart in charts" :key="chart.title" class="dashboard-panel">
        <div class="dashboard-panel__head">
          <h2>{{ label(chart.title) }}</h2>
          <strong>{{ number(chart.total) }}</strong>
        </div>
        <div v-if="chart.title === 'payments'" :aria-label="label('payment.mode')" class="chart-modes" role="group">
          <button
            v-for="key in modes"
            :key="key"
            :aria-pressed="mode === key"
            type="button"
            @click="mode = key"
          >
            {{ label(key) }}
          </button>
        </div>
        <div :aria-label="label(chart.title)" class="chart" role="group">
          <div aria-hidden="true" class="chart-axis"><span>{{ number(chart.max) }}</span><span>0</span></div>
          <div
            class="chart-bars"
            :class="`chart-bars--${chart.color}`"
            :style="{ '--days': data.series.length }"
            @pointerdown="chooseDay"
            @pointerleave="selectedDay = null"
            @pointermove="chooseDay"
          >
            <span v-for="(sample, index) in data.series" :key="sample.date" class="chart-bar-slot" :class="{ selected: selectedDay === index }">
              <span class="chart-bar" :style="{ height: `${(sample[chart.field] || 0) / chart.max * 100}%` }">
                <span class="chart-value">{{ date(sample.date, false) }} · {{ number(sample[chart.field]) }}</span>
              </span>
            </span>
          </div>
        </div>
        <div v-if="point" class="chart-dates selected-date">
          <span>{{ date(point.date, false) }}</span><strong>{{ number(point[chart.field]) }}</strong>
        </div>
        <div v-else aria-hidden="true" class="chart-dates">
          <span v-for="day in axisDays" :key="day">{{ date(day, false) }}</span>
        </div>
      </section>
    </div>

    <section class="dashboard-panel money-panel">
      <div class="dashboard-panel__head"><h2>{{ label('funds') }}</h2></div>
      <div class="funds-grid">
        <div v-for="key in modes" :key="key">
          <RouterLink :to="{ path: sectionPath('payments'), query: { mode: key, status: 'apstiprinats', from: data.series[0]?.date, to: data.series.at(-1)?.date } }">
            {{ label(key) }} <v-icon icon="mdi-arrow-top-right" size="15" />
          </RouterLink>
          <div v-for="(title, field) in amounts" :key="field" class="metric-row">
            <span>{{ label(title) }}</span>
            <b>{{ formatPrice((data.money?.[key]?.[field] || 0) / 100) }}</b>
          </div>
        </div>
      </div>
      <p class="money-note">{{ label('fundsNote') }}</p>
    </section>

    <div class="dashboard-columns">
      <section class="dashboard-panel">
        <div class="dashboard-panel__head">
          <h2>{{ label('recentBookings') }}</h2>
          <v-btn
            :aria-label="label('bookings')"
            icon="mdi-arrow-right"
            size="small"
            :to="sectionPath('bookings')"
            variant="text"
          />
        </div>
        <p v-if="data.recent_bookings.length === 0" class="empty-list">{{ label('empty') }}</p>
        <ul v-else class="recent-list">
          <li v-for="booking in data.recent_bookings" :key="booking.rezervacija_id">
            <div class="recent-icon"><v-icon icon="mdi-calendar-outline" size="18" /></div>
            <div class="recent-text"><RouterLink :to="recordLink('bookings', booking.rezervacija_id)"><strong>{{ vehicleName(booking.transporta_snapshot ?? booking.transportlidzeklis) || '—' }}</strong></RouterLink><span>#{{ booking.rezervacija_id }} · {{ date(booking.izveides_datums) }} · {{ format(booking.lifecycle, 'lifecycle') }}</span></div>
            <v-chip :color="stateColor(booking.apmaksas_statuss)" size="small" variant="tonal">{{ status(booking.apmaksas_statuss) }}</v-chip>
          </li>
        </ul>
      </section>
      <section class="dashboard-panel">
        <div class="dashboard-panel__head">
          <h2>{{ label('recentActions') }}</h2>
          <v-btn
            :aria-label="label('audit')"
            icon="mdi-arrow-right"
            size="small"
            :to="sectionPath('audit')"
            variant="text"
          />
        </div>
        <p v-if="data.recent_actions.length === 0" class="empty-list">{{ label('empty') }}</p>
        <ul v-else class="recent-list">
          <li v-for="action in data.recent_actions" :key="action.darbiba_id">
            <div class="recent-icon"><v-icon icon="mdi-shield-check-outline" size="18" /></div>
            <div class="recent-text"><RouterLink :to="recordLink('audit', action.darbiba_id)"><strong>{{ status(action.darbiba) }}</strong></RouterLink><span>{{ format(action.administrator, 'person') }} · {{ date(action.created_at) }}</span></div>
            <span class="recent-target">#{{ action.objekta_id }}</span>
          </li>
        </ul>
      </section>
    </div>
  </div>
</template>

<script setup>
  import { computed, ref } from 'vue'
  import { stateColor, useAdminFormat } from './format'
  import { recordLink, sectionPath, vehicleName } from './sections'

  const props = defineProps({ data: { type: Object, required: true } })
  const { label, status, format, date, number, formatPrice } = useAdminFormat()

  const modes = ['live', 'test', 'legacy']
  const mode = ref('live')
  const selectedDay = ref(null)
  const point = computed(() => props.data.series[selectedDay.value])
  function chooseDay (event) {
    const bounds = event.currentTarget.getBoundingClientRect()
    const index = Math.floor((event.clientX - bounds.left) / bounds.width * props.data.series.length)
    selectedDay.value = Math.max(0, Math.min(props.data.series.length - 1, index))
  }
  const amounts = computed(() => ({
    rental_cents: 'deposit.rental', deposit_cents: 'deposits', refunded_cents: 'deposit.returned',
    ...(modes.some(key => props.data.money?.[key]?.unallocated_cents) ? { unallocated_cents: 'unallocated' } : {}),
  }))

  function metricLink (key, count, section, query = {}) {
    return { title: label(key), count, to: { path: sectionPath(section), query } }
  }

  function rental (lifecycle) {
    return metricLink('calendar.' + lifecycle, props.data.lifecycle?.[lifecycle], 'bookings', { lifecycle })
  }

  const metrics = computed(() => {
    const d = props.data
    return [
      { key: 'users', icon: 'mdi-account-group-outline', items: [
        metricLink('clients', d.roles.klients, 'users', { role: 'klients', status: 'current' }),
        metricLink('providers', d.roles.pakalpojumu_sniedzejs, 'users', { role: 'pakalpojumu_sniedzejs', status: 'current' }),
        metricLink('activeRestrictions', d.active_restrictions, 'users', { status: 'restricted' }),
      ] },
      { key: 'vehicles', icon: 'mdi-car-outline', items: [
        metricLink('totalVehicles', d.vehicles, 'vehicles'), metricLink('activeVehicles', d.active_vehicles, 'vehicles', { visibility: 'listed' }),
        metricLink('hiddenVehicles', d.hidden_vehicles, 'vehicles', { visibility: 'hidden' }),
      ] },
      { key: 'bookings', icon: 'mdi-calendar-check-outline', items: [
        rental('upcoming'), rental('inUse'), rental('completed'),
      ] },
      { key: 'lifecycle', icon: 'mdi-calendar-alert', items: [
        rental('cancelled'), rental('no_show_pending'), rental('no_show'),
      ] },
    ]
  })

  const attention = computed(() => {
    const d = props.data
    return [
      metricLink('openClaims', d.open_claims, 'claims', { status: 'open' }),
      metricLink('disputes', d.disputes, 'claims', { status: 'disputes' }),
      metricLink('urgent', d.urgent, 'claims', { status: 'urgent' }),
      rental('overdue'), metricLink('refund', d.refund_errors, 'bookings', { issue: 'refund' }),
      metricLink('finance', d.financial_errors, 'bookings', { issue: 'finance' }),
      metricLink('openReports', d.open_reports, 'reports', { status: 'open' }),
      metricLink('conflict', d.conflicts, 'bookings', { issue: 'conflict' }),
      metricLink('awaiting', d.awaiting_deposits, 'deposits', { status: 'awaiting_return' }),
    ]
  })

  const charts = computed(() => [
    { field: 'registrations', title: 'newRegistrations', color: 'primary' },
    { field: 'bookings', title: 'bookings', color: 'info' },
    { field: mode.value, title: 'payments', color: 'primary' },
  ].map(chart => {
    const values = props.data.series.map(sample => Number(sample[chart.field] || 0))
    return { ...chart, max: Math.max(1, ...values), total: values.reduce((a, b) => a + b, 0) }
  }))

  const axisDays = computed(() => {
    const series = props.data.series
    return series.length > 0 ? [series[0].date, series[Math.floor((series.length - 1) / 2)].date, series.at(-1).date] : []
  })
</script>

<style scoped>
.admin-dashboard { display: grid; gap: 14px; font-variant-numeric: tabular-nums; }
.metric-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
.metric, .dashboard-panel { background: rgb(var(--v-theme-surface)); border: 1px solid var(--er-stroke); border-radius: 16px; }
.metric { min-height: 126px; padding: 15px 17px; }
.metric-top { display: flex; align-items: center; gap: 9px; color: var(--er-text-muted); font-weight: 750; font-size: .78rem; line-height: 1.25; }
.metric-top .v-icon { flex-shrink: 0; }
.dashboard-columns { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
.dashboard-panel { min-width: 0; padding: 16px 18px; }
.dashboard-panel__head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 14px; }
.dashboard-panel__head h2 { font: 680 1.05rem/1.25 var(--er-display-font); }
.chart { display: flex; gap: 10px; height: 108px; margin-top: auto; }
.chart-axis { display: flex; flex-direction: column; justify-content: space-between; color: var(--er-text-muted); font-size: .7rem; min-width: 18px; }
.chart-bars { flex: 1; display: grid; grid-template-columns: repeat(var(--days), minmax(0, 1fr)); gap: min(.15vw, 2px); border-bottom: 1px solid var(--er-stroke); background: repeating-linear-gradient(to bottom, var(--er-stroke) 0 1px, transparent 1px 33.33%); }
.chart-bar-slot { display: flex; align-items: flex-end; justify-content: center; min-width: 0; }
.chart-bar { width: 100%; min-height: 1px; border-radius: 3px 3px 0 0; background: rgb(var(--v-theme-primary)); opacity: .85; }
.chart-value { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
.chart-bars--info .chart-bar { background: rgb(var(--v-theme-info)); }
.chart-dates { display: flex; justify-content: space-between; gap: 6px; padding-left: 28px; margin-top: 8px; color: var(--er-text-muted); font-size: .67rem; }
.recent-list { list-style: none; padding: 0; }
.recent-list li { display: flex; align-items: center; gap: 10px; min-height: 54px; border-top: 1px solid var(--er-stroke); padding: 8px 0; }
.recent-icon { display: grid; place-items: center; flex: 0 0 33px; height: 33px; border-radius: 9px; color: rgb(var(--v-theme-primary)); background: var(--er-bg-soft); }
.recent-text { min-width: 0; display: grid; gap: 3px; flex: 1; overflow-wrap: anywhere; font-size: .82rem; }
.recent-text span, .recent-target, .empty-list { color: var(--er-text-muted); font-size: .75rem; }
.admin-dashboard a { color: inherit; text-decoration: none; }
.admin-dashboard a:hover { color: var(--er-primary-strong); text-decoration: underline; }
.metric-top { margin-bottom: 10px; }
.metric-row, .attention-item { display: flex; align-items: center; gap: 10px; font-size: .83rem; line-height: 1.3; }
.metric-row { justify-content: space-between; padding-block: 4px; overflow-wrap: anywhere; }
.metric-row strong { font: 720 1.05rem var(--er-display-font); }
.attention-grid, .trends, .funds-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px 14px; }
.attention-item { border-radius: 9px; background: var(--er-bg-soft); padding: 6px 9px; }
.attention-item b { min-width: 29px; text-align: center; padding: 5px 3px; border-radius: 7px; color: var(--er-text-muted); }
.attention-item .flagged { background: rgba(var(--v-theme-error), .11); color: rgb(var(--v-theme-error)); }
.attention-item .v-icon { margin-inline-start: auto; }
.trends section { display: flex; flex-direction: column; }
.chart-bar-slot.selected { background: rgba(var(--v-theme-primary), .15); }
.selected-date { color: var(--er-primary-strong); }
.chart-modes { display: flex; gap: 5px; flex-wrap: wrap; margin-bottom: 12px; }
.chart-modes button { border-radius: 6px; background: var(--er-bg-soft); padding: 6px 8px; font-size: .72rem; }
.chart-modes button[aria-pressed=true] { color: var(--er-primary-strong); background: rgba(var(--v-theme-primary), .13); font-weight: 700; }
.funds-grid > div { background: var(--er-bg-soft); padding: 12px; border-radius: 10px; }
.funds-grid a { display: block; color: var(--er-primary-strong); font-size: .85rem; font-weight: 700; margin-bottom: 6px; }
.money-note { color: var(--er-text-muted); font-size: .76rem; margin-top: 12px; }
@media (max-width: 1199px) {
  .metric-grid, .attention-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .dashboard-panel { padding: 13px; }
}
@media (max-width: 840px), (min-width: 960px) and (max-width: 1090px) {
  .trends, .funds-grid { grid-template-columns: 1fr; }
  .chart { height: 85px; }
}
@media (max-width: 600px) {
  .dashboard-columns, .attention-grid { grid-template-columns: 1fr; }
  .metric-grid { gap: 8px; }
  .metric { padding: 10px; }
  .metric-row { font-size: .76rem; gap: 4px; }
  .metric-top { gap: 5px; overflow-wrap: anywhere; }
  .metric-top .v-icon { display: none; }
  .recent-list li { flex-wrap: wrap; }
  .recent-icon { display: none; }
}
</style>
