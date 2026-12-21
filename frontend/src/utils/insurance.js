import { localFields } from './calendar.js'

export const descriptions = ['coverage', 'exclusions', 'conditions']
export const policyStatuses = ['unknown', 'yes', 'no', 'na']

// Categories are managed by administrators. Use the original names,
// never a translated label or a database ID, and leave all choices available.
export function optionalPolicies (type) {
  const name = [type?.name, type?.tips].join(' ').normalize('NFD').replace(/\p{M}/gu, '').toLowerCase()
  if (/skrejriten|scooter|самокат/.test(name)) {
    return ['kasko']
  }
  if (/velosiped|bicycle|bike\b|велосипед/.test(name) && !/motorbike/.test(name)) {
    return ['octa', 'kasko']
  }
  return []
}

export function insuranceFields (source) {
  const terms = { octa: source?.octa ?? 'unknown', kasko: source?.kasko ?? 'unknown' }
  for (const key of ['deductible', 'insurer', 'valid_until', ...descriptions]) {
    terms[key] = source?.[key] ?? ''
  }
  return { terms, original: JSON.stringify(terms), confirmed: false, invalidDate: false }
}

export function hasTerms (terms) {
  return !!terms && (['octa', 'kasko'].some(key => terms[key] && terms[key] !== 'unknown')
    || terms.deductible === 0 || ['deductible', 'insurer', 'valid_until', ...descriptions].some(key => !!terms[key]))
}

export function insurancePayload (form) {
  if (!form || JSON.stringify(form.terms) === form.original) {
    return undefined
  }
  if (!hasTerms(form.terms)) {
    return null
  }
  return { ...form.terms, deductible: String(form.terms.deductible).replace(',', '.'), confirmed: form.confirmed ? 1 : 0 }
}

export function insuranceError (form) {
  if (form?.invalidDate) {
    return 'insurance.dateError'
  }
  const data = insurancePayload(form)
  if (!data) {
    return ''
  }
  if (data.deductible && !/^\d{1,8}(?:\.\d{1,2})?$/.test(data.deductible)) {
    return 'insurance.amountError'
  }
  if (data.valid_until && data.valid_until < localFields(Date.now()).date) {
    return 'insurance.dateError'
  }
  return data.confirmed ? '' : 'insurance.confirmError'
}
