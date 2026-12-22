export const claimStates = ['waiting', 'partial', 'disputed', 'review', 'decided', 'settling', 'refund_failed', 'completed']
export const categories = ['late', 'damage', 'energy', 'missing', 'dirt', 'breach']

export function cancellationDeclined (booking, claim = booking.claim) {
  return claim?.kind === 'cancellation' && claim.statuss === 'completed' && !booking.cancelled_at
}

export function claimStatus (booking, claim = booking.claim) {
  if (cancellationDeclined(booking, claim)) {
    return claim.withdrawn_at ? 'cancel_withdrawn' : 'cancel_denied'
  }
  if (claim.kind === 'cancellation' && claim.statuss === 'waiting') {
    return 'waitingProvider'
  }
  return claim.statuss
}

export function actionsFor (role, { claim, booking, can_review }, canReport = true) {
  if (!claim || cancellationDeclined(booking, claim)) {
    if (role === 'admin' || booking.cancelled_at) {
      return []
    }
    const actions = []
    if (booking.can_cancel_paid) {
      actions.push(role === 'provider' ? 'cancel_booking' : 'request_cancel')
    }
    if (role === 'provider') {
      if (booking.return_signed_at && (!booking.deposit || booking.deposit.statuss === 'awaiting_return')) {
        actions.push('request')
      } else if (canReport && !booking.faktiskais_sakums) {
        actions.push('no_show')
      }
    }
    return actions
  }
  if (role === 'admin') {
    if (can_review) {
      return ['review']
    }
    if (claim.statuss === 'review') {
      return claim.kind === 'cancellation' ? ['grant_cancel', 'deny_cancel'] : ['resolve']
    }
    if (claim.statuss === 'refund_failed' && claim.error_code === 'refund_failed') {
      return ['retry']
    }
    return []
  }
  if (claim.statuss === 'waiting' && claim.kind === 'cancellation') {
    if (role === 'provider') {
      return ['approve_cancel', 'contest_cancel']
    }
    return role === 'client' && !booking.faktiskais_sakums && !booking.returned_at && !booking.cancelled_at ? ['withdraw_cancel'] : []
  }
  if (claim.statuss === 'waiting' && role === 'client') {
    return ['accept', 'partial', 'dispute', 'supplement']
  }
  return ['waiting', 'partial', 'disputed', 'review'].includes(claim.statuss) ? ['supplement'] : []
}

export function preview (booking, noShow, cents) {
  const deposit = booking.pricing_snapshot?.deposit_cents || 0
  return noShow
    ? { refund: Math.round(Number(booking.kopa_summa) * 100) - cents, retained: cents, balance: 0 }
    : { refund: Math.max(0, deposit - cents), retained: Math.min(deposit, cents), balance: Math.max(0, cents - deposit) }
}

export function timeline ({ booking, claim, documents = [] }) {
  const events = [
    { created_at: booking.izveides_datums, event: 'recorded', role: 'klients' },
    ...documents,
    ...(claim?.history || []),
    ...(booking.deposit?.history || []).map(item => ({ ...item, deposit: true })),
  ]
  for (const payment of booking.maksajumi || []) {
    events.push({ created_at: payment.paid_at, event: 'paid', role: 'system', payment: true, amount_cents: Math.round(Number(payment.summa) * 100) })
    for (const refund of payment.refunds || []) {
      events.push({ ...refund, created_at: refund.requested_at, event: 'paymentRefund', role: 'system', payment: true })
    }
  }
  // eslint-disable-next-line unicorn/no-array-sort -- sort a new array on older mobile browsers
  return events.filter(event => event.created_at).sort((a, b) => Date.parse(a.created_at) - Date.parse(b.created_at))
}
