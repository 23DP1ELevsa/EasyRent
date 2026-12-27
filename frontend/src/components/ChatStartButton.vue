<template>
  <div class="chat-start">
    <v-btn
      :loading="busy"
      prepend-icon="mdi-message-text-outline"
      rounded="pill"
      variant="tonal"
      @click="begin"
    >
      {{ t('chat.write') }}
    </v-btn>
    <v-dialog v-if="vehicles" v-model="chooser" :aria-label="t('chat.chooseVehicle')" max-width="460">
      <v-card :title="t('chat.chooseVehicle')">
        <v-card-text>
          <v-select v-model="selected" :items="choices" :label="t('chat.chooseVehicle')" variant="outlined" />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn :disabled="busy" @click="chooser = false">{{ t('map.close') }}</v-btn>
          <v-btn color="primary" :disabled="!selected" :loading="busy" @click="open({ vehicle_id: selected })">{{ t('chat.write') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
  import { computed, ref } from 'vue'
  import { useRouter } from 'vue-router'
  import { read } from '@/components/handover/api'
  import { AUTH_ROUTE, conversationRoute } from '@/router/paths'
  import { getStoredUser } from '@/services/auth'
  import { chatSendError, conversationsUrl } from '@/stores/chat'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'

  const props = defineProps({
    vehicleId: { type: Number, default: 0 },
    reservationId: { type: Number, default: 0 },
    vehicles: { type: Array, default: null },
  })
  const router = useRouter()
  const { t } = useLocale()
  const { notifyError } = useNotifications()
  const busy = ref(false)
  const chooser = ref(false)
  const selected = ref(null)
  const choices = computed(() => props.vehicles?.filter(vehicle => vehicle.statuss === 'pieejams').map(vehicle => ({
    title: [vehicle.marka, vehicle.modelis].filter(Boolean).join(' ') || t('listing.untitled'),
    value: vehicle.transportlidzeklis_id,
  })))

  function begin () {
    if (!getStoredUser()) return router.push(AUTH_ROUTE)
    if (props.vehicles) {
      if (!choices.value?.some(item => item.value === selected.value)) selected.value = null
      chooser.value = true
    } else {
      open(props.reservationId ? { reservation_id: props.reservationId } : { vehicle_id: props.vehicleId })
    }
  }

  async function open (payload) {
    if (busy.value) return
    busy.value = true
    try {
      const { id } = await read(conversationsUrl, {
        method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload),
      })
      chooser.value = false
      await router.push(conversationRoute(id))
    } catch (error) {
      notifyError(t('chat.' + await chatSendError(error)))
    } finally {
      busy.value = false
    }
  }
</script>
