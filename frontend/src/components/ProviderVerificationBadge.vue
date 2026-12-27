<template>
  <v-chip
    v-if="status === 'verified'"
    color="primary"
    prepend-icon="mdi-check-decagram-outline"
    size="small"
    variant="tonal"
  >{{ t('trust.verified') }}</v-chip>
  <v-chip
    v-else-if="status === 'demo'"
    color="warning"
    prepend-icon="mdi-flask-outline"
    size="small"
    variant="tonal"
  >{{ t('trust.demo') }}</v-chip>
  <span v-else-if="showUnverified" class="text-body-2 opacity-80">{{ t('trust.unverified') }}</span>
</template>

<script setup>
  import { useLocale } from '@/stores/locale'

  defineProps({ status: { type: String, required: true }, showUnverified: Boolean })
  const { t } = useLocale()
</script>
