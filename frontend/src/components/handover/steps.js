export const steps = ['general', 'inspection', 'photos', 'equipment', 'notes', 'preview', 'sign']

export function editing (state) {
  if (!state.available) {
    return false
  }
  return state.role === 'iznomatajs' ? ['waiting', 'draft', 'corrections'].includes(state.status) : state.status === 'review'
}

export function firstInvalid (schema, fields) {
  if (!fields.location?.trim()) {
    return 0
  }
  if (schema.conditions.some(key => !fields[key]?.trim())) {
    return 1
  }
  for (const key of schema.readings) {
    if (fields[key] != null && fields[key] !== '' && !validNumber(fields[key], key === 'km' ? 9_999_999 : 100)) {
      return 1
    }
  }
  for (const key of schema.equipment) {
    if (key === 'keys' ? !validNumber(fields.keys, 100) : !['yes', 'no'].includes(fields[key])) {
      return 3
    }
  }
  return -1
}

function validNumber (value, max) {
  return /^\d+$/.test(String(value)) && Number(value) <= max
}

export function initialFields (state) {
  const owner = state.role === 'iznomatajs'
  const saved = state.inspection?.[owner ? 'owner' : 'client']
  if (!owner) {
    return { ...saved }
  }
  return { location: state.location || '', ...saved, extras: [...(saved?.extras || [])] }
}
