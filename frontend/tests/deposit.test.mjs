import assert from 'node:assert/strict'
import test from 'node:test'
import copy from '../src/lang/deposit.js'
import { depositActions, depositError, depositFields, depositPayload, depositStates, inputCents } from '../src/utils/deposit.js'

test('existing vehicles default to disabled and disabling clears both fields', () => {
  assert.deepEqual(depositFields({}), { deductible: '', enabled: false, amount: '', terms: '' })
  const form = depositFields({ deposit_cents: 5010, deposit_terms: ' Return clean ' })
  assert.equal(form.amount, '50.10')
  form.amount = '25,01'
  assert.deepEqual(depositPayload(form), { enabled: 1, amount: '25.01', terms: 'Return clean' })
  form.enabled = false
  assert.deepEqual(depositPayload(form), { enabled: 0 })
})

test('deductible distinguishes unset and zero and validates independently of the deposit', () => {
  assert.equal(depositFields({ deductible_cents: null }).deductible, '')
  const form = depositFields({ deductible_cents: 0 })
  assert.equal(form.deductible, '0.00')
  assert.equal(depositError(form), '')
  assert.equal(depositError({ ...form, deductible: '12,34' }), '')
  for (const deductible of ['-1', '3.141', '1e3', '1000000']) {
    assert.equal(depositError({ ...form, deductible }), 'deposit.deductibleInvalid')
  }
})

test('fixed euro amounts support both separators with exact cent precision', () => {
  assert.equal(inputCents('0.01'), 1)
  assert.equal(inputCents(' 300,5 '), 30_050)
  assert.equal(inputCents('0'), 0)
  assert.equal(depositError({ enabled: true, amount: '1' }), '')
  for (const amount of ['0', '0,00', '-15', '1e2', '1,001', '5.', '1000000.00', '', 'NaN']) {
    assert.equal(depositError({ enabled: true, amount }), 'deposit.invalid')
  }
})

test('state and role determine who may take each action', () => {
  const cases = {
    provider: { paid: ['complete'], awaiting_return: ['refund', 'request'] },
    client: { requested: ['accept', 'dispute'] },
    admin: { disputed: ['resolve'] },
  }
  for (const [role, allowed] of Object.entries(cases)) {
    for (const statuss of ['not_required', ...depositStates]) {
      assert.deepEqual(depositActions({ statuss }, role), allowed[statuss] || [])
    }
  }
  const rejected = { statuss: 'refund_failed', stripe_refund_id: 're_test', error_code: 'refund_failed' }
  assert.deepEqual(depositActions(rejected, 'provider'), [])
  assert.deepEqual(depositActions(rejected, 'admin'), ['retry'])
  assert.deepEqual(depositActions({ ...rejected, error_code: 'manual_review' }, 'admin'), [])
})

test('each deposit state and activity is localized in LV, RU and EN', () => {
  for (const locale of ['lv', 'ru', 'en']) {
    assert.deepEqual(new Set(Object.keys(copy[locale])), new Set(Object.keys(copy.lv)))
    for (const key of ['not_required', ...depositStates, 'completed', 'retry', 'accept', 'resolve', 'late_capture', 'manual_review', 'payment_failed', 'sync_unavailable']) {
      assert.ok(copy[locale][key]?.trim(), locale + '.' + key)
    }
  }
})
