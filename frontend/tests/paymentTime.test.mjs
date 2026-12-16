import assert from 'node:assert/strict'
import test from 'node:test'
import payment from '../src/lang/payment.js'
import { paymentDeadline, remainingTime } from '../src/utils/paymentTime.js'

test('checkout uses time left on the server, including after reload and suspension', () => {
  const snapshot = { server_time: '2026-12-16T10:00:00Z', expires_at: '2026-12-16T10:15:00Z' }
  const deadline = paymentDeadline(snapshot, 5100)
  assert.equal(remainingTime(deadline, 5100).text, '15:00')
  assert.equal(remainingTime(deadline, 6101).text, '14:59')
  const resumed = paymentDeadline({ ...snapshot, server_time: '2026-12-16T10:13:59.500Z' }, 100)
  assert.equal(remainingTime(resumed, 100).text, '01:01')
  assert.equal(remainingTime(resumed, 60_600).text, '00:00')
  assert.equal(remainingTime(resumed, 200_000).seconds, 0)
  assert.equal(paymentDeadline({}, 123), 123)
})

test('timer warning, critical state and exact cutoffs', () => {
  assert.equal(remainingTime(301_000, 0).color, '')
  assert.equal(remainingTime(300_000, 0).color, 'text-warning')
  assert.equal(remainingTime(60_000, 0).color, 'text-warning')
  assert.equal(remainingTime(59_000, 0).color, 'text-error')
  assert.equal(remainingTime(1, 0).text, '00:01')
})

test('all checkout translations have the same keys and placeholders', () => {
  for (const locale of [payment.ru, payment.en]) {
    assert.deepEqual(Object.keys(locale).toSorted(), Object.keys(payment.lv).toSorted())
    for (const [key, text] of Object.entries(payment.lv)) {
      assert.deepEqual(locale[key].match(/\{\w+\}/g), text.match(/\{\w+\}/g))
    }
  }
})
