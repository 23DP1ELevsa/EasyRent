import { paymentDeadline } from '../../utils/paymentTime.js'

export function prepareBookings (items, received = performance.now()) {
  return items.map(item => item.reservation_status === 'pending_payment'
    ? { ...item, deadline: paymentDeadline(item, received) }
    : item)
}

export function rentalState (item, now) {
  if (item.cancelled_at || item.reservation_status === 'cancelled') {
    return 'cancelled'
  }
  if (item.no_show_closed_at) {
    return 'no_show'
  }
  if (item.no_show_reported_at) {
    return 'no_show_pending'
  }
  if (item.return_signed_at) {
    return 'completed'
  }
  if (item.returned_at) {
    return 'received'
  }
  const ended = Date.parse(item.beigu_laiks) <= now
  if (item.faktiskais_sakums) {
    return ended ? 'overdue' : 'inUse'
  }
  if (ended && item.return_required) {
    return 'uncollected'
  }
  return null
}

export function groupBookings (bookings, now, clock) {
  const active = []
  const pending = []
  const history = []
  let testCents = 0
  let completed = 0
  for (const item of bookings) {
    if (item.apmaksas_statuss === 'apmaksata') {
      for (const payment of item.maksajumi || []) {
        if (payment.is_test && payment.statuss === 'apstiprinats') {
          testCents += Math.round(Number(payment.summa) * 100)
        }
      }
      const state = rentalState(item, now)
      if (['inUse', 'received', 'overdue', 'no_show_pending'].includes(state) || (!state && Date.parse(item.beigu_laiks) > now)) {
        active.push(item)
        continue
      }
      if (!['uncollected', 'no_show', 'cancelled'].includes(state)) {
        completed++
      }
    } else if (item.reservation_status === 'pending_payment' && item.deadline > clock) {
      pending.push(item)
      continue
    }
    history.push(item)
  }
  active.sort((a, b) => Date.parse(a.sakuma_laiks) - Date.parse(b.sakuma_laiks))
  pending.sort((a, b) => a.deadline - b.deadline)
  const upcoming = active.filter(item => !item.faktiskais_sakums && Date.parse(item.sakuma_laiks) >= now)
  return { active, pending, history, upcoming, completed, testVolume: testCents / 100 }
}
