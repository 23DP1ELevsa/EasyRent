<template>
  <v-avatar aria-hidden="true" color="primary" :size="size" variant="tonal">
    <v-img
      v-if="src && failed !== src"
      alt=""
      cover
      :src="src"
      @error="failed = src"
    />
    <template v-else-if="initials">{{ initials }}</template>
    <v-icon v-else icon="mdi-account-outline" />
  </v-avatar>
</template>

<script setup>
  import { computed, ref } from 'vue'

  const props = defineProps({
    name: { type: String, default: '' },
    src: { type: String, default: null },
    size: { type: Number, default: 48 },
  })
  const failed = ref(null)
  const initials = computed(() => (props.name.match(/\S+/gu) || [])
    .slice(0, 2)
    .map(word => [...word][0])
    .join('')
    .toLocaleUpperCase())
</script>
