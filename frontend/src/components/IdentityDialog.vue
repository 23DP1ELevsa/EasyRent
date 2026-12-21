<template>
  <RentalDialog
    :is-mobile="mobile"
    :model-value="true"
    :title="t('identity.title')"
    width="540"
    @update:model-value="emit('close')"
  >
    <IdentityVerification :context="context" @back="emit('close')" />
  </RentalDialog>
</template>

<script setup>
  import { useDisplay } from 'vuetify'
  import { useLocale } from '@/stores/locale'
  import IdentityVerification from './IdentityVerification.vue'
  import RentalDialog from './RentalDialog.vue'

  defineProps({ context: { type: String, required: true } })
  const emit = defineEmits(['close'])
  const { t } = useLocale()
  const { mobile } = useDisplay({ mobileBreakpoint: 600 })
</script>
