import assert from 'node:assert/strict'
import test from 'node:test'
import { isVehicleAvailable, priceExamples, pricingError, pricingFields, pricingPayload, updateAvailability } from '../src/utils/rentalPricing.js'

test('only the selected time is blocked and payment survives the hold deadline', () => {
  const vehicle = { transportlidzeklis_id: 1, statuss: 'pieejams' }
  const time = ms => new Date(Date.now() + ms).toISOString()
  const booking = {
    transportlidzeklis_id: 1, rezervacija_id: 2, apmaksas_statuss: 'neapmaksata', reservation_status: 'pending_payment',
    sakuma_laiks: time(120_000), beigu_laiks: time(180_000), expires_at: time(60_000),
  }
  updateAvailability([vehicle], booking)
  assert.ok(isVehicleAvailable(vehicle))
  booking.sakuma_laiks = time(-60_000)
  updateAvailability([vehicle], booking)
  assert.equal(isVehicleAvailable(vehicle), false)
  booking.expires_at = time(-1000)
  updateAvailability([vehicle], booking)
  assert.ok(isVehicleAvailable(vehicle))
  updateAvailability([vehicle], { ...booking, reservation_status: 'cancelled' })
  assert.equal(vehicle.rezervacijas.length, 0)
  updateAvailability([vehicle], { ...booking, reservation_status: 'confirmed', apmaksas_statuss: 'apmaksata' })
  assert.equal(isVehicleAvailable(vehicle), false)
})

test('legacy listings keep the rolling daily rate and require a positive price', () => {
  const fields = pricingFields()
  assert.equal(fields.daily_pricing_type, '24h')
  assert.equal(fields.hourly_rental_enabled, false)
  for (const price of ['', '0', '-1', '1.001', '5e2', '100000000']) {
    assert.equal(pricingError({ ...fields, dienas_nomas_cena: price }), 'rental.price')
  }
  fields.dienas_nomas_cena = '0,01'
  assert.equal(pricingError(fields), '')
  assert.equal(pricingPayload(fields).dienas_nomas_cena, '0.01')
})

test('hourly examples use cents and never modify the entered prices', () => {
  const fields = pricingFields({
    dienas_nomas_cena: '50', hourly_rental_enabled: true, hourly_price: '15,01', max_hourly_duration: 3,
  })
  assert.deepEqual(priceExamples(fields), [[1, 1501], [2, 3002], [3, 4503]])
  fields.max_hourly_duration = 4
  assert.equal(pricingError(fields), 'rental.limit')
  assert.equal(fields.hourly_price, '15,01')
  for (const limit of [0, 1.5, 24]) {
    assert.equal(pricingError({ ...fields, max_hourly_duration: limit }), 'rental.hours')
  }
})

test('fixed returns require valid hours and minutes', () => {
  const fields = pricingFields({ dienas_nomas_cena: '10', daily_pricing_type: 'fixed', daily_return_time: '09:01:00' })
  assert.equal(fields.daily_return_time, '09:01')
  assert.equal(pricingError(fields), '')
  fields.daily_return_time = '24:01'
  assert.equal(pricingError(fields), 'rental.time')
})
