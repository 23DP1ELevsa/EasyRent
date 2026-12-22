import { inputCents } from '../../utils/deposit.js'

export function actTime (value) {
  // Existing signed handover labels are already formatted in their document zone.
  if (!value || !/^\d{4}-\d\d-\d\dT/.test(value)) {
    return value
  }
  const date = new Date(value)
  const pad = n => String(n).padStart(2, '0')
  return [date.getDate(), date.getMonth() + 1, date.getFullYear() % 100].map(value => pad(value)).join('/')
    + ' · ' + [date.getHours(), date.getMinutes()].map(value => pad(value)).join(':')
}

export function returnTiming (state) {
  if (!state.actual) {
    return state.overdue ? 'overdue' : ''
  }
  const difference = Date.parse(state.actual) - Date.parse(state.end)
  return difference > 0 ? 'lateReturn' : (difference < 0 ? 'earlyReturn' : 'onTime')
}

export function returnError (before, fields, schema) {
  for (const key of schema.readings) {
    if (before[key] != null && (fields[key] == null || fields[key] === '')) {
      return [1, 'invalid']
    }
  }
  if (Number(fields.km) < Number(before.km)) {
    return [1, 'invalidKm']
  }
  if ((fields.claimAmount || fields.claimReason || fields.clause)
    && (!(inputCents(fields.claimAmount) > 0) || !fields.claimReason?.trim() || !fields.clause)) {
    return [4, 'invalidClaim']
  }
}

export function differences (schema, before, after) {
  const delta = {}
  const missing = []
  for (const key of schema.readings) {
    if (before[key] != null && after[key] != null && after[key] !== '') {
      delta[key] = Number(after[key]) - before[key]
    }
  }
  for (const key of schema.equipment) {
    if (key === 'keys' && after.keys != null && after.keys !== '' && after.keys < before.keys) {
      missing.push({ key, count: before.keys - after.keys })
    } else if (before[key] === 'yes' && after[key] === 'no') {
      missing.push({ key })
    }
  }
  const returned = new Set((after.extras || []).map(value => value.toLowerCase()))
  for (const name of before.extras || []) {
    if (!returned.has(name.toLowerCase())) {
      missing.push({ name })
    }
  }
  return { delta, missing }
}
