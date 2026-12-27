<template>
  <v-btn
    :aria-label="t(label)"
    :aria-pressed="selected"
    :color="selected ? 'primary' : undefined"
    icon="mdi-compare-horizontal"
    size="44"
    :title="t(label)"
    :variant="selected ? 'tonal' : 'outlined'"
    @click="toggle"
  />
</template>

<script setup>
  import { computed } from 'vue'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import { comparedVehicleIds, comparisonLimit, toggleComparedVehicle } from '@/stores/vehicleSelection'

  const props = defineProps({ id: { type: Number, required: true } })
  const { t } = useLocale()
  const { notifyInfo, notifyWarning } = useNotifications()
  const selected = computed(() => comparedVehicleIds.value.includes(props.id))
  const label = computed(() => selected.value ? 'selection.removeComparison' : 'selection.addComparison')

  function toggle () {
    const wasSelected = selected.value
    if (toggleComparedVehicle(props.id)) {
      notifyInfo(t(wasSelected ? 'selection.removed' : 'selection.added'), 1600)
    } else {
      notifyWarning(t('selection.limit', { limit: comparisonLimit }))
    }
  }
</script>
