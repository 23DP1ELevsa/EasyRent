import { inputCents } from './deposit.js'

export const rateKeys = ['late', 'fuel', 'charge']

export function contractRates (rates) {
  return Object.fromEntries(rateKeys.map(key => [key, String(rates?.[key] ?? '').trim().replace(',', '.')]))
}

export function rateError (rates) {
  return Object.values(rates || {}).some(value => String(value ?? '').trim() && !(inputCents(value) > 0)) ? 'documents.invalid' : ''
}
