<template>
  <div class="metrics surface">
    <RouterLink v-for="[key, icon, label, value, tab] in metrics" :key="label" :to="sectionLink(route, key, tab)">
      <v-icon :icon="icon" size="22" />
      <strong v-if="value != null">{{ value }}</strong>
      <v-progress-circular v-else-if="!favorites?.failed" indeterminate size="18" />
      <strong v-else>—</strong>
      <span>{{ t(label) }}</span>
    </RouterLink>
  </div>
  <section v-if="identity?.is_demo" class="surface account-panel verification">
    <v-avatar color="primary" icon="mdi-card-account-details-outline" variant="tonal" />
    <div>
      <h2>{{ t('identity.title') }}</h2>
      <span>DEMO · {{ t('identity.' + identity.status) }}</span>
    </div>
    <v-btn color="primary" rounded="pill" :to="sectionLink(route, 'identity')" variant="tonal">
      {{ identity.status === 'verified' ? t('identity.details') : t('identity.start') }}
    </v-btn>
  </section>
  <v-alert v-if="!provider && favorites?.failed" type="error" variant="tonal">
    {{ t('favorites.error') }} <v-btn variant="text" @click="retryFavorites">{{ t('favorites.retry') }}</v-btn>
  </v-alert>
  <div v-if="provider" class="quick">
    <v-btn color="primary" prepend-icon="mdi-plus" rounded="pill" @click="emit('add')">{{ t('dashboard.add') }}</v-btn>
    <v-btn
      v-for="[key, label] in shortcuts"
      :key="key"
      rounded="pill"
      :to="sectionLink(route, key)"
      variant="tonal"
    >{{ t('dashboard.' + label) }}</v-btn>
  </div>
  <ReservationCard
    v-if="!provider && groups.pending.length > 0"
    compact
    :item="groups.pending[0]"
    @resume="emit('resume', $event)"
    @sync="emit('sync')"
  />
  <template v-if="next.length > 0">
    <h2>{{ t(groups.upcoming.length > 0 ? 'dashboard.next' : 'dashboard.current') }}</h2>
    <ReservationCard
      v-for="item in next"
      :key="item.rezervacija_id"
      compact
      :item="item"
      :provider="provider"
    />
  </template>
  <div v-else-if="groups.pending.length === 0" class="surface empty">
    <v-icon color="primary" icon="mdi-calendar-blank-outline" size="40" />
    <p>{{ t(groups.history.length > 0 ? 'profile.reservations.noActive' : 'profile.reservations.empty') }}</p>
  </div>
  <RouterLink v-if="provider" class="surface volume" :to="sectionLink(route, 'statistics')">
    <v-icon icon="mdi-flask-outline" />{{ t('payment.testVolume') }} <b>{{ formatPrice(groups.testVolume) }}</b>
  </RouterLink>
</template>

<script setup>
  import { computed, watch } from 'vue'
  import { useRoute } from 'vue-router'
  import { syncCurrentUser } from '@/services/auth'
  import { favorites, retryFavorites } from '@/stores/favorites'
  import { useLocale } from '@/stores/locale'
  import { isVehicleAvailable } from '@/utils/rentalPricing'
  import ReservationCard from './ReservationCard.vue'
  import { sectionLink } from './sections'

  const props = defineProps({ identity: { type: Object, default: null }, groups: { type: Object, required: true }, provider: Boolean, vehicles: { type: Array, default: () => [] } })
  const emit = defineEmits(['add', 'resume', 'sync'])
  const route = useRoute()
  const { t, formatPrice } = useLocale()
  watch(() => props.identity, (identity, _, cleanup) => {
    if (identity?.status !== 'pending') return
    const remaining = Date.parse(identity.expires_at) - Date.parse(identity.server_time)
    if (!Number.isFinite(remaining)) return
    const timer = setTimeout(() => syncCurrentUser(), Math.max(0, remaining) + 250)
    cleanup(() => clearTimeout(timer))
  }, { immediate: true })
  const shortcuts = [['reservations', 'view'], ['calendar', 'open'], ['vehicles', 'fleet']]
  const metrics = computed(() => [
    ...(props.provider
      ? [
        ['vehicles', 'mdi-car-multiple', 'dashboard.vehicles', props.vehicles.length],
        ['vehicles', 'mdi-car-clock', 'dashboard.available', props.vehicles.filter(v => isVehicleAvailable(v)).length],
      ]
      : []),
    ['reservations', 'mdi-calendar-check-outline', 'dashboard.active', props.groups.active.length, 'active'],
    ['reservations', 'mdi-clock-outline', 'profile.stats.awaitingPayment', props.groups.pending.length, 'pending'],
    ...(props.provider ? [] : [['favorites', 'mdi-heart-outline', 'favorites.title', favorites.value?.ready ? favorites.value.ids.size : null]]),
  ])
  const next = computed(() => {
    const { upcoming, active } = props.groups
    return (upcoming.length > 0 ? upcoming : active).slice(0, props.provider ? 2 : 1)
  })
</script>
<style scoped>
.verification { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.verification > div:not(.v-avatar) { flex: 1 1 200px; }
.verification span { font-size: .9rem; color: var(--er-text-muted); }
.metrics { display: flex; padding: 20px 0; }
a { text-decoration: none; }
.metrics a { flex: 1 1 0; display: grid; align-content: start; justify-items: start; gap: 4px; padding: 0 clamp(16px, 2.2vw, 30px); }
.metrics a + a { border-left: 1px solid var(--er-stroke); }
.metrics .v-icon { color: var(--er-primary-strong); }
.metrics strong { font: 800 2rem var(--er-display-font); }
.metrics span { font-size: .9rem; font-weight: 650; color: var(--er-text-muted); }
.metrics a:hover span, .volume:hover { color: var(--er-primary-strong); }
.quick, .volume { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.quick .v-btn { flex: 1 1 auto; }
.volume { padding: 16px 20px; font-size: .9rem; }
.volume b { margin-left: auto; font-size: 1.15rem; }
.empty { padding: 28px 14px; display: grid; justify-items: center; gap: 10px; }
@media (max-width: 620px) {
  .metrics { padding: 14px 0; }
  .metrics a { padding-inline: 5px; justify-items: center; text-align: center; }
  .metrics span { font-size: .8rem; }
  .metrics strong { font-size: 1.55rem; }
  .metrics:has(a:nth-child(4)) { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px 0; }
  .metrics a:nth-child(3):not(:last-child) { border: 0; }
  .metrics:has(a:nth-child(4)) a { grid-template-columns: auto auto; justify-content: center; align-items: center; gap: 0 8px; }
  .metrics:has(a:nth-child(4)) span { grid-column: 1 / -1; }
  .quick { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .quick .v-btn { padding-inline: 8px; font-size: .83rem; height: 100%; }
}
</style>
