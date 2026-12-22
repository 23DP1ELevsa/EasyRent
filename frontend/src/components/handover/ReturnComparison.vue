<template>
  <section class="comparison">
    <h3>{{ h.comparison }} · {{ state.handover }}</h3>
    <div v-if="Object.keys(delta).length > 0" class="metrics">
      <div v-for="(value, key) in delta" :key="key" :class="{ shortage: value < 0 }">
        <small>{{ key === 'km' ? h.distance : h[key] }}</small>
        <b>{{ value > 0 && key !== 'km' ? '+' : '' }}{{ value }} {{ key === 'km' ? 'km' : t('calendar.points') }}</b>
        <small v-if="value < 0">{{ h.shortage }}</small>
      </div>
    </div>
    <div v-if="missing.length > 0" class="warning">
      <b>{{ h.missingItems }}</b>
      <p>{{ missing.map(item => item.name || (h[item.key] + (item.count ? ' × ' + item.count : ''))).join(' · ') }}</p>
    </div>
    <div class="line heading">
      <span />
      <strong>{{ h.before }}</strong><strong>{{ h.after }}</strong>
    </div>
    <div v-for="key in keys" :key="key" class="line">
      <b>{{ key === 'damage' ? h.damagePhoto : h[key] }}</b>
      <div v-for="(side, index) in [before, fields]" :key="index">
        <small>{{ index ? h.after : h.before }}</small>
        <p>{{ display(side, key) }}</p>
      </div>
    </div>
    <p v-if="state.before.client?.damage">{{ h.oldDamage }} · {{ t('signing.nomnieks') }} · {{ state.before.client.damage }}</p>
    <p v-if="state.before.client?.notes">{{ h.before }} · {{ t('signing.nomnieks') }} · {{ state.before.client.notes }}</p>
    <template v-for="key in ['wear', 'excessDirt', 'violation']" :key="key">
      <p v-if="fields[key]"><b>{{ h[key] }}</b> · {{ fields[key] }}</p>
    </template>
    <div v-if="fields.claimAmount" class="warning">
      <b>{{ h.claim }} · {{ fields.claimAmount }} EUR</b>
      <p>{{ fields.claimReason }}</p>
      <small>{{ state.contract }} · {{ state.clauses[fields.clause]?.[locale] }}</small>
    </div>
    <template v-if="client">
      <h3>{{ t('signing.nomnieks') }}</h3>
      <p>{{ h.clientDamage }} · {{ client.damage || h.missing }}</p>
      <p>{{ h.notes }} · {{ client.notes || h.missing }}</p>
      <b v-if="client.objection" class="warning">{{ h.objected }}</b>
    </template>
    <p class="notice">{{ h.separate }}</p>
  </section>
</template>

<script setup>
  import { computed } from 'vue'
  import { useHandoverLocale } from './locale'
  import { differences } from './return'

  const props = defineProps({
    state: { type: Object, required: true },
    fields: { type: Object, required: true },
    client: { type: Object, default: null },
  })
  const { h, t, locale } = useHandoverLocale(true)
  const before = computed(() => props.state.before.owner)
  const keys = computed(() => {
    const { readings, conditions, equipment } = props.state.schema
    return [...readings, ...conditions, ...equipment, 'extras', 'notes']
  })
  const result = computed(() => differences(props.state.schema, before.value, props.fields))
  const delta = computed(() => result.value.delta)
  const missing = computed(() => result.value.missing)
  function display (side, key) {
    const value = side[key]
    if (key === 'extras') return value?.join(' · ') || '—'
    if (key !== 'keys' && props.state.schema.equipment.includes(key)) return h.value[value] || '—'
    return value ?? '—'
  }
</script>

<style scoped>
.comparison { display:grid; grid-template-columns:minmax(0,1fr); gap:8px; }
.line { display:grid; grid-template-columns: minmax(0,.85fr) repeat(2,minmax(0,1fr)); gap:12px; padding:8px 0; border-bottom:1px solid var(--er-stroke); }
.line b, small { color:var(--er-text-muted); }
.line small { display:none; }
h3, strong, .metrics b { color:var(--er-primary-strong); }
.metrics { display:flex; flex-wrap:wrap; gap:8px; margin-block:6px; }
.metrics div { flex:1 1 125px; background:var(--er-primary-soft); border-radius:var(--er-radius-md); padding:12px; }
.metrics b { display:block; font-size:1.15rem; }
.warning, .notice { padding:12px; border-radius:var(--er-radius-md); background:var(--er-bg-soft); }
.warning { border-inline-start:4px solid rgb(var(--v-theme-warning)); }
.metrics .shortage { background:rgba(var(--v-theme-warning),.13); }
p { white-space:pre-line; }
@media (max-width:599px) {
  .line { grid-template-columns:minmax(0,1fr); gap:6px; }
  .line small { display:block; }
  .line > div { background:var(--er-bg-soft); padding:6px 10px; border-radius:8px; }
  .line > div:last-child { background:var(--er-primary-soft); }
  .heading { display:none; }
}
</style>
