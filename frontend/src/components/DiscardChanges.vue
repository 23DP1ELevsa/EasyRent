<template>
  <v-dialog :aria-label="t('app.discardPrompt')" max-width="420" :model-value="!!pending" @after-enter="cancelButton?.$el.focus()" @update:model-value="close(false)">
    <v-card>
      <v-card-title class="text-wrap">{{ t('app.discardPrompt') }}</v-card-title>
      <v-card-actions class="justify-end">
        <v-btn ref="cancelButton" variant="text" @click="close(false)">{{ t('common.cancel') }}</v-btn>
        <v-btn color="error" variant="tonal" @click="close(true)">{{ t('app.discard') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
  import { ref, shallowRef } from 'vue'
  import { useLocale } from '@/stores/locale'

  const { t } = useLocale()
  const cancelButton = ref(null)
  const pending = shallowRef(null)
  let answer
  function close (discard) {
    const resolve = pending.value
    pending.value = null
    answer = null
    resolve?.(discard)
  }
  defineExpose({
    request () {
      answer ??= new Promise(resolve => { pending.value = resolve })
      return answer
    },
  })
</script>
