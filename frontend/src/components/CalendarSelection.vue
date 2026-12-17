<template>
  <section class="selection" tabindex="-1">
    <template v-if="day && active">
      <div class="day-heading">
        <v-btn
          :aria-label="t('calendar.chooseDate')"
          class="back"
          icon="mdi-arrow-up"
          size="small"
          variant="text"
          @click="$emit('back')"
        />
        <b>{{ formatDate(date) }}</b>
        <span v-if="now >= day.start && now < day.end">{{ t('calendar.now') }} · {{ clock(now) }}</span>
      </div>
      <div :aria-label="t('calendar.slots')" class="timeline">
        <div class="track">
          <span v-for="[a,b] in day.free" :key="a" class="free" :style="bar(a,b)" />
          <span v-for="[a,b] in day.temporary" :key="a" class="hold" :style="bar(a,b)" />
          <span class="hold" :style="bar(now,earliest)" />
          <span class="past" :style="bar(day.start,now)" />
          <span v-if="start && end > start" class="chosen" :style="bar(start,end)" />
          <i v-if="start" class="pin" :style="{ left: percent(start) }" />
          <i v-if="end" class="pin" :style="{ left: percent(end) }" />
          <i v-if="now >= day.start && now < day.end" class="now" :style="{ left: percent(now) }" />
          <button
            v-for="[a,b] in windows"
            :key="'pick-' + a"
            :aria-label="slotLabel(a,b)"
            :style="bar(a, returning && b > a ? b : b + minute)"
            :title="slotLabel(a,b)"
            type="button"
            @click="$emit('suggest', returning ? b : a)"
          />
        </div>
        <div class="ticks"><span v-for="tick in ticks" :key="tick" :style="{ left: percent(tick) }">{{ clock(tick).slice(0,5) }}</span></div>
      </div>
      <div class="key">
        <span class="free">{{ t('calendar.free') }}</span>
        <span class="busy">{{ t('calendar.busy') }}</span>
        <span v-if="day.temporary?.length || (earliest > day.start && now < day.end)" class="hold">{{ t('calendar.temporary') }}</span>
        <span v-if="now > day.start" class="past">{{ t('calendar.past') }}</span>
      </div>
      <div class="slots">
        <button
          v-for="[a,b] in windows"
          :key="a"
          class="slot"
          type="button"
          @click="$emit('suggest', returning ? b : a)"
        >
          <v-icon :icon="returning ? 'mdi-clock-end' : 'mdi-clock-start'" size="16" />
          {{ slotLabel(a,b) }}
        </button>
      </div>
      <RentalTimePicker v-model="field" :title="hint" :windows="windows" />
    </template>
    <div v-else class="empty-selection">
      <v-icon icon="mdi-calendar-month-outline" size="38" />
      <strong>{{ hint }}</strong>
      <span v-if="lead">{{ t('calendar.lead', { n: lead }) }}</span>
    </div>
    <p v-if="problem" class="text-error" role="alert">{{ problem }}</p>
    <v-btn v-if="problem === t('calendar.error')" size="small" variant="text" @click="$emit('retry')">{{ t('rental.retry') }}</v-btn>
  </section>
</template>
<script setup>
  import { computed } from 'vue'
  import { useLocale } from '@/stores/locale'
  import { clock, formatDate, instant, minute } from '@/utils/calendar'
  import RentalTimePicker from './RentalTimePicker.vue'

  const props = defineProps({
    day: Object, date: String, active: Boolean, returning: Boolean, windows: Array, hint: String,
    problem: String, now: Number, earliest: Number, start: Number, end: Number, lead: Number,
  })
  const field = defineModel({ type: Object, required: true })
  defineEmits(['suggest', 'retry', 'back'])
  const { t } = useLocale()
  const ticks = computed(() => [props.day.start, ...['06:00', '12:00', '18:00'].map(time => +instant({ date: props.date, time })), props.day.end])
  function percent (ms) {
    return 100 * (ms - props.day.start) / (props.day.end - props.day.start) + '%'
  }
  function bar (a, b) {
    const { start, end } = props.day
    return { left: percent(Math.max(a, start)), width: Math.max(0, Math.min(b, end) - Math.max(a, start)) * 100 / (end - start) + '%' }
  }
  function slotLabel (a, b) {
    if (props.returning) return t('calendar.availableUntil', { time: clock(b) })
    const until = b + minute
    return clock(a) + ' – ' + clock(until) + (until === props.day.end ? ' (+1)' : '')
  }
</script>
<style scoped>
.selection { min-width: 0; display: flex; flex-direction: column; gap: 10px; padding: 16px; border-radius: var(--er-radius-md); background: var(--er-bg-soft); outline: none; font-size: .88rem; }
.day-heading, .slots, .key { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.day-heading { justify-content: space-between; }
.day-heading b { font-size: 1.05rem; }
.day-heading .back { margin-right: -2px; }
.day-heading .back + b { margin-right: auto; }
@media (min-width: 960px) { .day-heading .back { display: none; } }
.day-heading span, .key { font-size: .74rem; color: var(--er-text-muted); }
.track { position: relative; overflow: hidden; border-radius: 7px; height: 24px; background: var(--busy); }
.track span, .track i, .track button { position: absolute; inset-block: 0; }
.track button { min-width: 1px; cursor: pointer; }
.track button:hover, .track button:focus-visible { box-shadow: inset 0 0 0 2px var(--er-text); }
.selection { --busy: repeating-linear-gradient(120deg, rgba(var(--v-theme-error), .56) 0 3px, rgba(var(--v-theme-error), .22) 3px 6px); }
.key span { display: inline-flex; align-items: center; gap: 4px; }
.key span::before { content: ''; width: 10px; height: 10px; border-radius: 3px; }
.track .free, .key .free::before { background: var(--er-primary); }
.key .busy::before { background: var(--busy); }
.track .hold, .key .hold::before { background: #e7a334; }
.track .past, .key .past::before { background: var(--er-text-muted); }
.track .chosen { inset-block: 8px; background: var(--er-text); border-block: 1px solid var(--er-surface); }
.track .pin, .track .now { width: 4px; transform: translateX(-50%); background: var(--er-text); box-shadow: 0 0 0 1px var(--er-surface); }
.track .now { background: var(--er-surface); width: 2px; box-shadow: 0 0 0 1px var(--er-text); }
.ticks { position: relative; height: 16px; margin: 3px 16px 0; font-size: .68rem; }
.ticks span { position: absolute; transform: translateX(-50%); }
.slots { max-height: 88px; overflow-y: auto; }
.slot { display: inline-flex; align-items: center; gap: 4px; border-radius: 99px; padding: 6px 10px; background: var(--er-surface); color: var(--er-primary-strong); min-height: 36px; font-size: .79rem; font-weight: 800; }
.empty-selection { margin: auto; display: grid; justify-items: center; gap: 10px; text-align: center; padding: 22px 10px; color: var(--er-text-muted); }
.empty-selection strong { font-size: 1rem; color: var(--er-text); }
.empty-selection .v-icon { color: var(--er-primary-strong); }
@media (max-width: 479px) { .selection { padding: 12px 8px; } }
</style>
