<template>
  <v-dialog :aria-label="t('app.discardPrompt')" max-width="420" :model-value="!!pending" @update:model-value="pending = null">
    <v-card>
      <v-card-title>{{ t('app.discardPrompt') }}</v-card-title>
      <v-card-actions>
        <v-btn variant="text" @click="pending = null">{{ t('common.cancel') }}</v-btn>
        <v-btn color="error" variant="tonal" @click="discard">{{ t('app.discard') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
  import { shallowRef } from 'vue'
  import { useLocale } from '@/stores/locale'

  const { t } = useLocale()
  const pending = shallowRef(null)
  function discard () {
    const action = pending.value
    pending.value = null
    action?.()
  }
  defineExpose({
    request (action) {
      pending.value = action
    },
  })
</script>
