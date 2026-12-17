export const zone = 'Europe/Riga'
export const hour = 3_600_000
const wall = new Intl.DateTimeFormat('sv-SE', {
  timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit',
})

function wallTime (ms) {
  return wall.format(ms).replace(' ', 'T')
}

// Try the UTC offsets on both sides of a Riga clock change. A missing
// local minute has no matches, and a repeated minute has two in UTC order.
function matches ({ date, time }) {
  const local = date + 'T' + time
  const ms = Date.parse(local + 'Z')
  if (!Number.isFinite(ms)) {
    return []
  }
  const offsets = [ms - 12 * hour, ms + 12 * hour].map(sample => sample - Date.parse(wallTime(sample) + 'Z'))
  return [...new Set(offsets)].map(offset => ms + offset).filter(value => wallTime(value) === local).toSorted((a, b) => a - b)
}

export function localFields (ms) {
  const [date, time] = wallTime(ms).split('T')
  const candidates = matches({ date, time })
  return { date, time, late: candidates.length > 1 && ms >= candidates[1] }
}

export function repeated (field) {
  return matches(field).length > 1
}

export function instant (field) {
  const times = matches(field)
  return times.length > 0 ? new Date(field.late ? times.at(-1) : times[0]) : null
}

export function clock (ms) {
  const field = localFields(ms)
  if (!repeated(field)) {
    return field.time
  }
  const offset = new Intl.DateTimeFormat('en', { timeZone: zone, timeZoneName: 'shortOffset' })
  return field.time + ' ' + offset.formatToParts(ms).find(p => p.type === 'timeZoneName').value
}

export function midnight (date) {
  return +instant({ date, time: '00:00' })
}

// Calendar arithmetic uses date labels, never elapsed 24-hour increments in Riga.
export function shift (date, days = 0, months = 0) {
  const value = new Date(date + 'T00:00Z')
  value.setUTCMonth(value.getUTCMonth() + months, value.getUTCDate() + days)
  return value.toISOString().slice(0, 10)
}

export function mondayIndex (date) {
  return (new Date(date + 'T00:00Z').getUTCDay() + 6) % 7
}

export function dateRange (date, mode) {
  const month = mode === 'month' || mode === 'list'
  const from = month ? date.slice(0, 7) + '-01' : (mode === 'week' ? shift(date, -mondayIndex(date)) : date)
  const until = month ? shift(from, 0, 1) : shift(from, mode === 'week' ? 7 : 1)
  const days = []
  for (let day = from; day < until; day = shift(day, 1)) {
    days.push(day)
  }
  return { from, until, days }
}
