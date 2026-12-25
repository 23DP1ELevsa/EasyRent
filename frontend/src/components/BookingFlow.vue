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
  <VehicleCalendar
    v-else-if="calendar"
    :fleet="calendar.fleet"
    :guest="guest"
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
  import { computed, defineAsyncComponent, shallowRef, ref } from 'vue'
  import { useRoute, useRouter } from 'vue-router'
  import { AUTH_ROUTE, PROFILE_ROUTE } from '@/router/paths'
  import { instant } from '@/utils/calendar'
  import { paymentIdFromQuery } from '@/utils/paymentTime'

  const BookingDialog = defineAsyncComponent(() => import('./BookingDialog.vue'))
  const PaymentDialog = defineAsyncComponent(() => import('./PaymentDialog.vue'))
  const VehicleCalendar = defineAsyncComponent(() => import('./VehicleCalendar.vue'))

  const props = defineProps({ guest: Boolean, owner: Boolean })
  const emit = defineEmits(['finished', 'changed'])
  const route = useRoute()
  const router = useRouter()
  const paymentId = computed(() => props.owner ? null : paymentIdFromQuery(route.query.payment))
  const vehicle = shallowRef(null)
  const cancelFirst = ref(false)

  const calendar = shallowRef(null)
  const period = ref(null)

  function openCalendar (item, fleet = []) {
    calendar.value = { item, fleet }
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
    if (!fields) return openCalendar(item)
    period.value = fields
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

  const active = computed(() => Boolean(calendar.value || vehicle.value || paymentId.value))
  defineExpose({ active, open, openCalendar, resume })
</script>
