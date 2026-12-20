export function paymentIdFromQuery (value) {
  const id = typeof value === 'string' && /^\d+$/.test(value) ? Number(value) : 0
  return id > 0 && Number.isSafeInteger(id) ? id : null
}

// Anchor the server deadline to a monotonic clock, independent of device time.
export function paymentDeadline (booking, received = performance.now()) {
  const ms = Date.parse(booking.expires_at || booking.sakuma_laiks) - Date.parse(booking.server_time)
  return received + (Number.isFinite(ms) ? Math.max(ms, 0) : 0)
}

export function remainingTime (deadline, current = performance.now()) {
  const seconds = Math.max(0, Math.ceil((deadline - current) / 1000))
  const pad = n => String(n).padStart(2, '0')
  return {
    seconds,
    text: pad(Math.floor(seconds / 60)) + ':' + pad(seconds % 60),
    color: seconds < 60 ? 'text-error' : (seconds <= 300 ? 'text-warning' : ''),
  }
}
