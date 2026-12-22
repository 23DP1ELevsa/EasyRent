import assert from 'node:assert/strict'
import test from 'node:test'
import { actTime, differences, returnError, returnTiming } from '../src/components/handover/return.js'
import { groupBookings, rentalState } from '../src/components/profile/bookings.js'
import copy from '../src/lang/returnAct.js'
import { depositActions } from '../src/utils/deposit.js'

const schema = { readings: ['km', 'fuel', 'charge'], equipment: ['keys', 'documents', 'cable'] }
const before = { km: 250, fuel: 80, charge: 0, keys: 2, documents: 'yes', cable: 'no', extras: ['GPS', 'Bag'] }
const after = { km: 282, fuel: 0, charge: 50, keys: 1, documents: 'no', cable: 'no', extras: ['gps'] }

test('comparison distinguishes missing equipment, percentage points, zero and unknown values', () => {
  assert.deepEqual(differences(schema, before, after), {
    delta: { km: 32, fuel: -80, charge: 50 },
    missing: [{ key: 'keys', count: 1 }, { key: 'documents' }, { name: 'Bag' }],
  })
  assert.deepEqual(differences(schema, {}, after), { delta: {}, missing: [] })
  assert.deepEqual(returnError(before, { ...after, km: 249 }, schema), [1, 'invalidKm'])
  assert.deepEqual(returnError(before, { ...after, charge: '' }, schema), [1, 'invalid'])
  assert.equal(returnError(before, after, schema), undefined)
})

test('incomplete claims require a positive amount, justification and a contract clause', () => {
  for (const claim of [{ claimAmount: '0' }, { claimReason: 'test' }, { clause: 11 }, { claimAmount: '1.999', claimReason: 'reason', clause: 12 }]) {
    assert.deepEqual(returnError(before, { ...after, ...claim }, schema), [4, 'invalidClaim'])
  }
  assert.equal(returnError(before, { ...after, claimAmount: '1,20', claimReason: 'test', clause: 10 }, schema), undefined)
})

test('an overdue rental remains active until receipt and signatures, preserving legacy grouping', () => {
  const end = '2026-12-19T13:05:00Z'
  const now = Date.parse(end) + 60_000
  const legacy = { apmaksas_statuss: 'apmaksata', beigu_laiks: end }
  const missed = { ...legacy, return_required: true }
  const ongoing = { ...missed, faktiskais_sakums: '2026-12-18T13:05:00Z' }
  const received = { ...ongoing, returned_at: end }
  const signed = { ...received, return_signed_at: new Date(now).toISOString() }
  assert.equal(rentalState(ongoing, now - 120_000), 'inUse')
  assert.equal(rentalState(ongoing, now), 'overdue')
  assert.equal(rentalState(received, now), 'received')
  assert.equal(rentalState(signed, now), 'completed')
  const groups = groupBookings([legacy, missed, ongoing, received, signed], now, 0)
  assert.deepEqual(groups.active, [ongoing, received])
  assert.deepEqual(groups.history, [legacy, missed, signed])
  assert.equal(groups.completed, 2)
  assert.deepEqual(depositActions({ statuss: 'paid' }, 'provider', true), [])
  assert.deepEqual(depositActions({ statuss: 'paid' }, 'provider', false), ['complete'])
  assert.ok(depositActions({ statuss: 'awaiting_return' }, 'provider', true).includes('refund'))
})

test('times use the device timezone, 24-hour clock and the receipt instant', () => {
  const end = new Date(2026, 11, 25, 0, 5).toISOString()
  assert.equal(actTime(end), '25/12/26 · 00:05')
  assert.equal(actTime(new Date(2026, 11, 25, 23, 8).toISOString()), '25/12/26 · 23:08')
  assert.equal(returnTiming({ end, actual: end }), 'onTime')
  assert.equal(returnTiming({ end, actual: new Date(Date.parse(end) + 1000).toISOString() }), 'lateReturn')
  assert.equal(returnTiming({ end, actual: new Date(Date.parse(end) - 1000).toISOString() }), 'earlyReturn')
  assert.equal(returnTiming({ end, overdue: true }), 'overdue')
  for (const locale of ['lv', 'ru', 'en']) {
    assert.deepEqual(Object.keys(copy[locale]), Object.keys(copy.lv))
  }
})
