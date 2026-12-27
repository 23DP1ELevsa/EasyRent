import { rateError as contractRateError, contractRates } from './contractRates.js'

export const discountLimit = 20

export function pricingFields (vehicle = {}) {
  return {
    dienas_nomas_cena: vehicle.dienas_nomas_cena ?? '',
    hourly_rental_enabled: Boolean(vehicle.hourly_rental_enabled),
    hourly_price: vehicle.hourly_price ?? '',
    max_hourly_duration: vehicle.max_hourly_duration ?? '',
    daily_pricing_type: vehicle.daily_pricing_type || '24h',
    daily_return_time: vehicle.daily_return_time?.slice(0, 5) || '',
    discounts_enabled: Boolean(vehicle.discounts_enabled),
    papildu_tarifi: contractRates(vehicle.papildu_tarifi),
    discounts: (vehicle.discounts || []).map(({ minimum, unit, percent }) => ({ minimum, unit, percent })),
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

function threshold (rule) {
  return Number(rule.minimum) * (rule.unit === 'day' ? 24 : 1)
}

export function discountThresholdLabel ({ minimum, unit }, t) {
  const key = unit === 'hour' ? 'Hour' : 'Day'
  return t('rental.' + (minimum === 1 ? 'one' : 'from') + key, { n: minimum })
}

export function discountRuleErrors (rules = []) {
  return rules.map((rule, index) => {
    if (!['hour', 'day'].includes(rule?.unit) || !/^[1-9]\d{0,5}$/.test(rule.minimum) || !/^[1-9]\d?$/.test(rule.percent)) {
      return 'rental.discount_invalid'
    }
    const duplicate = rules.some((other, i) => i !== index && other && threshold(other) === threshold(rule))
    return duplicate ? 'rental.discount_duplicate' : ''
  })
}

export function discountError (rules = []) {
  if (!Array.isArray(rules) || rules.length > discountLimit) {
    return 'rental.discount_limit'
  }
  return discountRuleErrors(rules).find(Boolean) || ''
}

export function hasLowerDiscount (rules) {
  return rules.some(rule => rules.some(other => threshold(other) < threshold(rule) && Number(other.percent) > Number(rule.percent)))
}

export function pricingError (v) {
  return rateError(v) || discountError(v.discounts) || contractRateError(v.papildu_tarifi)
}

export function rateError (v) {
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
  fields.discounts_enabled = Number(fields.discounts_enabled)
  return fields
}

export function priceExamples (v) {
  if (rateError(v)) {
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

export function isVehicleAvailable (vehicle) {
  return vehicle?.available_now === true
}
