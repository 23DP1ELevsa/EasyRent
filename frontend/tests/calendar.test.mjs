import assert from 'node:assert/strict'
import test from 'node:test'
import { clock, dateRange, hour, instant, localFields, midnight, mondayIndex, repeated, shift } from '../src/utils/calendar.js'

test('Monday weeks, leap February and year transitions', () => {
  assert.equal(mondayIndex('2024-01-01'), 0)
  assert.equal(dateRange('2028-02-20', 'month').days.length, 29)
  assert.equal(dateRange('2027-02-20', 'month').days.length, 28)
  assert.equal(shift('2026-12-31', 1), '2027-01-01')
  assert.deepEqual(dateRange('2027-01-01', 'week').days, [
    '2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31', '2027-01-01', '2027-01-02', '2027-01-03',
  ])
})

test('Riga missing and repeated minutes round-trip without the browser timezone', () => {
  assert.equal(instant({ date: '2027-03-28', time: '03:30' }), null)
  assert.equal(midnight('2027-03-29') - midnight('2027-03-28'), 23 * hour)
  assert.equal(midnight('2027-11-01') - midnight('2027-10-31'), 25 * hour)
  const early = { date: '2027-10-31', time: '03:30', late: false }
  const late = { ...early, late: true }
  assert.equal(repeated(early), true)
  assert.equal(+instant(late) - instant(early), hour)
  assert.notEqual(clock(+instant(early)), clock(+instant(late)))
  for (const field of [early, late]) assert.deepEqual(localFields(+instant(field)), field)
})
