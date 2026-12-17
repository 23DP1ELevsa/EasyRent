<template>
  <PaymentDialog
    v-if="paymentId"
    :key="paymentId"
    :cancel-first="cancelFirst"
    :payment-id="paymentId"
    @bookings="bookings"
    @choose="choose"
    @close="close"
  />
  <BookingDialog v-else-if="vehicle" :vehicle="vehicle" @booked="resume" @close="vehicle = null" />
</template>

<script setup>
  import { computed, ref } from 'vue'
  import { useRoute, useRouter } from 'vue-router'
  import { PROFILE_ROUTE } from '@/router/paths'
  import BookingDialog from './BookingDialog.vue'
  import PaymentDialog from './PaymentDialog.vue'

  const emit = defineEmits(['finished'])
  const route = useRoute()
  const router = useRouter()
  const paymentId = computed(() => /^\d+$/.test(route.query.payment) ? Number(route.query.payment) : null)
  const vehicle = ref(null)
  const cancelFirst = ref(false)

  function open (item) {
    vehicle.value = item
  }

  async function resume (id, cancel = false) {
    cancelFirst.value = cancel
    await router.replace({ query: { ...route.query, payment: id }, hash: route.hash })
    vehicle.value = null
  }

  async function close (reservation) {
    await router.replace({ query: { ...route.query, payment: undefined }, hash: route.hash })
    cancelFirst.value = false
    emit('finished', reservation)
  }

  async function bookings (reservation) {
    await router.replace({ path: PROFILE_ROUTE, hash: '#profile-reservations' })
    emit('finished', reservation)
  }

  async function choose (reservation) {
    await close(reservation)
    open(reservation.transportlidzeklis)
  }

  defineExpose({ open, resume })
</script>
