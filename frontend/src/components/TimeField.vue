<template>
  <v-text-field
    v-bind="$attrs"
    :error="!!time && !validTime(time)"
    inputmode="numeric"
    maxlength="5"
    :model-value="time"
    persistent-placeholder
    placeholder="HH:mm"
    @update:model-value="update"
  />
</template>
<script setup>
  import { validTime } from '@/utils/calendar'

  defineOptions({ inheritAttrs: false })
  const time = defineModel({ type: String })
  function update (raw) {
    const digits = (raw || '').replace(/\D/g, '').slice(0, 4)
    time.value = digits.length > 2 ? digits.slice(0, 2) + ':' + digits.slice(2) : digits
  }
</script>
