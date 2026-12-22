export const depositStates = ['awaiting_payment', 'paid', 'awaiting_return', 'refunding', 'refunded', 'partially_refunded', 'requested', 'retained', 'disputed', 'refund_failed', 'not_collected']

export function depositFields (vehicle) {
  return {
    deductible: vehicle?.deductible_cents == null ? '' : (vehicle.deductible_cents / 100).toFixed(2),
    enabled: vehicle?.deposit_cents > 0,
    amount: vehicle?.deposit_cents ? (vehicle.deposit_cents / 100).toFixed(2) : '',
    terms: vehicle?.deposit_terms || '',
  }
}

export function depositPayload (form) {
  if (!form?.enabled) {
    return { enabled: 0 }
  }
  return { enabled: 1, amount: form.amount.trim().replace(',', '.'), terms: form.terms.trim() }
}

// For input validation and previews only. The API calculates all charges and refunds.
export function inputCents (input) {
  const match = /^(\d{1,6})(?:[.,](\d{1,2}))?$/.exec(String(input).trim())
  return match ? Number(match[1]) * 100 + Number((match[2] || '').padEnd(2, '0')) : null
}

export function depositError (form) {
  if (form?.deductible?.trim() && inputCents(form.deductible) == null) {
    return 'deposit.deductibleInvalid'
  }
  if (!form?.enabled) {
    return ''
  }
  return inputCents(form.amount) > 0 ? '' : 'deposit.invalid'
}

export function depositActions (record, role, returnRequired = false) {
  const state = record.statuss
  if (role === 'provider' && state === 'paid') {
    return returnRequired ? [] : ['complete']
  }
  if (role === 'provider' && state === 'awaiting_return') {
    return returnRequired ? ['refund'] : ['refund', 'request']
  }
  if (role === 'client' && state === 'requested') {
    return ['accept', 'dispute']
  }
  if (role === 'admin' && state === 'disputed') {
    return ['resolve']
  }
  if (role === 'admin' && state === 'refund_failed' && record.stripe_refund_id && record.error_code === 'refund_failed') {
    return ['retry']
  }
  return []
}
