<template>
  <v-menu v-model="menu" :close-on-content-click="false" location="bottom end">
    <template #activator="{ props: activator }">
      <v-btn
        id="vehicle-selection-menu"
        v-bind="activator"
        :aria-label="menuLabel"
        icon
        size="44"
        :title="menuLabel"
        variant="text"
      >
        <v-badge v-if="comparedVehicleIds.length > 0" color="primary" :content="comparedVehicleIds.length" floating>
          <v-icon icon="mdi-compare-horizontal" />
        </v-badge>
        <v-icon v-else icon="mdi-compare-horizontal" />
      </v-btn>
    </template>
    <v-card class="selection-menu">
      <h2>{{ t('selection.comparison') }}</h2>
      <v-alert v-if="selection.failed.value" type="error" variant="tonal">
        {{ t('selection.loadError') }}
        <v-btn variant="text" @click="selection.retry">{{ t('map.retry') }}</v-btn>
      </v-alert>
      <v-progress-linear v-if="selection.loading.value && selection.vehicles.value.length" :aria-label="t('app.loading')" color="primary" indeterminate />
      <ContentSkeleton v-if="selection.loading.value && !selection.vehicles.value.length" :count="comparedVehicleIds.length" />
      <VehicleSelectionList
        v-else-if="selection.vehicles.value.length > 0"
        :remove-label="t('selection.removeComparison')"
        :vehicles="selection.vehicles.value"
        @open-listing="menu = false"
        @remove="removeComparedVehicle"
      />
      <EmptyState v-else-if="!selection.failed.value" icon="mdi-compare-horizontal" :title="t('selection.emptyComparison')" />
      <div class="selection-actions">
        <v-btn prepend-icon="mdi-history" variant="text" @click="menu = false; historyOpen = true">{{ t('selection.history') }}</v-btn>
        <v-btn v-if="selection.vehicles.value.length > 0" color="primary" @click="menu = false; comparisonOpen = true">{{ t('selection.compare') }}</v-btn>
      </div>
    </v-card>
  </v-menu>

  <RentalDialog
    v-model="historyOpen"
    :is-mobile="mobile"
    return-focus="#vehicle-selection-menu"
    :title="t('selection.history')"
    width="580"
  >
    <div v-if="recentVehicleIds.length > 0" class="history-actions">
      <v-btn prepend-icon="mdi-delete-sweep-outline" variant="text" @click="clearRecentVehicles">{{ t('selection.clearHistory') }}</v-btn>
    </div>
    <v-alert v-if="recent.failed.value" type="error" variant="tonal">
      {{ t('selection.loadError') }}
      <v-btn variant="text" @click="recent.retry">{{ t('map.retry') }}</v-btn>
    </v-alert>
    <v-progress-linear v-if="recent.loading.value && recent.vehicles.value.length" :aria-label="t('app.loading')" color="primary" indeterminate />
    <ContentSkeleton v-if="recent.loading.value && !recent.vehicles.value.length" :count="Math.min(recentVehicleIds.length, 4)" />
    <VehicleSelectionList
      v-else-if="recent.vehicles.value.length > 0"
      :remove-label="t('selection.removeHistory')"
      :vehicles="recent.vehicles.value"
      @open-listing="historyOpen = false"
      @remove="removeRecentVehicle"
    />
    <EmptyState v-else-if="!recent.failed.value" icon="mdi-history" :title="t('selection.historyEmpty')" />
  </RentalDialog>

  <VehicleComparison v-if="comparisonMounted" v-model="comparisonOpen" :can-reserve="canReserve" :mobile="mobile" />
</template>

<script setup>
  import { computed, ref, watch } from 'vue'
  import { useDisplay } from 'vuetify'
  import { loadComponent } from '@/pwa/state'
  import { useLocale } from '@/stores/locale'
  import { clearRecentVehicles, comparedVehicleIds, pruneComparedVehicles, recentVehicleIds, removeComparedVehicle, removeRecentVehicle } from '@/stores/vehicleSelection'
  import ContentSkeleton from './ContentSkeleton.vue'
  import EmptyState from './EmptyState.vue'
  import RentalDialog from './RentalDialog.vue'
  import { useSelectedVehicles } from './useSelectedVehicles'
  import VehicleSelectionList from './VehicleSelectionList.vue'

  defineProps({ canReserve: Boolean })
  const { width, height } = useDisplay()
  const mobile = computed(() => width.value < 768 || (width.value < 960 && height.value <= 500))
  const { t } = useLocale()
  const menu = ref(false)
  const historyOpen = ref(false)
  const comparisonOpen = ref(false)
  const comparisonMounted = ref(false)
  const VehicleComparison = loadComponent(() => import('./VehicleComparison.vue'), () => {
    comparisonOpen.value = false
    comparisonMounted.value = false
  })
  watch(comparisonOpen, open => {
    if (open) comparisonMounted.value = true
  })
  const menuLabel = computed(() => t('selection.menu') + (comparedVehicleIds.value.length > 0 ? ` (${comparedVehicleIds.value.length})` : ''))
  const selection = useSelectedVehicles(menu, comparedVehicleIds, { onLoaded: pruneComparedVehicles })
  const recent = useSelectedVehicles(historyOpen, recentVehicleIds)
</script>

<style scoped>
#vehicle-selection-menu { flex: none; color: inherit; }
.selection-menu { width: min(360px, calc(100vw - 24px)); padding: 14px; color: var(--er-text); background: var(--er-surface); }
.selection-menu h2 { font-size: 1.15rem; margin-bottom: 6px; }
.selection-menu p { font-size: .88rem; color: var(--er-text-muted); }
.selection-actions, .history-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.selection-actions { justify-content: space-between; margin-top: 8px; }
.history-actions { justify-content: end; margin-bottom: 8px; }
.selection-actions .v-btn, .history-actions .v-btn { min-height: 44px; height: auto; max-width: 100%; }
.selection-actions :deep(.v-btn__content), .history-actions :deep(.v-btn__content) { white-space: normal; }
</style>
