import assert from 'node:assert/strict'
import test from 'node:test'
import messages from '../src/lang/documents.js'
import { contractRates, rateError } from '../src/utils/contractRates.js'
import { pricingError, pricingFields, pricingPayload } from '../src/utils/rentalPricing.js'

test('Both listing forms initialise and serialise the optional limits with pricing', () => {
  const fields = pricingFields({ dienas_nomas_cena: '48' })
  assert.equal(fields.papildu_tarifi.late, '')
  fields.papildu_tarifi.late = '8,50'
  assert.equal(pricingPayload(fields).papildu_tarifi.late, '8.50')
  fields.papildu_tarifi.late = '-1'
  assert.equal(pricingError(fields), 'documents.invalid')
})

test('Additional limits are opt-in and accept local decimal separators', () => {
  const values = contractRates()
  assert.deepEqual(values, { late: '', fuel: '', charge: '' })
  assert.equal(rateError(values), '')
  assert.deepEqual(contractRates({ late: ' 5,60 ', charge: 0.1 }), { late: '5.60', fuel: '', charge: '0.1' })
  for (const late of ['-2', '0', '1e3', '2.345', '1000000']) {
    assert.equal(rateError({ late }), 'documents.invalid')
  }
})

test('All document controls have LV, RU and EN labels', () => {
  for (const locale of ['ru', 'en']) {
    assert.deepEqual(Object.keys(messages[locale]), Object.keys(messages.lv))
  }
})
