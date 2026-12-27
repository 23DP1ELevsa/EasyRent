<template>
  <section aria-labelledby="account-title" class="favorites">
    <v-alert v-if="error || favorites?.failed" type="error" variant="tonal">
      {{ t('favorites.error') }}
      <v-btn variant="text" @click="retry">{{ t('favorites.retry') }}</v-btn>
    </v-alert>
    <ContentSkeleton v-else-if="loading || !favorites?.ready" class="favorites-skeleton" kind="vehicle" />
    <EmptyState v-else-if="!total" icon="mdi-heart-outline" :title="t('favorites.empty')" :description="t('favorites.hint')">
      <v-btn color="primary" rounded="pill" :to="MAP_ROUTE">{{ t('favorites.browse') }}</v-btn>
    </EmptyState>
    <template v-else>
      <div class="favorites-grid">
        <RentalVehicleCard
          v-for="vehicle in vehicles"
          :key="vehicle.transportlidzeklis_id"
          v-bind="cardProps(vehicle)"
          @details="selected = vehicle"
          @reserve="emit('reserve', vehicle)"
          @select-provider="visit(vehicle)"
        />
      </div>
      <v-pagination
        v-if="pages > 1"
        v-model="page"
        class="mt-5"
        :length="pages"
        :total-visible="3"
      />
    </template>
    <RentalDialog
      :is-mobile="mobile"
      :model-value="!!selected && !bookingActive"
      :title="t('map.vehicleDetails')"
      width="600"
      @update:model-value="selected = null"
    >
      <RentalVehicleCard
        v-if="selected"
        v-bind="cardProps(selected)"
        :show-details="false"
        @calendar="emit('calendar', selected)"
        @reserve="emit('reserve', selected); selected = null"
        @select-provider="visit(selected)"
      />
    </RentalDialog>
  </section>
</template>

<script setup>
  import { onActivated, onDeactivated, onUnmounted, ref, watch } from 'vue'
  import { useRoute, useRouter } from 'vue-router'
  import { buildCompanyRoute, MAP_ROUTE } from '@/router/paths'
  import { apiFetch } from '@/services/auth'
  import { favorites, retryFavorites } from '@/stores/favorites'
  import { useLocale } from '@/stores/locale'
  import { paymentIdFromQuery } from '@/utils/paymentTime'
  import { isVehicleAvailable } from '@/utils/rentalPricing'
  import { useVehicleLabels } from '@/utils/vehicleLabels'
  import ContentSkeleton from './ContentSkeleton.vue'
  import EmptyState from './EmptyState.vue'
  import RentalDialog from './RentalDialog.vue'
  import RentalVehicleCard from './RentalVehicleCard.vue'

  defineProps({ bookingActive: Boolean })
  const emit = defineEmits(['reserve', 'calendar'])
  const { t } = useLocale()
  const { buildVehicleDetails } = useVehicleLabels()
  const router = useRouter()
  const route = useRoute()
  const vehicles = ref([])
  const selected = ref(null)
  const total = ref(null)
  const page = ref(1)
  const pages = ref(1)
  const loading = ref(true)
  const error = ref(false)
  const attempts = ref(0)
  const media = window.matchMedia('(max-width: 767px), (max-width: 959px) and (max-height: 500px)')
  const mobile = ref(media.matches)
  function resize () {
    mobile.value = media.matches
  }
  media.addEventListener('change', resize)
  onUnmounted(() => media.removeEventListener('change', resize))

  function visit (vehicle) {
    router.push(buildCompanyRoute(vehicle.sniedzejs_id))
  }

  function cardProps (vehicle) {
    const person = vehicle.sniedzejs?.persona
    const location = vehicle.pickup_location || {}
    return {
      vehicle, available: isVehicleAvailable(vehicle), canReserve: true, showReviews: false,
      details: buildVehicleDetails(vehicle),
      provider: {
        name: [person?.vards, person?.uzvards].filter(Boolean).join(' ') || t('map.providerFallback'),
        pickupLocation: location, address: location.address, city: location.city,
      },
    }
  }

  function retry () {
    if (favorites.value?.failed) retryFavorites()
    else attempts.value++
  }

  let visible = true
  let stale = false
  onDeactivated(() => {
    visible = false
    selected.value = null
  })
  onActivated(() => {
    visible = true
    if (stale) attempts.value++
  })
  watch([page, attempts, favorites, () => favorites.value?.ready, () => favorites.value?.revision, () => route.query.payment], async (_, previous, cleanup) => {
    stale = !visible
    if (stale) return
    selected.value = null
    const state = favorites.value
    loading.value = true
    error.value = false
    total.value = null
    vehicles.value = []
    if (!state?.ready || paymentIdFromQuery(route.query.payment)) return
    const controller = new AbortController()
    const { signal } = controller
    cleanup(() => controller.abort())
    try {
      const response = await apiFetch('/api/favorites?page=' + page.value, { signal })
      if (!response.ok) throw new Error('Favorites request failed with HTTP ' + response.status)
      const result = await response.json()
      if (signal.aborted) return
      pages.value = result.last_page
      if (page.value > pages.value) {
        page.value = pages.value
        return
      }
      total.value = result.total
      vehicles.value = result.data
      for (const vehicle of result.data) {
        const id = vehicle.transportlidzeklis_id
        if (!state.pending.has(id)) state.ids.add(id)
      }
    } catch {
      if (!signal.aborted) error.value = true
    } finally {
      if (!signal.aborted) loading.value = false
    }
  }, { immediate: true })
</script>

<style scoped>
.favorites-skeleton { --er-skeleton-tracks: repeat(auto-fill, minmax(min(100%, 310px), 1fr)); --er-skeleton-gap: 20px; }
.favorites-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 310px), 1fr)); gap: 20px; }
.favorites .v-btn { max-width: 100%; height: auto; min-height: 44px; }
.favorites :deep(.v-btn__content) { white-space: normal; }
</style>
