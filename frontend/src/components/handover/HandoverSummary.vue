<template>
  <div class="summary">
    <article class="vehicle">
      <small>{{ state.contract }} · #{{ state.booking }}</small>
      <h3>{{ vehicle.marka }} {{ vehicle.modelis }}</h3>
      <p>{{ [typeLabel(vehicle.veids), vehicle.registracijas_numurs, attributeLabel(normalizeVehicleField(vehicle.degvielas_veids))].filter(Boolean).join(' · ') }}</p>
    </article>
    <div class="pair">
      <div v-for="(person, role) in state.parties" :key="role">
        <small>{{ t('signing.' + role) }}</small>
        <b>{{ person.name }}</b>
        <div v-for="value in [person.registration, person.email, person.phone].filter(Boolean)" :key="value">{{ value }}</div>
      </div>
    </div>
    <dl>
      <div v-for="key in times" :key="key">
        <dt>{{ h[key] }}</dt><dd>{{ actTime(state[key]) }}</dd>
      </div>
      <div v-if="!general">
        <dt>{{ h.location }}</dt><dd>{{ fields.location || h.missing }}</dd>
      </div>
    </dl>
    <template v-if="state.returning">
      <small>{{ deviceZone }} · {{ state.handover }}</small>
      <strong v-if="timing">{{ timing === 'overdue' ? t('calendar.overdue') : h[timing] }}</strong>
      <ReturnComparison v-if="!general" :client="client" :fields="fields" :state="state" />
    </template>
    <small v-else>{{ deviceZone }} · {{ state.actual ? h.started : h.after }}</small>
    <p v-if="state.early && state.available" class="early">{{ h.earlyInfo }}</p>
    <template v-if="!general && !state.returning">
      <template v-for="(group, key) in groups" :key="key">
        <h3>{{ h[key] }}</h3>
        <dl>
          <div v-for="name in group" :key="name">
            <dt>{{ h[name] }}</dt>
            <dd>{{ display(name) }}</dd>
          </div>
          <div v-if="key === 'equipment' && fields.extras?.length">
            <dt>{{ h.extras }}</dt>
            <dd>{{ fields.extras.join(' · ') }}</dd>
          </div>
        </dl>
      </template>
      <h3>{{ h.notes }}</h3>
      <p>{{ t('signing.iznomatajs') }} · {{ fields.notes || h.missing }}</p>
      <template v-if="client">
        <p>{{ t('signing.nomnieks') }} · {{ client.notes || h.missing }}</p>
        <p>{{ h.clientDamage }} · {{ client.damage || h.missing }}</p>
      </template>
    </template>
  </div>
</template>

<script setup>
  import { computed } from 'vue'
  import { normalizeVehicleField, useVehicleLabels } from '@/utils/vehicleLabels'
  import { useHandoverLocale } from './locale'
  import { actTime, returnTiming } from './return'
  import ReturnComparison from './ReturnComparison.vue'

  const props = defineProps({
    state: { type: Object, required: true },
    fields: { type: Object, required: true },
    client: { type: Object, default: null },
    general: Boolean,
  })
  const { t, h } = useHandoverLocale(props.state.returning)
  const deviceZone = Intl.DateTimeFormat().resolvedOptions().timeZone
  const times = computed(() => ['planned', 'end', 'started', 'actual', 'signedAt'].filter(key => props.state[key]))
  const timing = computed(() => returnTiming(props.state))
  const { typeLabel, attributeLabel } = useVehicleLabels()
  const vehicle = computed(() => props.state.vehicle)
  const groups = computed(() => ({
    inspection: [...props.state.schema.readings, ...props.state.schema.conditions],
    equipment: props.state.schema.equipment,
  }))

  function display (name) {
    const value = props.fields[name]
    if (value == null || value === '') return h.value.missing
    return props.state.schema.equipment.includes(name) && name !== 'keys' ? h.value[value] : value
  }
</script>

<style scoped>
.summary { display:grid; grid-template-columns:minmax(0,1fr); gap:10px; font-size:.92rem; }
.vehicle { background:var(--er-primary-soft); border-radius:var(--er-radius-md); padding:14px; }
h3 { font-size:1.04rem; color:var(--er-primary-strong); }
.pair { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr)); gap:8px; }
.pair > div { background:var(--er-bg-soft); padding:12px; border-radius:var(--er-radius-md); font-size:.85rem; }
small, dt { display:block; color:var(--er-text-muted); }
dl > div { display:flex; flex-wrap:wrap; justify-content:space-between; gap:4px 12px; padding:6px 0; border-bottom:1px solid var(--er-stroke); }
dd { font-weight:600; }
dd, p { white-space:pre-line; }
.early { border-inline-start:3px solid rgb(var(--v-theme-warning)); padding:6px 10px; }
</style>
