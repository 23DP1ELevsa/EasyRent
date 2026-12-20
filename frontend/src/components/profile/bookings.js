import { paymentDeadline } from '../../utils/paymentTime.js'

export function prepareBookings (items, received = performance.now()) {
  return items.map(item => item.reservation_status === 'pending_payment'
    ? { ...item, deadline: paymentDeadline(item, received) }
    : item)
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
      if (Date.parse(item.beigu_laiks) > now) {
        active.push(item)
        continue
      }
      completed++
    } else if (item.reservation_status === 'pending_payment' && item.deadline > clock) {
      pending.push(item)
      continue
    }
    history.push(item)
  }
  active.sort((a, b) => Date.parse(a.sakuma_laiks) - Date.parse(b.sakuma_laiks))
  pending.sort((a, b) => a.deadline - b.deadline)
  const upcoming = active.filter(item => Date.parse(item.sakuma_laiks) >= now)
  return { active, pending, history, upcoming, completed, testVolume: testCents / 100 }
}
