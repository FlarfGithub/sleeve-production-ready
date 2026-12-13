import test from 'node:test'
import assert from 'node:assert/strict'
import { ticketFee, contribution, minor, localTime } from '../../resources/js/lib/showTickets.ts'

test('ticket fee rounds half up in bani and caps at five lei', () => {
  assert.equal(ticketFee(0),0)
  assert.equal(ticketFee(2550),158)
  assert.equal(ticketFee(15000),500)
  assert.equal(minor(25.51),2551)
  assert.equal(contribution({price:150, processing:5, perk_cost:30}),11000)
})

test('ticket times are displayed in the venue timezone', () => {
  assert.match(localTime('2027-01-13 16:30:00','Europe/Bucharest','ro'),/18:30/)
  assert.match(localTime('2027-06-13 16:30:00','Europe/Bucharest','ro'),/19:30/)
})
