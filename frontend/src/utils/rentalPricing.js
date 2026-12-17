export function pricingFields (vehicle = {}) {
  return {
    dienas_nomas_cena: vehicle.dienas_nomas_cena ?? '',
    hourly_rental_enabled: Boolean(vehicle.hourly_rental_enabled),
    hourly_price: vehicle.hourly_price ?? '',
    max_hourly_duration: vehicle.max_hourly_duration ?? '',
    daily_pricing_type: vehicle.daily_pricing_type || '24h',
    daily_return_time: vehicle.daily_return_time?.slice(0, 5) || '',
    blocked_dates: [...(vehicle.blocked_dates || [])],
  }
}

export function cents (value) {
  const price = String(value).replace(',', '.')
  if (!/^\d{1,8}(?:\.\d{1,2})?$/.test(price)) {
    return 0
  }
  const [whole, fraction = ''] = price.split('.')
  return Number(whole) * 100 + Number(fraction.padEnd(2, '0'))
}

export function pricingError (v) {
  if (!cents(v.dienas_nomas_cena)) {
    return 'rental.price'
  }
  if (v.hourly_rental_enabled) {
    if (!cents(v.hourly_price)) {
      return 'rental.price'
    }
    if (!/^([1-9]|1\d|2[0-3])$/.test(v.max_hourly_duration)) {
      return 'rental.hours'
    }
    if (cents(v.hourly_price) * v.max_hourly_duration > cents(v.dienas_nomas_cena)) {
      return 'rental.limit'
    }
  }
  if (v.daily_pricing_type === 'fixed' && !/^([01]\d|2[0-3]):[0-5]\d$/.test(v.daily_return_time)) {
    return 'rental.time'
  }
  if (v.blocked_dates?.length > 366) {
    return 'rental.blocks'
  }
  return ''
}

export function pricingPayload (vehicle) {
  const fields = pricingFields(vehicle)
  for (const key of ['dienas_nomas_cena', 'hourly_price']) {
    fields[key] = String(fields[key]).replace(',', '.')
  }
  fields.hourly_rental_enabled = Number(fields.hourly_rental_enabled)
  return fields
}

export function priceExamples (v) {
  if (pricingError(v)) {
    return []
  }
  const rows = []
  if (v.hourly_rental_enabled) {
    for (let i = 1; i <= v.max_hourly_duration; i++) {
      rows.push([i, cents(v.hourly_price) * i])
    }
  }
  return rows
}

export function updateAvailability (vehicles, booking) {
  if (!booking) {
    return
  }
  const vehicle = vehicles.find(item => item.transportlidzeklis_id === booking.transportlidzeklis_id)
  if (!vehicle) {
    return
  }
  const periods = (vehicle.rezervacijas || []).filter(item => item.rezervacija_id !== booking.rezervacija_id)
  if (['confirmed', 'pending_payment'].includes(booking.reservation_status)) {
    const { rezervacija_id, apmaksas_statuss, sakuma_laiks, beigu_laiks, expires_at } = booking
    periods.push({ rezervacija_id, apmaksas_statuss, sakuma_laiks, beigu_laiks, expires_at })
  }
  vehicle.rezervacijas = periods
}

const riga = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Riga' })
export function isVehicleAvailable (vehicle) {
  if (vehicle?.statuss !== 'pieejams') {
    return false
  }
  const now = new Date()
  if (new Date(vehicle.blocked_until) > now) return false
  if (vehicle.blocked_dates?.length && vehicle.blocked_dates.includes(riga.format(now))) {
    return false
  }
  return !vehicle.rezervacijas?.some(item => (!item.apmaksas_statuss || item.apmaksas_statuss === 'apmaksata' || new Date(item.expires_at) > now)
    && new Date(item.sakuma_laiks) <= now && now < new Date(item.beigu_laiks))
}
