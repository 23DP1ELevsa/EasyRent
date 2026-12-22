import assert from 'node:assert/strict'
import test from 'node:test'
import { editing, firstInvalid, initialFields, steps } from '../src/components/handover/steps.js'
import copy from '../src/lang/handover.js'

test('handover allows only the current reviewer to edit, never after freezing', () => {
  for (const role of ['nomnieks', 'iznomatajs']) {
    for (const status of ['waiting', 'draft', 'review', 'corrections', 'signing', 'completed']) {
      assert.equal(editing({ role, status, available: false }), false)
      const allowed = role === 'nomnieks' ? ['review'] : ['waiting', 'draft', 'corrections']
      assert.equal(editing({ role, status, available: true }), allowed.includes(status))
    }
  }
})

test('handover preserves unknown values and distinguishes zero from absent', () => {
  const schema = { readings: ['fuel', 'km'], conditions: ['body'], equipment: ['keys', 'documents'] }
  const fields = initialFields({ role: 'iznomatajs', location: 'Rīga' })
  assert.equal(fields.km, undefined)
  assert.equal(firstInvalid(schema, fields), 1)
  fields.body = 'ok'
  assert.equal(firstInvalid(schema, fields), 3)
  Object.assign(fields, { keys: 0, documents: 'no', fuel: 0 })
  assert.equal(firstInvalid(schema, fields), -1)
  for (const fuel of [101, -1, 0.3, 'x']) assert.equal(firstInvalid(schema, { ...fields, fuel }), 1)
  const client = initialFields({ role: 'nomnieks', inspection: { owner: fields, client: { notes: 'test' } } })
  assert.deepEqual(client, { notes: 'test' })
})

test('handover copy covers every step and state in all three languages', () => {
  assert.equal(steps.length, 7)
  for (const locale of ['lv', 'ru', 'en']) {
    assert.deepEqual(Object.keys(copy[locale]), Object.keys(copy.lv))
    for (const key of [...steps, 'waiting', 'draft', 'review', 'corrections', 'signing', 'completed', 'started']) {
      assert.ok(copy[locale][key])
    }
  }
})
