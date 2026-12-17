import assert from 'node:assert/strict'
import test from 'node:test'
import { clock, formatDate, formatDateTime, hourChoices, parseDate, pickupWindows, returnWindows, minute, validTime, dateRange, hour, instant, localFields, midnight, mondayIndex, repeated, shift } from '../src/utils/calendar.js'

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

test('fixed dates and 24 hour wall time including midnight and different device zones', () => {
  for (const zone of ['America/New_York', 'Asia/Tokyo', 'Europe/Riga']) {
    const previous = process.env.TZ
    try {
      process.env.TZ = zone
      assert.equal(formatDate('2026-12-18'), '18/12/26')
      assert.equal(formatDateTime('2027-01-04 22:00:00'), '05/01/27 · 00:00')
      assert.equal(formatDateTime('2027-01-04T22:00:00Z'), '05/01/27 · 00:00')
      assert.equal(formatDateTime('2027-07-09T14:37:00Z'), '09/07/27 · 17:37')
      assert.equal(formatDateTime('2026-12-31T23:59:00Z'), '01/01/27 · 01:59')
      assert.equal(parseDate('29/02/28'), '2028-02-29')
      assert.equal(parseDate('29/02/27'), '')
      for (const value of ['24:00', '11:60', '9:30', '12:00 AM', '']) assert.equal(validTime(value), false)
      assert.equal(validTime('00:00'), true)
      assert.equal(validTime('23:59'), true)
    } finally {
      if (previous == null) delete process.env.TZ
      else process.env.TZ = previous
    }
  }
})

test('pickup and return have different boundaries, including exact minutes and no gaps', () => {
  const start = midnight('2026-12-18')
  const end = start + 24 * hour
  const stop = start + 17 * hour + 7 * minute
  const day = { start, end, free: [[start, start + 10 * hour], [start + 13 * hour, stop], [start + 20 * hour, end]] }
  const pickups = pickupWindows(day, start + 11 * hour)
  assert.deepEqual(pickups, [[start + 13 * hour, stop - minute], [start + 20 * hour, end - minute]])
  const returns = returnWindows([day], start + 13 * hour)[start]
  assert.deepEqual(returns, [[start + 13 * hour + minute, stop]])
  const choices = hourChoices('2026-12-18', returns)
  assert.deepEqual(choices[13].ranges, [[1,59]])
  assert.deepEqual(choices[17].ranges, [[0,7]])
  assert.deepEqual(choices[20].ranges, [])
  assert.deepEqual(returnWindows([day], stop), {})
})

test('multi-day continuity across New Year includes a midnight handoff on a fully occupied day', () => {
  const days = ['2026-12-30','2026-12-31','2027-01-01','2027-01-02'].map(date => {
    const start = midnight(date)
    const end = midnight(shift(date,1))
    return { start, end, free: date === '2027-01-01' ? [] : [[start,end]] }
  })
  const start = days[0].start + 22 * hour
  const windows = returnWindows(days, start)
  assert.deepEqual(windows[days[1].start], [[days[1].start, days[1].end - minute]])
  assert.deepEqual(windows[days[2].start], [[days[2].start, days[2].start]])
  assert.equal(windows[days[3].start], undefined)
  assert.deepEqual(returnWindows(days.slice(2), start), {})
  assert.deepEqual(returnWindows(days.slice(2), start, true)[days[2].start], windows[days[2].start])
})

test('clock changes disable the spring gap and keep both occurrences of a repeated hour distinct', () => {
  const spring = hourChoices('2027-03-28', [[midnight('2027-03-28'), midnight('2027-03-29')]])
  assert.deepEqual(spring[3].ranges, [])
  const autumn = hourChoices('2027-10-31', [[Date.parse('2027-10-31T01:15Z'), Date.parse('2027-10-31T01:45Z')]])
  assert.equal(autumn.length,25)
  assert.deepEqual(autumn[3].ranges, [])
  assert.equal(autumn[4].late,true)
  assert.deepEqual(autumn[4].ranges, [[15,45]])
})
