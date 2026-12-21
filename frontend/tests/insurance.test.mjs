import assert from 'node:assert/strict'
import { test } from 'node:test'
import { insuranceFields, insurancePayload, insuranceError, optionalPolicies, hasTerms } from '../src/utils/insurance.js'
import translations from '../src/lang/insurance.js'

test('missing policies stay unknown for all categories', () => {
  for (const [name, optional] of [
    ['Auto', []], ['Motocikls', []], ['Velosipēds', ['octa', 'kasko']],
    ['Elektroskrejritenis', ['kasko']], ['E-scooter', ['kasko']],
  ]) {
    assert.deepEqual(optionalPolicies({ name }), optional)
  }
  const form = insuranceFields()
  assert.equal(insurancePayload(form), undefined)
  assert.equal(hasTerms(form.terms), false)
  assert.equal(hasTerms({ octa: 'unknown', kasko: 'unknown', validity: 'unknown' }), false)
  assert.equal(hasTerms({ octa: 'no' }), true)
  assert.equal(hasTerms({ deductible: '0.00' }), true)
})

test('changing insurance requires confirmation and leaves the original listing untouched', () => {
  const saved = { octa: 'yes', valid_until: '2020-12-31', confirmed_at: '2020-01-01' }
  const form = insuranceFields(saved)
  assert.equal(insuranceError(form), '')
  assert.equal(insurancePayload(form), undefined)
  form.terms.deductible = '150,50'
  assert.equal(insuranceError(form), 'insurance.dateError')
  form.terms.valid_until = ''
  assert.equal(insuranceError(form), 'insurance.confirmError')
  form.confirmed = true
  assert.equal(insuranceError(form), '')
  assert.equal(insurancePayload(form).deductible, '150.50')
  assert.equal(insurancePayload(form).confirmed_at, undefined)
  assert.equal(saved.valid_until, '2020-12-31')
  form.terms = insuranceFields().terms
  assert.equal(insurancePayload(form), null)
})

test('invalid partial dates and amounts never silently clear a field', () => {
  const form = insuranceFields()
  form.invalidDate = true
  assert.equal(insuranceError(form), 'insurance.dateError')
  form.invalidDate = false
  form.confirmed = true
  for (const input of ['-2', '1e2', '12.123', '1,2.3', '100000000']) {
    form.terms.deductible = input
    assert.equal(insuranceError(form), 'insurance.amountError')
  }
})

test('all insurance strings are translated', () => {
  assert.equal(translations.lv.unknown, 'Nav norādīts')
  for (const locale of ['en', 'ru']) {
    assert.deepEqual(Object.keys(translations[locale]), Object.keys(translations.lv))
  }
})
