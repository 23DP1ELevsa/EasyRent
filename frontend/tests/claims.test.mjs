import assert from 'node:assert/strict'
import test from 'node:test'
import { actionsFor, categories, claimStates, preview, timeline } from '../src/components/claims/claims.js'
import { actTime } from '../src/components/handover/return.js'
import { groupBookings, rentalState } from '../src/components/profile/bookings.js'
import copy from '../src/lang/claims.js'
import { depositActions } from '../src/utils/deposit.js'
import { isVehicleAvailable, updateAvailability } from '../src/utils/rentalPricing.js'

const booking = {
  rezervacija_id: 7, transportlidzeklis_id: 4, apmaksas_statuss: 'apmaksata',
  sakuma_laiks: '2026-02-01T10:00:00Z', beigu_laiks: '2026-02-03T10:00:00Z',
  pricing_snapshot: { deposit_cents: 5000 }, kopa_summa: '150.00',
}

test('return claims share one decision and never turn a proposal into authorization', () => {
  const state = { booking, claim: { statuss: 'waiting' } }
  assert.deepEqual(depositActions({ statuss: 'awaiting_return' }, 'provider', true), ['refund'])
  assert.deepEqual(actionsFor('client', state), ['accept', 'partial', 'dispute', 'supplement'])
  assert.deepEqual(actionsFor('admin', state), [])
  state.claim.statuss = 'partial'
  state.can_review = true
  assert.deepEqual(actionsFor('client', state), ['supplement'])
  assert.deepEqual(actionsFor('admin', state), ['review'])
  state.claim.statuss = 'review'
  state.can_review = false
  assert.deepEqual(actionsFor('admin', state), ['resolve'])
  state.claim.statuss = 'completed'
  for (const role of ['admin', 'provider', 'client']) {
    assert.deepEqual(actionsFor(role, state), [])
  }
})

test('financial previews cap only the deposit and show refunds for missed pickups', () => {
  assert.deepEqual(preview(booking, false, 6000), { refund: 0, retained: 5000, balance: 1000 })
  assert.deepEqual(preview(booking, false, 0), { refund: 5000, retained: 0, balance: 0 })
  assert.deepEqual(preview({ pricing_snapshot: {} }, false, 990), { refund: 0, retained: 0, balance: 990 })
  assert.deepEqual(preview(booking, true, 2500), { refund: 12_500, retained: 2500, balance: 0 })
})

test('no-show stays active until a decision and is never a completed physical rental', () => {
  const now = Date.parse('2026-02-01T11:00:00Z')
  const item = { ...booking, no_show_reported_at: '2026-02-01T10:30:00Z' }
  assert.equal(rentalState(item, now), 'no_show_pending')
  assert.equal(groupBookings([item], now, 0).active.length, 1)
  item.no_show_closed_at = '2026-02-01T10:40:00Z'
  const result = groupBookings([item], now, 0)
  assert.equal(result.history.length, 1)
  assert.equal(result.completed, 0)
  assert.equal(rentalState(item, now), 'no_show')
})

test('catalog handles closed bookings, physical receipt and open possession', () => {
  const vehicle = { transportlidzeklis_id: 4, statuss: 'pieejams' }
  const active = { ...booking, reservation_status: 'confirmed', faktiskais_sakums: '2000-01-01T00:00:00Z' }
  updateAvailability([vehicle], active)
  assert.equal(isVehicleAvailable(vehicle), false)
  updateAvailability([vehicle], { ...active, returned_at: '2000-01-02T00:00:00Z' })
  assert.equal(isVehicleAvailable(vehicle), true)
  updateAvailability([vehicle], { ...booking, reservation_status: 'no_show_pending' })
  assert.equal(vehicle.rezervacijas.length, 1)
  updateAvailability([vehicle], { ...booking, reservation_status: 'no_show' })
  assert.equal(vehicle.rezervacijas.length, 0)
})

test('three languages, local 24-hour times and stable chronology', () => {
  for (const locale of ['lv', 'ru', 'en']) {
    assert.deepEqual(Object.keys(copy[locale]), Object.keys(copy.lv))
    for (const name of [...claimStates, ...categories]) {
      assert.ok(copy[locale][name])
    }
  }
  assert.equal(actTime(new Date(2026, 9, 3, 0, 5).toISOString()), '03/10/26 · 00:05')
  assert.equal(actTime(new Date(2026, 9, 3, 23, 55).toISOString()), '03/10/26 · 23:55')
  const events = timeline({
    booking: { izveides_datums: booking.sakuma_laiks },
    claim: { history: [{ created_at: booking.beigu_laiks, event: 'requested' }] },
    documents: [{ created_at: '2026-02-02T12:10:00Z', event: 'receive' }],
  })
  assert.deepEqual(events.map(item => item.event), ['recorded', 'receive', 'requested'])
})
