<template>
  <v-dialog v-model="open" :aria-label="t('availability.period')" max-width="460" scrollable>
    <template #activator="{ props: activator }">
      <v-btn
        v-bind="activator"
        :aria-label="t('availability.period')"
        :color="period ? 'primary' : undefined"
        :icon="compact ? 'mdi-calendar-range-outline' : undefined"
        :prepend-icon="compact ? undefined : 'mdi-calendar-range-outline'"
        rounded="pill"
        :title="t('availability.period')"
        :variant="period ? 'flat' : 'outlined'"
      >
        <v-icon v-if="compact" icon="mdi-calendar-range-outline" />
        <template v-else>{{ t('availability.dates') }}</template>
      </v-btn>
    </template>
    <v-card class="rental-dialog__card">
      <v-card-title>{{ t('availability.period') }}</v-card-title>
      <v-card-text>
        <form :id="formId" @submit.prevent="apply">
          <p class="text-caption mb-3">{{ t('map.timezone') }} · {{ zone }}</p>
          <RentalPeriodFields v-model="fields" />
          <p v-if="problem" class="text-error text-body-2 mt-3" role="alert">{{ problem }}</p>
        </form>
      </v-card-text>
      <v-card-actions class="flex-wrap">
        <v-btn v-if="period" variant="text" @click="clear">{{ t('availability.clear') }}</v-btn>
        <v-spacer />
        <v-btn variant="text" @click="open = false">{{ t('map.cancel') }}</v-btn>
        <v-btn color="primary" :form="formId" type="submit" variant="flat">{{ t('availability.search') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
  import { ref, useId, watch } from 'vue'
  import RentalPeriodFields from '@/components/RentalPeriodFields.vue'
  import { useLocale } from '@/stores/locale'
  import { instant, localFields, zone } from '@/utils/calendar'

  defineProps({ compact: Boolean })
  const period = defineModel({ type: Array, default: null })
  const { t } = useLocale()
  const formId = useId()
  const open = ref(false)
  const fields = ref([])
  const problem = ref('')

  watch(open, value => {
    if (!value) return
    fields.value = period.value?.map(value => localFields(value)) || Array.from({ length: 2 }, () => ({ date: '', time: '', late: false }))
    problem.value = ''
  }, { flush: 'sync' })

  function clear () {
    period.value = null
    open.value = false
  }

  function apply () {
    const [start, end] = fields.value.map(field => +instant(field))
    if (!start || !end) {
      problem.value = t('booking.invalidPeriod')
      return
    }
    if (end <= start) {
      problem.value = t('booking.endAfterStart')
      return
    }
    if (start <= Date.now()) {
      problem.value = t('booking.startInFuture')
      return
    }
    period.value = [start, end]
    open.value = false
  }
</script>
