<template>
  <section id="profile-reservations" class="profile-reservations">
    <nav :aria-label="t('profile.reservations.title')">
      <RouterLink
        v-for="[key, label] in tabs"
        :key="key"
        :aria-current="tab === key ? 'page' : undefined"
        :data-tab="key"
        :to="sectionLink(route, 'reservations', key)"
      >
        {{ t(label) }} <b>{{ groups[key].length }}</b>
      </RouterLink>
    </nav>
    <EmptyState v-if="items.length === 0" icon="mdi-calendar-blank-outline" :title="t('profile.reservations.' + empty)">
      <v-btn
        v-if="!provider"
        color="primary"
        rounded="pill"
        :to="MAP_ROUTE"
      >{{ t('dashboard.search') }}</v-btn>
      <v-btn v-else variant="text" :to="sectionLink(route, 'vehicles')">{{ t('dashboard.vehicles') }}</v-btn>
    </EmptyState>
    <ReservationCard
      v-for="item in items"
      :id="'reservation-' + item.rezervacija_id"
      :key="item.rezervacija_id"
      :history="tab === 'history'"
      :item="item"
      :provider="provider"
      @resume="resume"
      @sync="emit('sync')"
    />
    <v-pagination
      v-if="pages > 1"
      v-model="page"
      density="comfortable"
      :length="pages"
      :total-visible="3"
    />
  </section>
</template>
<script setup>
  import { computed, nextTick, ref, watch } from 'vue'
  import { useRoute } from 'vue-router'
  import EmptyState from '@/components/EmptyState.vue'
  import { MAP_ROUTE } from '@/router/paths'
  import { useLocale } from '@/stores/locale'
  import ReservationCard from './ReservationCard.vue'
  import { sectionLink } from './sections'

  const props = defineProps({ groups: { type: Object, required: true }, provider: Boolean })
  const emit = defineEmits(['resume', 'sync'])
  const resume = (...args) => emit('resume', ...args)
  const route = useRoute()
  const { t } = useLocale()
  const tabs = [['active', 'dashboard.active'], ['pending', 'profile.stats.awaitingPayment'], ['history', 'dashboard.history']]
  const tab = computed(() => tabs.find(([key]) => props.groups[key].some(item => String(item.rezervacija_id) === route.query.booking))?.[0]
    || tabs.find(([key]) => key === route.query.tab)?.[0] || 'active')
  const empty = computed(() => 'no' + (props.provider ? 'Provider' : '') + ({ active: 'Active', pending: props.provider ? 'Pending' : 'Unpaid', history: 'History' })[tab.value])
  const page = ref(1)
  const pages = computed(() => Math.ceil(props.groups[tab.value].length / 5))
  const items = computed(() => props.groups[tab.value].slice((page.value - 1) * 5, page.value * 5))
  watch([tab, () => route.query.booking], async ([key, id]) => {
    const index = props.groups[key].findIndex(item => String(item.rezervacija_id) === id)
    page.value = index === -1 ? 1 : Math.floor(index / 5) + 1
    await nextTick()
    if (index >= 0) document.querySelector('#reservation-' + Number(id))?.scrollIntoView({ block: 'center' })
  }, { immediate: true })
  watch(pages, n => {
    page.value = Math.max(1, Math.min(n, page.value))
  })
  watch(page, () => document.querySelector('#profile-reservations')?.scrollIntoView())
</script>
<style scoped>
section { display: grid; gap: 16px; grid-template-columns: minmax(0, 1fr); }
nav { display: flex; padding: 4px; background: var(--er-bg-soft); border-radius: 16px; }
nav a { flex: 1 1 0; display: flex; flex-wrap: wrap; gap: 4px 8px; align-items: center; justify-content: center; border-radius: 12px; text-decoration: none; text-align: center; padding: 6px; min-height: 46px; font-size: .9rem; font-weight: 750; }
nav a[aria-current] { background: var(--er-surface); color: var(--er-secondary); box-shadow: var(--er-shadow-sm); }
b { color: var(--er-primary-strong); }
@media (max-width: 520px) { nav a { flex-direction: column; font-size: .81rem; padding: 4px 2px; line-height: 1.3; } nav a:nth-child(2) { flex-grow: 1.28; } }
</style>
