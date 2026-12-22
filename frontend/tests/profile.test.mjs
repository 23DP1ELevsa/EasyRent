import assert from 'node:assert/strict'
import { test } from 'node:test'
import { groupBookings, prepareBookings } from '../src/components/profile/bookings.js'
import { profileSections, sectionLink } from '../src/components/profile/sections.js'
import notices from '../src/lang/notices.js'
import { passwordError } from '../src/utils/password.js'
import { paymentIdFromQuery } from '../src/utils/paymentTime.js'

const now = Date.parse('2026-12-01T10:00:00Z')
const iso = minutes => new Date(now + minutes * 60_000).toISOString()
const paid = { apmaksas_statuss: 'apmaksata', reservation_status: 'confirmed', sakuma_laiks: iso(30), beigu_laiks: iso(90) }
const hold = { reservation_status: 'pending_payment', server_time: iso(0), expires_at: iso(15), sakuma_laiks: iso(40) }

test('a 15-minute server hold expires while another section is open, independent of the client clock', () => {
  const list = prepareBookings([hold, { ...hold, reservation_status: 'cancelled' }], 1000)
  assert.equal(groupBookings(list, now + 86_400_000, 900_999).pending.length, 1)
  const expired = groupBookings(list, now, 901_000)
  assert.equal(expired.pending.length, 0)
  assert.equal(expired.history.length, 2)
  assert.equal(expired.completed, 0)
})

test('prioritize nearest future pickup and count only approved test payments for paid bookings', () => {
  const test = { is_test: true, statuss: 'apstiprinats', summa: '24.59' }
  const next = { ...paid, sakuma_laiks: iso(10), maksajumi: [test, { ...test, is_test: false }] }
  const bookings = [
    paid, next, { ...paid, sakuma_laiks: iso(-10), maksajumi: [{ ...test, statuss: 'atteikts' }] },
    { ...paid, sakuma_laiks: iso(-60), beigu_laiks: iso(0), maksajumi: [test] },
    { ...hold, maksajumi: [test] },
  ]
  const groups = groupBookings(prepareBookings(bookings, 0), now, 0)
  assert.equal(groups.active.length, 3)
  assert.equal(groups.completed, 1)
  assert.deepEqual(groups.upcoming, [next, paid])
  assert.equal(groups.testVolume, 49.18)
})

test('role-specific menus and profile navigation preserve other query parameters', () => {
  assert.deepEqual(profileSections(true).map(([id]) => id), ['overview', 'vehicles', 'reservations', 'calendar', 'statistics', 'personal', 'notifications', 'security'])
  assert.deepEqual(profileSections(false).map(([id]) => id), ['overview', 'reservations', 'favorites', 'payments', 'personal', 'notifications', 'security'])
  const route = { query: { payment: '42', other: 'x', tab: 'active' }, hash: '#profile-reservations' }
  const link = sectionLink(route, 'payments')
  assert.deepEqual(link, { query: { payment: '42', other: 'x', section: 'payments', tab: undefined }, hash: '' })
  assert.equal(paymentIdFromQuery(link.query.payment), 42)
  for (const invalid of ['0', 'NaN', '1e10', ['1'], null]) {
    assert.equal(paymentIdFromQuery(invalid), null)
  }
})

test('notification links do not pin tabs and all locales include inbox controls', () => {
  const route = { query: { notice: '1', booking: '4', target: 'claim' } }
  assert.deepEqual(sectionLink(route, 'reservations', 'history').query, { section: 'reservations', tab: 'history' })
  for (const lang of ['ru', 'lv', 'en']) {
    assert.deepEqual(Object.keys(notices[lang]), Object.keys(notices.en))
    for (const value of Object.values(notices[lang])) assert.ok(value.trim())
  }
})

test('password change uses the recovery rules for mixed case and special characters', () => {
  assert.equal(passwordError('Abcdefg!'), '')
  assert.equal(passwordError('abcdefgh!'), 'passwordRecovery.mixed')
  assert.equal(passwordError('ABCDEFGH!'), 'passwordRecovery.mixed')
  assert.equal(passwordError('Abcdefgh'), 'auth.messages.passwordSpecial')
})
