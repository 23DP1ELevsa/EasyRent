<template>
  <v-text-field v-model="password" :type="visible ? 'text' : 'password'" variant="outlined">
    <template #append-inner>
      <v-btn
        :aria-label="t(visible ? 'auth.hidePassword' : 'auth.showPassword')"
        :aria-pressed="visible"
        class="me-n2"
        icon
        min-width="40"
        size="40"
        type="button"
        variant="text"
        @click.stop="visible = !visible"
        @mousedown.stop.prevent
      >
        <v-icon :icon="visible ? 'mdi-eye-off' : 'mdi-eye'" size="22" />
      </v-btn>
    </template>
  </v-text-field>
</template>

<script setup>
  import { ref, watch } from 'vue'
  import { useLocale } from '@/stores/locale'

  const { t } = useLocale()
  const password = defineModel(String)
  const visible = ref(false)

  watch(password, value => {
    if (!value) visible.value = false
  })
</script>

<style scoped>
  :deep(input::-ms-reveal) {
    display: none;
  }
</style>
