<template>
  <PaymentDialog
    v-if="paymentId && paymentId !== failedPaymentId"
    :key="paymentId"
    :cancel-first="cancelFirst"
    :payment-id="paymentId"
    @bookings="bookings"
    @choose="choose"
    @close="close"
  />
  <VehicleCalendar
    v-else-if="calendar"
    :fleet="calendar.fleet"
    :guest="guest"
    :initial="calendar.fields"
    :vehicle="calendar.item"
    @apply="apply"
    @changed="emit('changed')"
    @close="calendar = null"
  />
  <BookingDialog
    v-else-if="vehicle"
    :initial="period"
    :vehicle="vehicle"
    @booked="resume"
    @close="vehicle = null"
  />
</template>

<script setup>
  import { computed, ref, shallowRef } from 'vue'
  import { useRoute, useRouter } from 'vue-router'
  import { loadComponent } from '@/pwa/state'
  import { AUTH_ROUTE, PROFILE_ROUTE } from '@/router/paths'
  import { instant } from '@/utils/calendar'
  import { paymentIdFromQuery } from '@/utils/paymentTime'

  const props = defineProps({ guest: Boolean, owner: Boolean })
  const emit = defineEmits(['finished', 'changed'])
  const route = useRoute()
  const router = useRouter()
  const paymentId = computed(() => props.owner ? null : paymentIdFromQuery(route.query.payment))
  const vehicle = shallowRef(null)
  const cancelFirst = ref(false)

  const calendar = shallowRef(null)
  const period = ref(null)
  const failedPaymentId = ref(null)
  const BookingDialog = loadComponent(() => import('./BookingDialog.vue'), () => {
    vehicle.value = null
  })
  const PaymentDialog = loadComponent(() => import('./PaymentDialog.vue'), () => {
    failedPaymentId.value = paymentId.value
  })
  const VehicleCalendar = loadComponent(() => import('./VehicleCalendar.vue'), () => {
    calendar.value = null
  })

  function openCalendar (item, fleet = [], fields = null) {
    calendar.value = { item, fleet, fields }
  }

  function apply (fields) {
    if (props.guest) {
      const { sniedzejs_id: provider, transportlidzeklis_id: id } = calendar.value.item
      const rental = { provider, id, start: +instant(fields[0]), end: +instant(fields[1]) }
      router.push({ path: AUTH_ROUTE, state: { rental } })
    } else open(calendar.value.item, fields)
    calendar.value = null
  }

  function open (item, fields = null) {
    if (!fields || props.guest) return openCalendar(item, [], fields)
    period.value = fields
    vehicle.value = item
  }

  async function resume (id, cancel = false) {
    failedPaymentId.value = null
    cancelFirst.value = cancel
    await router.replace({ query: { ...route.query, payment: id }, hash: route.hash })
    vehicle.value = null
    emit('changed')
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

  const active = computed(() => Boolean(calendar.value || vehicle.value || (paymentId.value && paymentId.value !== failedPaymentId.value)))
  defineExpose({ active, open, openCalendar, resume })
</script>
