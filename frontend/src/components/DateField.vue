<template>
  <v-text-field
    v-bind="$attrs"
    :error="!!text && !parsed"
    inputmode="numeric"
    maxlength="8"
    :model-value="text"
    persistent-placeholder
    placeholder="DD/MM/YY"
    @update:model-value="edit"
  />
</template>
<script setup>
  import { computed, ref, watch } from 'vue'
  import { formatDate, parseDate } from '@/utils/calendar'

  defineOptions({ inheritAttrs: false })
  const emit = defineEmits(['invalid-date'])
  const value = defineModel({ type: String })
  const text = ref(value.value ? formatDate(value.value) : '')
  const parsed = computed(() => parseDate(text.value, value.value || undefined))
  function edit (raw) {
    const digits = (raw || '').replace(/\D/g, '').slice(0, 6)
    text.value = digits.match(/.{1,2}/g)?.join('/') || ''
    value.value = parsed.value
    emit('invalid-date', !!text.value && !parsed.value)
  }
  watch(value, next => {
    if (next !== parsed.value) text.value = next ? formatDate(next) : ''
  })
</script>
