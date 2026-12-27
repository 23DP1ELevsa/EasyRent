import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { apiFetch } from '@/services/auth'
import { groupBookings, prepareBookings } from './bookings'

function useList (needed, path, transform, errorKey) {
  const data = ref(null)
  const error = ref('')
  let revision = 0
  let fetched = 0
  let busy = false
  async function reload () {
    const current = ++revision
    error.value = ''
    busy = true
    try {
      const response = await apiFetch(path(), { cache: 'no-store' })
      if (!response.ok) {
        throw new Error(errorKey)
      }
      const list = await response.json()
      if (current !== revision) {
        return
      }
      data.value = transform(list)
      fetched = performance.now()
    } catch {
      if (current === revision) {
        error.value = errorKey
      }
    } finally {
      if (current === revision) {
        busy = false
      }
    }
  }
  function ensure () {
    if (needed.value && !busy && (!data.value || performance.now() - fetched > 60_000)) {
      reload()
    }
  }
  watch(needed, ensure, { immediate: true })
  function visible () {
    if (!document.hidden) {
      ensure()
    }
  }
  document.addEventListener('visibilitychange', visible)
  onBeforeUnmount(() => document.removeEventListener('visibilitychange', visible))
  function refresh () {
    if (!busy) {
      reload()
    }
  }
  function invalidate () {
    revision++
    busy = false
    data.value = null
    error.value = ''
  }
  return { data, error, reload, refresh, invalidate }
}

export function useAccountData (section, providerId, paying) {
  const needBookings = computed(() => ['overview', 'reservations', 'payments', 'statistics'].includes(section.value) && !paying.value)
  const needFleet = computed(() => !!providerId.value && ['overview', 'vehicles', 'calendar', 'statistics'].includes(section.value))
  const bookings = useList(needBookings, () => '/api/rezervacijas', prepareBookings, 'profile.messages.loadReservationsError')
  const fleet = useList(needFleet, () => '/api/transport/mine',
    list => list.filter(v => v.sniedzejs_id === providerId.value), 'map.messages.loadTransportError')
  watch([section, providerId], ([tab, id], _, cleanup) => {
    if (tab !== 'vehicles' || !id) {
      return
    }
    const timer = setInterval(() => {
      if (!document.hidden) {
        fleet.refresh()
      }
    }, 60_000)
    cleanup(() => clearInterval(timer))
  }, { immediate: true })

  // A checkout can change both the booking and its payment history. Fetch once
  // after the dialog closes, or when the next section needs this list.
  watch(paying, active => {
    if (active) {
      bookings.invalidate()
    }
  })
  const now = ref(Date.now())
  const groups = computed(() => groupBookings(bookings.data.value || [], now.value, performance.now()))
  function tick () {
    now.value = Date.now()
  }
  watch([section, bookings.data], tick)
  // Reclassify holds even when the visible section has no payment timer.
  watch([bookings.data, now], ([items], _, cleanup) => {
    if (!items) {
      return
    }
    const clock = performance.now()
    let wait = Infinity
    for (const item of items) {
      if (item.deposit?.statuss === 'refunding' || item.claim?.statuss === 'settling') {
        wait = Math.min(wait, 15_000)
      }
      if (item.claim && item.claim.statuss !== 'completed') {
        wait = Math.min(wait, 60_000)
      }
      const grace = Date.parse(item.pricing_snapshot?.no_show?.deadline) - now.value
      if (grace > 0 && !item.faktiskais_sakums) {
        wait = Math.min(wait, grace)
      }
      if (item.deadline == null && item.apmaksas_statuss !== 'apmaksata') {
        continue
      }
      const start = Date.parse(item.sakuma_laiks)
      const boundary = start > now.value ? start : Date.parse(item.beigu_laiks)
      const delay = item.deadline == null ? boundary - now.value : item.deadline - clock
      if (delay > 0) {
        wait = Math.min(wait, delay)
      }
    }
    if (!Number.isFinite(wait)) {
      return
    }
    const timer = setTimeout(() => {
      tick()
      if (needBookings.value) {
        bookings.refresh()
      }
      if (needFleet.value) {
        fleet.refresh()
      }
    }, Math.min(wait + 50, 2_147_483_647))
    cleanup(() => clearTimeout(timer))
  })
  const error = computed(() => (needBookings.value && bookings.error.value) || (needFleet.value && fleet.error.value))
  const loading = computed(() => (needBookings.value && !bookings.data.value) || (needFleet.value && !fleet.data.value))
  function retry () {
    if (needFleet.value && fleet.error.value) {
      fleet.reload()
    }
    if (needBookings.value && bookings.error.value) {
      bookings.reload()
    }
  }
  return { bookings, fleet, groups, error, loading, retry }
}
