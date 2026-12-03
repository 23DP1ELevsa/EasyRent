<template>
  <section class="rental-points">
    <ul class="point-rows">
      <li
        v-for="point in points.slice(0, visibleCount)"
        :key="point.id"
        class="point-row"
      >
        <span aria-hidden="true" class="point-row__icon"><v-icon icon="mdi-map-marker-outline" size="21" /></span>
        <div class="point-row__copy">
          <button class="point-row__select" type="button" @click="$emit('select', point.id)">{{ point.name }}</button>
          <AddressNavigation class="point-row__address" v-bind="point.pickupLocation">{{ point.address }} · {{ point.city }}</AddressNavigation>
          <p class="point-row__availability" :class="{ 'has-availability': point.availableCount }">
            {{ t('map.pointAvailability', { available: point.availableCount, count: point.vehicles.length }) }}
          </p>
        </div>
        <v-icon aria-hidden="true" class="point-row__arrow" icon="mdi-chevron-right" size="21" />
      </li>
    </ul>
    <v-btn
      v-if="visibleCount < points.length"
      block
      class="mt-3"
      variant="text"
      @click="visibleCount += 5"
    >{{ t('map.showMore') }}<v-icon end>mdi-chevron-down</v-icon></v-btn>
  </section>
</template>

<script setup>
  import { ref, watch } from 'vue'
  import AddressNavigation from '@/components/AddressNavigation.vue'
  import { useLocale } from '@/stores/locale'

  const props = defineProps({
    points: { type: Array, required: true },
  })
  defineEmits(['select'])
  const { t } = useLocale()
  const visibleCount = ref(5)
  watch(() => props.points, () => {
    visibleCount.value = 5
  })
</script>

<style scoped>
.point-rows { display: grid; gap: 8px; list-style: none; }
.point-row { position: relative; display: flex; align-items: center; gap: 10px; width: 100%; padding: 11px 12px; border: 1px solid var(--er-stroke); border-radius: var(--er-radius-md); background: var(--er-bg); }
.point-row:hover { border-color: var(--er-primary-strong); }
.point-row__icon { display: grid; place-items: center; flex: 0 0 40px; height: 40px; border-radius: 50%; background: var(--er-primary-soft); color: var(--er-primary-strong); }
.point-row__copy { flex: 1; min-width: 0; overflow-wrap: anywhere; }
.point-row__select { display: block; color: var(--er-text); font-size: .9rem; font-weight: 800; text-align: start; }
.point-row__select::before { position: absolute; inset: 0; border-radius: var(--er-radius-md); cursor: pointer; content: ''; }
.point-row__select:focus-visible { outline: none; }
.point-row__select:focus-visible::before { outline: 2px solid var(--er-primary-strong); outline-offset: 2px; }
.point-row__address { color: var(--er-text-muted); font-size: .77rem; line-height: 1.45; }
.point-row__address :deep(.address-navigation__trigger) { position: relative; }
.point-row__availability { color: var(--er-text-muted); font-size: .76rem; font-weight: 700; }
.point-row__availability.has-availability { color: var(--er-primary-strong); }
.point-row__arrow { flex: none; color: var(--er-text-muted); }
.rental-points > .v-btn { min-height: 44px; border-radius: 999px; }
</style>
