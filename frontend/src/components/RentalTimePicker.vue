<template>
  <div class="time-picker">
    <div class="time-line">
      <strong>{{ title }}</strong>
      <TimeField
        :aria-label="title"
        class="manual-time"
        density="compact"
        hide-details
        :model-value="field.time"
        variant="outlined"
        @update:model-value="typeTime"
      />
    </div>
    <div :aria-label="t('calendar.hour')" class="hours" role="group">
      <button
        v-for="choice in hours"
        :key="choice.number + choice.late"
        :aria-pressed="choice === selected"
        :data-hour="choice.number"
        :disabled="choice.ranges.length === 0"
        type="button"
        @click="chooseHour(choice)"
      >{{ choice.number }}<small v-if="choice.repeated">{{ choice.late ? '²' : '¹' }}</small></button>
    </div>
    <div :aria-label="t('calendar.minute')" class="minutes" role="group">
      <span>{{ t('calendar.minute') }}</span>
      <button
        v-for="n in [0,15,30,45]"
        :key="n"
        :aria-pressed="field.time.slice(3) === two(n)"
        :data-minute="two(n)"
        :disabled="!allowed(selected,n)"
        type="button"
        @click="chooseMinute(n)"
      >{{ two(n) }}</button>
    </div>
    <v-checkbox
      v-if="selected?.repeated"
      v-model="field.late"
      density="compact"
      hide-details
      :label="t('rental.second')"
    />
  </div>
</template>
<script setup>
  import { computed } from 'vue'
  import { useLocale } from '@/stores/locale'
  import { hourChoices, two } from '@/utils/calendar'
  import TimeField from './TimeField.vue'

  const props = defineProps({ title: String, windows: { type: Array, required: true } })
  const field = defineModel({ type: Object, required: true })
  const { t } = useLocale()
  const hours = computed(() => hourChoices(field.value.date, props.windows))
  const selected = computed(() => hours.value.find(choice => choice.number === field.value.time.slice(0, 2) && choice.late === field.value.late))
  function allowed (choice, n) {
    return choice?.ranges.some(([a, b]) => a <= n && n <= b)
  }
  function chooseHour (choice) {
    const n = Number(field.value.time.slice(3))
    const minutes = allowed(choice, n) ? n : choice.ranges[0][0]
    field.value = { ...field.value, time: choice.number + ':' + two(minutes), late: choice.late }
  }
  function chooseMinute (n) {
    field.value = { ...field.value, time: selected.value.number + ':' + two(n) }
  }
  function typeTime (time) {
    field.value = { ...field.value, time, late: field.value.late && time.slice(0, 2) === field.value.time.slice(0, 2) }
  }
</script>
<style scoped>
.time-picker { display: grid; gap: 10px; font-variant-numeric: tabular-nums; }
.time-line, .minutes { display: flex; align-items: center; gap: 6px; justify-content: space-between; }
.manual-time { flex: 0 0 98px; }
.manual-time :deep(input) { text-align: center; font-size: 17px; font-weight: 800; }
.hours { display: grid; grid-template-columns: repeat(6,minmax(0,1fr)); gap: 5px; }
button { min-height: 38px; border-radius: 10px; border: 1px solid var(--er-stroke); background: var(--er-surface); font-weight: 750; cursor: pointer; }
button:disabled { background: transparent; opacity: .46; text-decoration: line-through; cursor: default; }
button:enabled:hover { border-color: var(--er-primary-strong); }
button[aria-pressed=true]:enabled { background: var(--er-primary-strong); color: var(--er-on-primary); border-color: transparent; }
.minutes button { flex: 1; }
.minutes span { font-size: .8rem; color: var(--er-text-muted); }
@media (max-width: 959px) { button { min-height: 43px; } }
</style>
